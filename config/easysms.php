<?php

/*
 * This file is part of the leonis/easysms-notification-channel.
 * (c) yangliulnn <yangliulnn@163.com>
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

return [
    // HTTP 请求的超时时间（秒）
    'timeout' => 5.0,

    // 默认发送配置
    'default' => [
        // 网关调用策略，默认：顺序调用
        'strategy' => \Overtrue\EasySms\Strategies\OrderStrategy::class,

        // 必须显式选择发送网关；生产环境不要用 errorlog 兜底。
        'gateways' => array_values(array_filter(array_map('trim', explode(',', env('EASYSMS_GATEWAYS', ''))))),
    ],

    // 可用的网关配置
    'gateways' => [
        // 日志网关默认记录后抛出异常，不代表短信已送达。
        'errorlog' => [
            'channel' => env('EASYSMS_LOG_CHANNEL'),
            'log_sensitive' => env('EASYSMS_LOG_SENSITIVE', false),
            // 仅本地开发时显式启用，表示模拟成功。
            'dry_run' => env('EASYSMS_DRY_RUN', false),
        ],

        // 云片
        'yunpian' => [
            'api_key' => env('EASYSMS_YUNPIAN_API_KEY', ''),
        ],

        // ...
    ],

    'custom_gateways' => [
        'errorlog' => \Leonis\Notifications\EasySms\Gateways\ErrorLogGateway::class,
        'winic' => \Leonis\Notifications\EasySms\Gateways\WinicGateway::class,
    ],
];
