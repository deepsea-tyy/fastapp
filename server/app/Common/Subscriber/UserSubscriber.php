<?php

declare(strict_types=1);


namespace App\Common\Subscriber;

use App\Common\Event\RequestOperationEvent;
use App\Common\Event\UserAdminLoginEvent;
use App\Common\Event\UserAccountEvent;
use App\Common\Event\UserRegisterEvent;
use App\Common\Tools;
use App\Http\Admin\Service\Logstash\UserAdminOperationLogService;
use App\Http\CurrentUser;
use App\Model\UserAccountLog;
use Hyperf\Engine\Coroutine;
use Hyperf\Event\Annotation\Listener;
use Hyperf\Event\Contract\ListenerInterface;

#[Listener]
class UserSubscriber implements ListenerInterface
{
    public function __construct(
        private readonly UserAdminOperationLogService $logService,
        private readonly CurrentUser                  $currentUser
    )
    {
    }

    public function listen(): array
    {
        return [
            UserAccountEvent::class,
            UserRegisterEvent::class,
            UserAdminLoginEvent::class,
            RequestOperationEvent::class,
        ];
    }

    public function process(object $event): void
    {
        Coroutine::create(function () use ($event) {
            try {
                if ($event instanceof UserAccountEvent) {
                    $user = $event->getUser();
                    $res = [];
                    $res['user_id'] = $user->id;
                    $res['ip'] = $event->getIp();
                    $res['os'] = $event->getOs(); // 操作系统
                    $res['device_id'] = $event->getDeviceId();
                    $res['type'] = $event->getType();
                    UserAccountLog::create($res);
                } else if ($event instanceof RequestOperationEvent) {
                    $userId = $event->getUserId();
                    $user = $this->currentUser->user($userId);
                    if (empty($user)) {
                        return;
                    }
                    $this->logService->save([
                        'username' => $user->username,
                        'method' => $event->getMethod(),
                        'router' => $event->getPath(),
                        'ip' => $event->getIp(),
                        'service_name' => $event->getOperation(),
                        'request_params' => $event->getRequestParams(),
                    ]);
                } else if ($event instanceof UserAdminLoginEvent) {
                    $user = $event->getUser();
                    UserAccountLog::create([
                        'user_id' => $user->id,
                        'ip' => $event->getIp(),
                        'os' => $event->getOs(),
                        'device_id' => $event->getBrowser(),
                        'type' => 1,
                    ]);
                }
            } catch (\Exception $exception) {
                Tools::logAsync(implode('|', [$exception->getMessage(), $exception->getFile(), $exception->getLine()]), 'error', 'event');
            }
        });
    }
}
