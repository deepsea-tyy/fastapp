<?php

declare(strict_types=1);

namespace App\Http;

use App\Common\PackageSignKeys;
use App\Common\ResultCode;
use App\Exception\BusinessException;
use App\Model\User;
use Hyperf\Guzzle\ClientFactory;

/**
 * 桌面转发：调用方传入同路径，打到 PLATFORM_URL。说明只认 code/02-后端架构.md §九。
 */
final class PlatformClient
{
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly CurrentUser $currentUser,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function post(string $path, array $body = []): array
    {
        return $this->request('post', $path, $body);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers 需要透传到平台的请求头（如 Accept-Language）
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = [], array $headers = []): array
    {
        return $this->request('get', $path, $query, $headers);
    }

    /**
     * 平台验签：解包载荷并定位平台用户。
     *
     * @param array<string, mixed> $body
     * @return array{array<string, mixed>, int} 载荷与平台用户 id
     */
    public function open(array $body): array
    {
        $payload = PackageSignKeys::openRequest($body);
        if (empty($payload['email']) && env('APP_DEBUG', false)) {
            try {
                return [$payload, $this->currentUser->id()];
            } catch (\Throwable) {
                return [$payload, 0];
            }
        }
        if (empty($payload['email'])) {
            throw new BusinessException(message: 'invalid signature payload');
        }
        $userId = User::query()->where(['email' => $payload['email'], 'status' => 1])->value('id');
        if (!$userId) {
            throw new BusinessException(message: 'account not found');
        }

        return [$payload, $userId];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $data, array $headers = []): array
    {
        $base = rtrim((string) env('PLATFORM_URL', ''), '/');
        if (!$base) {
            throw new BusinessException(message: 'PLATFORM_URL 未配置');
        }

        $options = [
            'timeout' => 30.0,
            'connect_timeout' => 10.0,
            'http_errors' => false,
            'headers' => array_merge([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ], $headers),
        ];
        if ($method == 'get') {
            $options['query'] = $data;
        } else {
            $options['json'] = $data;
        }
        $proxy = trim((string) env('APP_HTTP_PROXY', ''));
        if ($proxy) {
            $options['proxy'] = $proxy;
        }

        try {
            $client = $this->clientFactory->create();
            $response = $method == 'get'
                ? $client->get($base . $path, $options)
                : $client->post($base . $path, $options);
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
