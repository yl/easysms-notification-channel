<?php

/*
 * This file is part of the leonis/easysms-notification-channel.
 * (c) yangliulnn <yangliulnn@163.com>
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Leonis\Notifications\EasySms;

use Illuminate\Support\ServiceProvider;
use Leonis\Notifications\EasySms\Support\EasySms as EasySmsClient;
use Overtrue\EasySms\EasySms;

class EasySmsChannelServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/easysms.php' => config_path('easysms.php'),
            ], 'easysms-config');
        }
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/easysms.php', 'easysms');

        $this->app->singleton(EasySms::class, function ($app) {
            $config = $app['config']->get('easysms', []);
            $easySms = new EasySmsClient($config);

            foreach (($config['custom_gateways'] ?? []) as $name => $gateway) {
                $easySms->extend($name, function ($gatewayConfig) use ($gateway) {
                    return new $gateway($gatewayConfig);
                });
            }

            return $easySms;
        });

        $this->app->alias(EasySms::class, 'easysms');
    }
}
