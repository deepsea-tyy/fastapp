<?php

declare(strict_types=1);

namespace App\Http;

use App\Common\ResultCode;
use App\Exception\BusinessException;
use Hyperf\Guzzle\ClientFactory;

/**
 * 桌面转发：调用方传入同路径，打到 PLATFORM_URL。说明只认 code/02-后端架构.md §九。
 */
final class PlatformClient
{
    public function __construct(
        private readonly ClientFactory $clientFactory,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function post(string $path, array $body = []): array
    {
        $base = rtrim((string) env('PLATFORM_URL', ''), '/');
        if (!$base) {
            throw new BusinessException(message: 'PLATFORM_URL 未配置');
        }

        $options = [
            'timeout' => 30.0,
            'connect_timeout' => 10.0,
            'http_errors' => false,
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
            'json' => $body,
        ];
        $proxy = trim((string) env('APP_HTTP_PROXY', ''));
        if ($proxy) {
            $options['proxy'] = $proxy;
        }

        try {
            $response = $this->clientFactory->create()->post($base . $path, $options);
        } catch (\Throwable $e) {
            throw new BusinessException(message: $e->getMessage());
        }

        $payload = json_decode((string) $response->getBody(), true) ?: [];
        $code = (int) ($payload['code'] ?? 0);
        $message = (string) ($payload['message'] ?? '');
        if ($code != ResultCode::SUCCESS->value) {
            throw new BusinessException(message: $message);
        }

        return $payload['data'] ?? [];
    }
}
