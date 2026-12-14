<?php

namespace Leonis\Notifications\EasySms\Tests;

use Illuminate\Support\Facades\Log;
use Leonis\Notifications\EasySms\EasySmsChannelServiceProvider;
use Leonis\Notifications\EasySms\Gateways\ErrorLogGateway;
use Leonis\Notifications\EasySms\Messages\EasySmsMessage;
use Orchestra\Testbench\TestCase;
use Overtrue\EasySms\EasySms;
use Overtrue\EasySms\Exceptions\GatewayErrorException;
use Overtrue\EasySms\Exceptions\NoGatewayAvailableException;
use Overtrue\EasySms\PhoneNumber;
use Overtrue\EasySms\Support\Config;

class ErrorLogGatewayTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [EasySmsChannelServiceProvider::class];
    }

    public function test_default_configuration_has_no_enabled_gateway_or_example_key(): void
    {
        $this->assertSame([], config('easysms.default.gateways'));
        $this->assertSame('', config('easysms.gateways.yunpian.api_key'));
    }

    public function test_default_logging_is_redacted_and_does_not_report_delivery(): void
    {
        Log::shouldReceive('channel')->once()->with(null)->andReturnSelf();
        Log::shouldReceive('error')->once()->with('SMS logged; no message delivered.', [
            'to' => '**********8000', 'dry_run' => false,
        ]);
        $message = (new EasySmsMessage)->setContent(fn () => throw new \LogicException('Content must not be read'));
        $this->expectException(GatewayErrorException::class);
        (new ErrorLogGateway([]))->send(new PhoneNumber('13800138000', '86'), $message, new Config([]));
    }

    public function test_detailed_logging_and_dry_run_require_explicit_opt_in(): void
    {
        Log::shouldReceive('channel')->once()->with('smslog')->andReturnSelf();
        Log::shouldReceive('error')->once()->with('SMS logged; no message delivered.', [
            'to' => '+8613800138000', 'dry_run' => true,
            'content' => 'test', 'template' => 'test-id', 'data' => ['code' => '1234'],
        ]);
        $result = (new ErrorLogGateway([]))->send(
            new PhoneNumber('13800138000', '86'),
            new EasySmsMessage(['content' => 'test', 'template' => 'test-id', 'data' => ['code' => '1234']]),
            new Config(['channel' => 'smslog', 'log_sensitive' => true, 'dry_run' => true]),
        );
        $this->assertSame(['dry_run' => true], $result);
    }

    public function test_failed_sms_is_not_hidden_by_log_fallback(): void
    {
        Log::shouldReceive('channel')->once()->andReturnSelf();
        Log::shouldReceive('error')->once();
        $sms = $this->app->make(EasySms::class);
        $sms->extend('failed', fn ($config) => new class($config) extends ErrorLogGateway {
            public function send(\Overtrue\EasySms\Contracts\PhoneNumberInterface $to, \Overtrue\EasySms\Contracts\MessageInterface $message, Config $config): array
            {
                throw new GatewayErrorException('Provider unavailable', 0);
            }
        });

        try {
            $sms->send('13800138000', new EasySmsMessage(['content' => 'test']), ['failed', 'errorlog']);
            $this->fail('Logging must not turn failed delivery into success.');
        } catch (NoGatewayAvailableException $exception) {
            $this->assertInstanceOf(GatewayErrorException::class, $exception->getExceptions()['failed']);
            $this->assertInstanceOf(GatewayErrorException::class, $exception->getExceptions()['errorlog']);
        }
    }
}
