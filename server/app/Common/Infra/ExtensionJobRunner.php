<?php

declare(strict_types=1);

namespace App\Common\Infra;

use Hyperf\Coroutine\Coroutine;
use Plugin\Ds\StoryStudio\WebSocket\StoryStudioError;

/** 拓展接口任务：extension-ensure 发起 + 轮询至终态。 */
final class ExtensionJobRunner
{
    private const POLL_INTERVAL_SEC = 1.0;

    private const POLL_MAX_WAIT_SEC = 3600.0;

    private const REQUEST_TIMEOUT_SEC = 30.0;

    public function __construct(
        private readonly SchedulerGateway $gateway,
    ) {}

    /**
     * @param  array<string, mixed>  $body  SchedulerBody::extension(...)
     * @param  callable(array<string, mixed>): void|null  $onStatus
     * @param  callable(): bool|null  $shouldCancel
     * @return array<string, mixed>
     */
    public function pollUntilDone(
        ExtensionCapability $capability,
        string $path,
        array $body,
        string $jobId,
        ?callable $onStatus = null,
        ?callable $shouldCancel = null,
    ): array {
        if (! $jobId) {
            throw new \InvalidArgumentException(trans('support.error.job_id_required'));
        }
        if ($shouldCancel && $shouldCancel()) {
            throw new StoryStudioError(StoryStudioError::JobCancelled);
        }

        $body['job_id'] = $jobId;

        $initial = $this->gateway->ensure(
            $capability,
            'POST',
            $path,
            $body,
            self::REQUEST_TIMEOUT_SEC,
        );
        if ($this->isTerminalStatus($initial)) {
            return $this->finishStatus($initial);
        }
        if ($onStatus) {
            $onStatus($initial);
        }

        $deadline = microtime(true) + self::POLL_MAX_WAIT_SEC;
        while (microtime(true) < $deadline) {
            if ($shouldCancel && $shouldCancel()) {
                throw new StoryStudioError(StoryStudioError::JobCancelled);
            }
            $status = $this->gateway->ensure(
                $capability,
                'GET',
                'extension-jobs/' . $jobId,
                null,
                self::REQUEST_TIMEOUT_SEC,
            );
            if ($this->isTerminalStatus($status)) {
                return $this->finishStatus($status);
            }
            if ($onStatus) {
                $onStatus($status);
            }
            Coroutine::sleep(self::POLL_INTERVAL_SEC);
        }

        throw new StoryStudioError(StoryStudioError::InferPollTimeout);
    }

    /** @param  array<string, mixed>  $status */
    private function isTerminalStatus(array $status): bool
    {
        return in_array($status['status'] ?? '', ['done', 'failed', 'cancelled']);
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private function finishStatus(array $status): array
    {
        $st = (string) ($status['status'] ?? '');
        if ($st == 'failed') {
            if (($status['error_code'] ?? '') == SchedulerGateway::ERROR_NOT_INSTALLED) {
                throw new StoryStudioError(StoryStudioError::InferNotInstalled);
            }
            $msg = trim((string) ($status['error'] ?? ''));
            throw new \RuntimeException($msg ?: trans('support.error.extension_task_failed'));
        }
        if ($st == 'cancelled') {
            throw new StoryStudioError(StoryStudioError::JobCancelled);
        }

        return $status;
    }
}
