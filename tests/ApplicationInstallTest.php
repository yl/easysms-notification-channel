<?php

namespace Leonis\Notifications\EasySms\Tests;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ApplicationInstallTest extends TestCase
{
    private string $applicationPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->applicationPath = sys_get_temp_dir().'/easysms-app-'.bin2hex(random_bytes(8));
        foreach (['bootstrap/cache', 'config', 'storage/framework', 'storage/logs'] as $directory) {
            mkdir($this->applicationPath.'/'.$directory, 0777, true);
        }
        symlink(dirname(__DIR__).'/vendor', $this->applicationPath.'/vendor');
        file_put_contents($this->applicationPath.'/composer.json', '{"name":"tests/sms-application"}');
        file_put_contents($this->applicationPath.'/bootstrap/app.php', <<<'PHP'
<?php
return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
    ->withProviders([Leonis\Notifications\EasySms\EasySmsChannelServiceProvider::class])
    ->create();
PHP);
        file_put_contents($this->applicationPath.'/artisan', <<<'PHP'
<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput));
PHP);
        file_put_contents($this->applicationPath.'/config/logging.php', <<<'PHP'
<?php
return ['default' => 'single', 'channels' => ['single' => [
    'driver' => 'single', 'path' => storage_path('logs/sms.log'),
]]];
PHP);
        file_put_contents($this->applicationPath.'/.env', "APP_ENV=testing\nEASYSMS_GATEWAYS=errorlog\nEASYSMS_DRY_RUN=true\nEASYSMS_LOG_SENSITIVE=false\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->applicationPath);
        parent::tearDown();
    }

    public function test_publish_cache_and_send_in_fresh_application_processes(): void
    {
        $this->runPhp(['artisan', 'vendor:publish', '--tag=easysms-config', '--no-interaction']);
        $published = $this->applicationPath.'/config/easysms.php';
        $this->assertFileExists($published);
        $this->assertSame(file_get_contents(dirname(__DIR__).'/config/easysms.php'), file_get_contents($published));

        // Publishing again must preserve edits to the application's configuration.
        file_put_contents($published, "\n// Application-owned configuration.\n", FILE_APPEND);
        $this->runPhp(['artisan', 'vendor:publish', '--tag=easysms-config', '--no-interaction']);
        $this->assertStringContainsString('// Application-owned configuration.', file_get_contents($published));

        $this->runPhp(['artisan', 'config:cache', '--no-interaction']);
        $this->assertFileExists($this->applicationPath.'/bootstrap/cache/config.php');
        // A new process must use the cached settings rather than this changed .env.
        file_put_contents($this->applicationPath.'/.env', "EASYSMS_GATEWAYS=invalid\nEASYSMS_DRY_RUN=false\n");
        file_put_contents($this->applicationPath.'/send.php', <<<'PHP'
<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->configurationIsCached()) {
    throw new RuntimeException('Configuration cache was not loaded.');
}
$notification = new class extends Illuminate\Notifications\Notification {
    public function via($notifiable): array
    {
        return [Leonis\Notifications\EasySms\Channels\EasySmsChannel::class];
    }
    public function toEasySms($notifiable): Leonis\Notifications\EasySms\Messages\EasySmsMessage
    {
        return new Leonis\Notifications\EasySms\Messages\EasySmsMessage(['content' => 'secret-code-1234']);
    }
};
$response = null;
$app['events']->listen(Illuminate\Notifications\Events\NotificationSent::class, function ($event) use (&$response) {
    $response = $event->response;
});
Illuminate\Support\Facades\Notification::route('easySms', '+8613800138000')->notify($notification);
echo json_encode($response, JSON_THROW_ON_ERROR);
PHP);
        $result = json_decode($this->runPhp(['send.php']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('success', $result['errorlog']['status']);
        $this->assertTrue($result['errorlog']['result']['dry_run']);
        $log = file_get_contents($this->applicationPath.'/storage/logs/sms.log');
        $this->assertStringContainsString('**********8000', $log);
        $this->assertStringNotContainsString('13800138000', $log);
        $this->assertStringNotContainsString('secret-code-1234', $log);
        $this->runPhp(['artisan', 'config:clear', '--no-interaction']);
        $this->assertFileDoesNotExist($this->applicationPath.'/bootstrap/cache/config.php');
    }

    private function runPhp(array $arguments): string
    {
        $process = new Process([PHP_BINARY, ...$arguments], $this->applicationPath);
        $process->setTimeout(30);
        $process->mustRun();

        return $process->getOutput();
    }
}
