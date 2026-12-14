<?php

namespace Leonis\Notifications\EasySms\Tests;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;
use Leonis\Notifications\EasySms\Channels\EasySmsChannel;
use Leonis\Notifications\EasySms\EasySmsChannelServiceProvider;
use Leonis\Notifications\EasySms\Gateways\ErrorLogGateway;
use Leonis\Notifications\EasySms\Messages\EasySmsMessage;
use Orchestra\Testbench\TestCase;
use Overtrue\EasySms\EasySms;
use Overtrue\EasySms\PhoneNumber;

class ChannelTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [EasySmsChannelServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('logging.channels.smslog', ['driver' => 'single', 'path' => sys_get_temp_dir().'/easysms-channel-test.log']);
        $app['config']->set('easysms.default.gateways', ['errorlog']);
        $app['config']->set('easysms.gateways.errorlog.dry_run', true);
    }

    public function test_provider_registers_singleton_alias_and_custom_gateway(): void
    {
        $sms = $this->app->make(EasySms::class);
        $this->assertSame($sms, $this->app->make('easysms'));
        $this->assertInstanceOf(ErrorLogGateway::class, $sms->gateway('errorlog'));
    }

    public function test_non_model_notifiable_sends_through_real_easysms(): void
    {
        $result = $this->app->make(EasySmsChannel::class)->send(new Recipient, new SmsNotification);
        $this->assertSame('success', $result['errorlog']['status']);
    }

    public function test_anonymous_notification_dispatches_with_class_route(): void
    {
        Event::fake([NotificationSent::class]);
        Notifications::route(EasySmsChannel::class, new PhoneNumber('13800138000', '86'))
            ->notify(new SmsNotification);
        Event::assertDispatched(NotificationSent::class, fn ($event) => $event->response['errorlog']['status'] === 'success');
    }

    public function test_anonymous_notification_uses_named_route_before_legacy_route(): void
    {
        $sms = \Mockery::mock(EasySms::class);
        $sms->shouldReceive('send')->once()->with('+12025550123', \Mockery::type(EasySmsMessage::class))->andReturn(['sent' => true]);
        $this->app->instance(EasySms::class, $sms);
        $recipient = (new \Illuminate\Notifications\AnonymousNotifiable)
            ->route('easySms', '+12025550123')
            ->route(EasySmsChannel::class, '13800138000');

        $this->assertSame(['sent' => true], $this->app->make(EasySmsChannel::class)->send($recipient, new SmsNotification));
    }

    public function test_queued_notification_survives_serialization_and_executes(): void
    {
        Queue::fake();
        Event::fake([NotificationSent::class]);
        Notifications::route('easySms', new PhoneNumber('13800138000', '86'))
            ->notify(new QueuedSmsNotification);

        Event::assertNotDispatched(NotificationSent::class);
        Queue::assertPushed(SendQueuedNotifications::class, function ($job) {
            $restored = unserialize(serialize($job));
            $this->assertSame(3, $restored->tries);
            $this->assertSame(10, $restored->backoff());
            $restored->handle($this->app->make(ChannelManager::class));

            return true;
        });
        Event::assertDispatched(NotificationSent::class, fn ($event) => $event->response['errorlog']['status'] === 'success');
    }

    public function test_queued_failure_propagates_and_can_be_retried(): void
    {
        Queue::fake();
        Event::fake([NotificationSent::class]);
        $failure = new \RuntimeException('Gateway unavailable');
        $sms = \Mockery::mock(EasySms::class);
        $sms->shouldReceive('send')->once()->ordered()->andThrow($failure);
        $sms->shouldReceive('send')->once()->ordered()->andReturn(['sent' => true]);
        $this->app->instance(EasySms::class, $sms);
        Notifications::route('easySms', '13800138000')->notify(new QueuedSmsNotification);

        Queue::assertPushed(SendQueuedNotifications::class, function ($job) use ($failure) {
            $payload = serialize($job);
            try {
                unserialize($payload)->handle($this->app->make(ChannelManager::class));
                $this->fail('The gateway exception must reach the queue worker.');
            } catch (\RuntimeException $exception) {
                $this->assertSame($failure, $exception);
            }
            Event::assertNotDispatched(NotificationSent::class);
            unserialize($payload)->handle($this->app->make(ChannelManager::class));

            return true;
        });
        Event::assertDispatched(NotificationSent::class, fn ($event) => $event->response === ['sent' => true]);
    }

    public function test_should_send_can_cancel_delivery(): void
    {
        Event::fake([NotificationSent::class]);
        $sms = \Mockery::mock(EasySms::class);
        $sms->shouldNotReceive('send');
        $this->app->instance(EasySms::class, $sms);
        $notification = new class extends SmsNotification {
            public function shouldSend(object $notifiable, string $channel): bool
            {
                return false;
            }
        };

        Notifications::route('easySms', '13800138000')->notify($notification);
        Event::assertNotDispatched(NotificationSent::class);
    }

    public function test_sending_listener_can_cancel_delivery(): void
    {
        Event::fake([NotificationSent::class]);
        Event::listen(NotificationSending::class, fn () => false);
        $sms = \Mockery::mock(EasySms::class);
        $sms->shouldNotReceive('send');
        $this->app->instance(EasySms::class, $sms);

        Notifications::route('easySms', '13800138000')->notify(new SmsNotification);
        Event::assertNotDispatched(NotificationSent::class);
    }

    public function test_message_can_override_default_gateways(): void
    {
        $this->app['config']->set('easysms.default.gateways', ['unconfigured']);
        $notification = new class extends SmsNotification {
            public function toEasySms($notifiable)
            {
                return parent::toEasySms($notifiable)->setGateways(['errorlog']);
            }
        };

        $result = $this->app->make(EasySmsChannel::class)->send(new Recipient, $notification);
        $this->assertSame(['errorlog'], array_keys($result));
        $this->assertTrue($result['errorlog']['result']['dry_run']);
    }

    public function test_missing_route_skips_message_creation(): void
    {
        $recipient = new class {
            use Notifiable;
        };
        $notification = new class extends Notification {};
        $this->assertNull($this->app->make(EasySmsChannel::class)->send($recipient, $notification));
    }

    public function test_empty_gateway_config_and_message_overrides_are_normalized(): void
    {
        $sms = $this->app->make(EasySms::class);
        $sms->extend('empty', fn ($config) => new class($config) extends ErrorLogGateway {
            public function send(\Overtrue\EasySms\Contracts\PhoneNumberInterface $to, \Overtrue\EasySms\Contracts\MessageInterface $message, \Overtrue\EasySms\Support\Config $config): array
            {
                return ['marker' => $config->get('marker')];
            }
        });
        $message = new EasySmsMessage(['content' => 'test']);
        $result = $sms->send('13800138000', $message, ['empty']);
        $this->assertSame(['marker' => null], $result['empty']['result']);
        $result = $sms->send('13800138000', $message, ['empty' => ['marker' => 'override']]);
        $this->assertSame(['marker' => 'override'], $result['empty']['result']);
    }

    public function test_missing_custom_gateway_config_is_supported(): void
    {
        $this->app['config']->set('easysms', ['default' => ['gateways' => []]]);
        $this->assertInstanceOf(EasySms::class, $this->app->make('easysms'));
    }
}

class Recipient
{
    use Notifiable;

    public function routeNotificationForEasySms($notification)
    {
        return new PhoneNumber('13800138000', '86');
    }
}

class SmsNotification extends Notification
{
    public function via($notifiable)
    {
        return [EasySmsChannel::class];
    }

    public function toEasySms($notifiable)
    {
        return (new EasySmsMessage)->setContent('Test message')->setTemplate('test')->setData(['code' => '1234']);
    }
}

class QueuedSmsNotification extends SmsNotification implements ShouldQueue
{
    use Queueable;

    public $tries = 3;
    public $backoff = 10;
}
