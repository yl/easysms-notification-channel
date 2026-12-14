<?php

/*
 * This file is part of the leonis/easysms-notification-channel.
 * (c) yangliulnn <yangliulnn@163.com>
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Leonis\Notifications\EasySms\Gateways;

use Illuminate\Support\Facades\Log;
use Overtrue\EasySms\Contracts\MessageInterface;
use Overtrue\EasySms\Contracts\PhoneNumberInterface;
use Overtrue\EasySms\Gateways\Gateway;
use Overtrue\EasySms\Exceptions\GatewayErrorException;
use Overtrue\EasySms\Support\Config;

class ErrorLogGateway extends Gateway
{
    /**
     * Send a short message.
     */
    public function send(PhoneNumberInterface $to, MessageInterface $message, Config $config): array
    {
        $number = $to->getUniversalNumber();
        $context = [
            'to' => str_repeat('*', max(0, strlen($number) - 4)).substr($number, -4),
            'dry_run' => (bool) $config->get('dry_run', false),
        ];

        if ($config->get('log_sensitive', false)) {
            $context += [
                'content' => $message->getContent($this),
                'template' => $message->getTemplate($this),
                'data' => $message->getData($this),
            ];
            $context['to'] = $number;
        }

        Log::channel($config->get('channel'))->error('SMS logged; no message delivered.', $context);

        if (! $context['dry_run']) {
            throw new GatewayErrorException('The log gateway does not deliver SMS messages.', 0);
        }

        return ['dry_run' => true];
    }
}
