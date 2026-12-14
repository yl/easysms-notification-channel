<?php

/*
 * This file is part of the leonis/easysms-notification-channel.
 * (c) yangliulnn <yangliulnn@163.com>
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Leonis\Notifications\EasySms\Channels;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Overtrue\EasySms\Contracts\PhoneNumberInterface;
use Overtrue\EasySms\EasySms;

class EasySmsChannel
{
    public function __construct(protected readonly EasySms $easySms)
    {
    }

    /**
     * Send the notification and return the gateway response for NotificationSent.
     */
    public function send(object $notifiable, Notification $notification): ?array
    {
        $to = $notifiable->routeNotificationFor('easySms', $notification);

        // Preserve the class-name route used by earlier versions of this package.
        if ($to === null && $notifiable instanceof AnonymousNotifiable) {
            $to = $notifiable->routeNotificationFor(self::class);
        }

        if (! $to) {
            return null;
        }

        // EasySMS 3.5 accepts strings at its public send boundary.
        if ($to instanceof PhoneNumberInterface) {
            $to = $to->getUniversalNumber();
        }

        return $this->easySms->send($to, $notification->toEasySms($notifiable));
    }
}
