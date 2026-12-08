<?php

declare(strict_types=1);

use App\Common\Tools;

return [
    'locale' => 'zh_CN',
    'fallback_locale' => 'zh_CN',
    'path' => Tools::storage_path('languages'),
    // 插件 ConfigProvider 声明的 src/languages 目录，合并到 trans() 查找链
    'paths' => [],
];
