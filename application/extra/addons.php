<?php

return [
    'autoload' => false,
    'hooks' => [
        'epay_config_init' => [
            'epay',
        ],
        'addon_action_begin' => [
            'epay',
        ],
        'action_begin' => [
            'epay',
        ],
    ],
    'route' => [],
    'priority' => [],
    'domain' => '',
    'debug' => false,
];
