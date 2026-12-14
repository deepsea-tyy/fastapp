<?php

declare(strict_types=1);

namespace App\Common\Middleware;

use App\Common\Request\Request;
use App\Common\Request\Traits\ClientIpRequestConstant;
use App\Http\Admin\Request\AccountRequest;
use App\Http\Admin\Request\PassportRequest;
use App\Http\Api\Request\UserRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 可信代理：仅在 remote_addr 命中配置时信任 X-Forwarded-For，避免客户端伪造真实 IP。
 * 未配置代理时保持 remote_addr，直连场景下不可伪造。
 */
class TrustedProxyMiddleware implements MiddlewareInterface
{
    /** trait 的静态属性按使用类各自隔离，需逐个设置。 */
    private const CONSUMERS = [
        Request::class,
        UserRequest::class,
        AccountRequest::class,
        PassportRequest::class,
    ];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $proxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', '')),
        )));
        if ($proxies) {
            foreach (self::CONSUMERS as $consumer) {
                $consumer::setTrustedProxies(
                    $proxies,
                    ClientIpRequestConstant::HEADER_X_FORWARDED_FOR,
                );
            }
        }

        return $handler->handle($request);
    }
}
