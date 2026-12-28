<?php

declare(strict_types=1);

namespace App\Http;

use App\Common\PackageSignKeys;
use App\Common\ResultCode;
use App\Common\Tools;
use App\Exception\BusinessException;
use App\Model\Attachment;
use App\Model\User;
use Hyperf\Guzzle\ClientFactory;

/**
 * 桌面转发：调用方传入同路径，打到 PLATFORM_URL。说明只认 code/architecture/02-后端架构.md §九。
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
     * @param array<string, string> $headers 额外透传到平台的请求头（可覆盖系统头）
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
        if (PackageSignKeys::isDev()) return [$payload, 1];
        if (empty($payload['email'])) throw new BusinessException(message: 'invalid signature payload');
        $userId = User::query()->where(['email' => $payload['email'], 'status' => 1])->value('id');
        if (!$userId) throw new BusinessException(message: 'account not found');
        return [$payload, $userId];
    }

    /**
     * 个人账户签钥公钥（桌面本地用户 backend_setting.package_public_keys）。
     * 只认个人账户，缺失即报错；禁止回退平台级 PackageSignKeys::publicKeys()。
     */
    public function personalPublicKeys(int $userId): array
    {
        $keys = CurrentUser::backendSetting($userId, 'package_public_keys');
        if (!$keys) {
            throw new BusinessException(message: '未配置个人账户签钥 public');
        }

        return $keys;
    }

    /**
     * 桌面封包统一入口：当前用户注册邮箱 + 个人账户公钥，载荷带 email/ts 供 open() 定位用户。
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function seal(array $fields): array
    {
        $email = strtolower(trim($this->currentUser->user()?->email ?? ''));
        if (!$email) {
            throw new BusinessException(message: '邮箱不能为空');
        }
        $payload = array_merge(['email' => $email, 'ts' => time()], $fields);

        return PackageSignKeys::sealRequest($payload, $this->personalPublicKeys($this->currentUser->id()));
    }

    /**
     * 桌面本地图片二进制上报：签名字段 + multipart 文件流转发平台文件接口。
     * 只负责上传并返回平台附件，业务字段由调用方各自更新。
     *
     * @return array<string, mixed> 平台回包（附件 id / url）
     */
    public function uploadImage(Attachment $att): array
    {
        $path = $att->absoluteStoragePath();
        $filename = $att->origin_name ?: basename($path);
        $envelope = $this->seal([]);

        $handle = fopen($path, 'rb');
        try {
            return $this->requestMultipart('/api/file/image/upload', [
                [
                    'name' => 'envelope',
                    'contents' => json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ],
                [
                    'name' => 'file',
                    'contents' => $handle,
                    'filename' => $filename,
                ],
            ]);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param list<array<string, mixed>> $multipart
     * @return array<string, mixed>
     */
    private function requestMultipart(string $path, array $multipart): array
    {
        $base = rtrim((string) env('PLATFORM_URL', ''), '/');
        if (!$base) {
            throw new BusinessException(message: 'PLATFORM_URL 未配置');
        }
        $options = [
            'timeout' => 30.0,
            'connect_timeout' => 10.0,
            'http_errors' => false,
            'headers' => ['Accept-Language' => Tools::lang()],
            'multipart' => $multipart,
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

        return $this->parseResponse($response);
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
                'Accept-Language' => Tools::lang()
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

        return $this->parseResponse($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function parseResponse(\Psr\Http\Message\ResponseInterface $response): array
    {
        $payload = json_decode((string) $response->getBody(), true) ?: [];
        $code = (int) ($payload['code'] ?? 0);
        $message = (string) ($payload['message'] ?? '');
        if ($code != ResultCode::SUCCESS->value) {
            throw new BusinessException(message: $message);
        }

        return $payload['data'] ?? [];
    }
}
