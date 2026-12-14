<?php

namespace Leonis\Notifications\EasySms\Support;

use Overtrue\EasySms\EasySms as BaseEasySms;
use Overtrue\EasySms\Support\Config;

class EasySms extends BaseEasySms
{
    protected function formatGateways(array $gateways): array
    {
        $formatted = parent::formatGateways($gateways);

        // EasySMS 3.5 leaves empty gateway settings as arrays, but gateway
        // send() implementations require Config even when no options are set.
        foreach ($formatted as $name => $config) {
            if (is_array($config)) {
                $formatted[$name] = new Config($config);
            }
        }

        return $formatted;
    }
}
