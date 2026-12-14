<?php

/*
 * This file is part of the leonis/easysms-notification-channel.
 * (c) yangliulnn <yangliulnn@163.com>
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Leonis\Notifications\EasySms\Gateways;

use Overtrue\EasySms\Contracts\MessageInterface;
use Overtrue\EasySms\Contracts\PhoneNumberInterface;
use Overtrue\EasySms\Exceptions\GatewayErrorException;
use Overtrue\EasySms\Gateways\Gateway;
use Overtrue\EasySms\Support\Config;
use Overtrue\EasySms\Traits\HasHttpRequest;

class WinicGateway extends Gateway
{
    use HasHttpRequest;

    public const string ENDPOINT_URL = 'http://service.winic.org:8009/sys_port/gateway/index.asp';
    public const string INTERNATIONAL_ENDPOINT_URL = 'http://service2.winic.org/service.asmx/SendInternationalMessages';

    /**
     * Send a short message.
     *
     * @throws \Overtrue\EasySms\Exceptions\GatewayErrorException
     */
    public function send(PhoneNumberInterface $to, MessageInterface $message, Config $config): array
    {
        if ($to->inChineseMainland()) {
            return $this->mainlandChina($to, $message, $config);
        }

        return $this->international($to, $message, $config);
    }

    /**
     * @throws \Overtrue\EasySms\Exceptions\GatewayErrorException
     */
    private function mainlandChina(PhoneNumberInterface $to, MessageInterface $message, Config $config): array
    {
        $params = [
            'id' => iconv('utf-8', 'gb2312', $config->get('id')),
            'pwd' => $config->get('pwd'),
            'to' => $to->getNumber(),
            'content' => iconv('utf-8', 'gb2312', $message->getContent($this)),
        ];

        $response = $this->post(self::ENDPOINT_URL, $params);

        if (! is_string($response) || ! preg_match('/^(-?\d{3})(?:\/[^\r\n]+)*$/D', trim($response))) {
            throw new GatewayErrorException('Invalid Winic domestic response.', 0);
        }

        $result = explode('/', trim($response));

        if ('000' !== $result[0]) {
            throw new GatewayErrorException('Winic domestic request failed.', (int) $result[0], $result);
        }

        return $result;
    }

    /**
     * @throws \Overtrue\EasySms\Exceptions\GatewayErrorException
     */
    private function international(PhoneNumberInterface $to, MessageInterface $message, Config $config): array
    {
        $params = [
            'uid' => $config->get('id'),
            'pwd' => $config->get('pwd'),
            'tos' => $to->getIDDCode() . $to->getNumber(),
            'msg' => $message->getContent($this),
            'otime' => '',
        ];

        $headers = [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ];

        /** @var array|string $response */
        $response = $this->post(self::INTERNATIONAL_ENDPOINT_URL, $params, $headers);

        // EasySMS unwraps XML responses into an array.
        $value = is_array($response) ? ($response[0] ?? null) : $response;
        $result = is_string($value) ? trim(strip_tags($value)) : '';

        if ($result === '' || ! ctype_digit($result)) {
            throw new GatewayErrorException('Winic international request failed: '.$result, 0, ['response' => $response]);
        }

        return ['result' => $result];
    }
}
