<?php

namespace Leonis\Notifications\EasySms\Tests;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification as Notifications;
use Illuminate\Support\Facades\Schema;
use Leonis\Notifications\EasySms\Channels\EasySmsChannel;
use Leonis\Notifications\EasySms\EasySmsChannelServiceProvider;
use Leonis\Notifications\EasySms\Messages\EasySmsMessage;
use Orchestra\Testbench\TestCase;
use Overtrue\EasySms\EasySms;

class QueueWorkerTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [EasySmsChannelServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
        $app['config']->set('queue.default', 'database');
        $app['config']->set('queue.connections.database', [
            'driver' => 'database', 'connection' => 'testing',
            'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        WorkerSmsNotification::$failure = null;
        Schema::create('jobs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    public function test_worker_releases_failed_job_with_backoff_then_retries_successfully(): void
    {
        Event::fake([NotificationSent::class, JobFailed::class]);
        $sms = \Mockery::mock(EasySms::class);
        $sms->shouldReceive('send')->once()->ordered()->andThrow(new \RuntimeException('Temporary failure'));
        $sms->shouldReceive('send')->once()->ordered()->andReturn(['sent' => true]);
        $this->app->instance(EasySms::class, $sms);
        Notifications::route('easySms', '13800138000')->notify(new WorkerSmsNotification);

        $this->work();
        $job = DB::table('jobs')->first();
        $this->assertSame(1, $job->attempts);
        $this->assertNull($job->reserved_at);
        $this->assertGreaterThanOrEqual(now()->timestamp + 9, $job->available_at);
        Event::assertNotDispatched(NotificationSent::class);

        $this->travel(11)->seconds();
        $this->work();
        $this->assertSame(0, DB::table('jobs')->count());
        Event::assertDispatched(NotificationSent::class, fn ($event) => $event->response === ['sent' => true]);
        Event::assertNotDispatched(JobFailed::class);
        $this->assertNull(WorkerSmsNotification::$failure);
    }

    public function test_worker_stops_at_max_attempts_and_invokes_failed_callback(): void
    {
        Event::fake([NotificationSent::class, JobFailed::class]);
        $sms = \Mockery::mock(EasySms::class);
        $sms->shouldReceive('send')->twice()->andThrow(new \RuntimeException('Persistent failure'));
        $this->app->instance(EasySms::class, $sms);
        Notifications::route('easySms', '13800138000')->notify(new WorkerSmsNotification);

        $this->work();
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertNull(WorkerSmsNotification::$failure);
        $this->travel(11)->seconds();
        $this->work();
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertInstanceOf(\RuntimeException::class, WorkerSmsNotification::$failure);
        $this->assertSame('Persistent failure', WorkerSmsNotification::$failure->getMessage());
        Event::assertDispatched(JobFailed::class, fn ($event) => $event->job->attempts() === 2);
        Event::assertNotDispatched(NotificationSent::class);
        $this->work(); // No third send after the job is removed.
    }

    private function work(): void
    {
        $this->app->make('queue.worker')->runNextJob('database', 'default', new WorkerOptions(sleep: 0, maxTries: 5));
    }
}

class WorkerSmsNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $tries = 2;
    public $backoff = 10;
    public static ?\Throwable $failure = null;

    public function via($notifiable): array
    {
        return [EasySmsChannel::class];
    }

    public function toEasySms($notifiable): EasySmsMessage
    {
        return new EasySmsMessage(['content' => 'test']);
    }

    public function failed(\Throwable $exception): void
    {
        self::$failure = $exception;
    }
}
