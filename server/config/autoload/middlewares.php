<?php

declare(strict_types=1);

use App\Common\Middleware\CorsMiddleware;
use App\Common\Middleware\RequestHeaderMiddleware;
use App\Common\Middleware\TrustedProxyMiddleware;
use App\Common\Middleware\TranslationMiddleware;
use Hyperf\Validation\Middleware\ValidationMiddleware;

return [
    'http' => [
        // 请求头处理中间件，必须放在第一位
        // 移除 Accept-Encoding 避免 Swoole Content-Length 警告和卡顿
        RequestHeaderMiddleware::class,
        // 可信代理：只有 remote_addr 命中 TRUSTED_PROXIES 时才信任 XFF，防伪造真实 IP
        TrustedProxyMiddleware::class,
        // 多语言识别中间件
        TranslationMiddleware::class,
        // 验证器中间件,处理 formRequest 验证器
        ValidationMiddleware::class,
        // 跨域中间件，正式环境建议关闭。使用 Nginx 等代理服务器处理跨域问题。
        CorsMiddleware::class,
    ],
];
