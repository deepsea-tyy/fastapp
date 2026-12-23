<?php

declare(strict_types=1);

namespace App\Common\Infra;

use App\Common\Tools;
use Hyperf\Guzzle\ClientFactory;
use Psr\Http\Message\ResponseInterface;

/** scheduler 唯一出口：推理 ensure 与拓展 extension-ensure 共用 HTTP / 状态 / 未安装信封。 */
final class SchedulerGateway
{
    private const CONNECT_TIMEOUT_SEC = 30.0;

    private const STATUS_CONNECT_TIMEOUT_SEC = 2.0;

    private const STATUS_TIMEOUT_SEC = 3.0;

    public const ERROR_NOT_INSTALLED = 'INFER_NOT_INSTALLED';

    private readonly string $schedulerUrl;

    private readonly \GuzzleHttp\Client $http;

    public function __construct(ClientFactory $clientFactory)
    {
        $this->schedulerUrl = (string) env('INFERKIT_SCHEDULER_URL', 'http://127.0.0.1:8001');
        $this->http = $clientFactory->create([
            'timeout' => 3600.0,
            'connect_timeout' => self::CONNECT_TIMEOUT_SEC,
            'verify' => false,
            'http_errors' => false,
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ]);
    }

    /**
     * @param  'POST'|'GET'|'DELETE'  $method
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    public function ensure(
        InferenceCapability|ExtensionCapability $cap,
        string $method,
        string $path,
        ?array $body = null,
        float $timeout = 10.0,
        float $connectTimeout = self::CONNECT_TIMEOUT_SEC,
    ): array {
        if (! $this->isSchedulerReady()) {
            return $this->notInstalledStatus($cap->value, $body);
        }

        $extension = $cap instanceof ExtensionCapability;
        $payload = [
            'protocol' => $extension ? 'inferkit.extension.ensure/1' : 'inferkit.ensure/1',
            'service' => $cap->value,
            'method' => $method,
            'path' => $path,
        ];
        if ($body != null) {
            $payload['body'] = $body;
        }
        if (! str_contains($path, 'jobs')) {
            Tools::console($payload);
        }

        try {
            return $this->json($this->http->post(
                $this->schedulerUrl . ($extension ? '/v1/scheduler/extension-ensure' : '/v1/scheduler/ensure'),
                [
                    'json' => $payload,
                    'timeout' => $timeout,
                    'connect_timeout' => $connectTimeout,
                ],
            ));
        } catch (\Throwable) {
            return $this->notInstalledStatus($cap->value, $body);
        }
    }

    /** GET /v1/scheduler/status：连接失败或 ok/running 非真 → 未安装或未启动 */
    private function isSchedulerReady(): bool
    {
        try {
            $data = $this->json($this->http->get(
                $this->schedulerUrl . '/v1/scheduler/status',
                [
                    'timeout' => self::STATUS_TIMEOUT_SEC,
                    'connect_timeout' => self::STATUS_CONNECT_TIMEOUT_SEC,
                ],
            ));

            return ($data['ok'] ?? false) == true && ($data['running'] ?? false) == true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function notInstalledStatus(string $service, ?array $body): array
    {
        $jobId = '';
        if (is_array($body)) {
            $jobId = trim((string) ($body['job_id'] ?? ''));
        }

        return [
            'protocol' => 'inferkit.job/1',
            'job_id' => $jobId,
            'service' => $service,
            'status' => 'failed',
            'progress' => [
                'stage' => 'infer',
                'percent' => 0,
                'phase' => '',
                'step' => 0,
                'total_steps' => 0,
                'assets' => null,
            ],
            'result' => null,
            'error_code' => self::ERROR_NOT_INSTALLED,
        ];
    }

    /** @return array<string, mixed> */
    private function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true) ?: [];
    }
}
