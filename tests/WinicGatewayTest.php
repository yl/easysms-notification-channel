<?php

namespace Leonis\Notifications\EasySms\Tests;

use Leonis\Notifications\EasySms\Gateways\WinicGateway;
use Leonis\Notifications\EasySms\Messages\EasySmsMessage;
use Overtrue\EasySms\Exceptions\GatewayErrorException;
use Overtrue\EasySms\PhoneNumber;
use Overtrue\EasySms\Support\Config;
use PHPUnit\Framework\TestCase;

class WinicGatewayTest extends TestCase
{
    public function test_domestic_number_without_country_code_and_gateway_callback(): void
    {
        $gateway = new StubWinicGateway([]);
        $gateway->response = '000/1';
        $message = (new EasySmsMessage)->setContent(fn ($driver) => $driver === $gateway ? 'test' : throw new \LogicException);
        $result = $gateway->send(new PhoneNumber('13800138000'), $message, new Config(['id' => 'test', 'pwd' => 'secret']));
        $this->assertSame(['000', '1'], $result);
        $this->assertSame(WinicGateway::ENDPOINT_URL, $gateway->endpoint);
        $this->assertSame('test', $gateway->params['content']);
    }

    public function test_domestic_invalid_responses_raise_gateway_exception(): void
    {
        foreach (['', 'garbage', [], null, '000/', "000/1\nextra", '500/error'] as $response) {
            $gateway = new StubWinicGateway([]);
            $gateway->response = $response;
            try {
                $gateway->send(new PhoneNumber('13800138000'), new EasySmsMessage(['content' => 'test']), new Config(['id' => 'test']));
                $this->fail('Expected invalid response to fail.');
            } catch (GatewayErrorException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function test_international_invalid_responses_raise_gateway_exception(): void
    {
        foreach (['', [], null, ['unexpected' => '1'], [['nested']], '<string>error</string>'] as $response) {
            $gateway = new StubWinicGateway([]);
            $gateway->response = $response;
            try {
                $gateway->send(new PhoneNumber('2025550123', '1'), new EasySmsMessage(['content' => 'test']), new Config([]));
                $this->fail('Expected invalid response to fail.');
            } catch (GatewayErrorException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function test_international_xml_array_is_returned_as_array(): void
    {
        $gateway = new StubWinicGateway([]);
        $gateway->response = ['1'];
        $this->assertSame(['result' => '1'], $gateway->send(new PhoneNumber('2025550123', '1'), new EasySmsMessage(['content' => 'test']), new Config([])));
    }

    public function test_international_raw_xml_is_supported(): void
    {
        $gateway = new StubWinicGateway([]);
        $gateway->response = '<?xml version="1.0"?><string xmlns="http://tempuri.org/">1</string>';
        $this->assertSame(['result' => '1'], $gateway->send(new PhoneNumber('2025550123', '1'), new EasySmsMessage(['content' => 'test']), new Config([])));
    }

    public function test_international_failure_throws_gateway_exception(): void
    {
        $gateway = new StubWinicGateway([]);
        $gateway->response = ['-1'];
        $this->expectException(GatewayErrorException::class);
        $gateway->send(new PhoneNumber('2025550123', '1'), new EasySmsMessage(['content' => 'test']), new Config([]));
    }
}

class StubWinicGateway extends WinicGateway
{
    public mixed $response;
    public string $endpoint;
    public array $params;

    protected function post($endpoint, $params = [], $headers = [])
    {
        $this->endpoint = $endpoint;
        $this->params = $params;

        return $this->response;
    }
}
