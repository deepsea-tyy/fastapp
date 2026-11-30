<?php

declare(strict_types=1);

use App\Common\Tools;

return [
    'scan' => [
        'paths' => [
            Tools::app_root() . '/app',
        ],
        'collectors' => [],
        'ignore_annotations' => [],
    ],
];
