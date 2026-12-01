<?php

declare(strict_types=1);

namespace App\Http\Admin\Controller;

use App\Common\AbstractController;
use App\Common\Result;
use App\Common\Service\VerifyCodeService;
use App\Common\Tools;
use App\Exception\BusinessException;
use App\Http\Admin\Request\AccountRequest;
use App\Http\Admin\Service\Permission\RoleService;
use App\Http\CurrentUser;
use App\Http\PlatformClient;
use App\Model\Enums\User\Status;
use App\Model\Enums\User\Type;
use App\Model\Permission\Role;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\PostMapping;

#[Controller]
final class AccountController extends AbstractController
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly RoleService $roleService,
        private readonly PlatformClient $platformClient,
    ) {
    }

    #[PostMapping(path: '/admin/account/sendCode')]
    public function sendCode(AccountRequest $request): Result
    {
        $validated = $request->validated();

        if (Tools::is_desktop_runtime()) {
            $this->platformClient->post('/admin/account/sendCode', $validated);

            return $this->success();
        }

        $email = (string) $validated['email'];
        $scene = (string) $validated['scene'];

        $systemUser = $this->currentUser->findUser([
            'email' => $email,
            'user_type' => Type::SYSTEM,
        ]);

        if ($scene == VerifyCodeService::SCENE_REGISTER) {
            if ($systemUser || $this->currentUser->findUser(['username' => $email])) {
                throw new BusinessException(message: trans('user.username_exist'));
            }
        } else {
            if (!$systemUser) {
                throw new BusinessException(message: trans('auth.user_not_register'));
            }
        }

        $result = VerifyCodeService::send(
            VerifyCodeService::TYPE_EMAIL,
            $email,
            $scene
        );

        return $result['success'] ? $this->success(message: $result['message']) : $this->error($result['message']);
    }

    #[PostMapping(path: '/admin/account/register')]
    public function register(AccountRequest $request): Result
    {
        $validated = $request->validated();
        $email = (string) $validated['email'];
        $password = (string) $validated['password'];
        $desktop = Tools::is_desktop_runtime();
        $publicKeys = [];

        if ($desktop) {
            $platformData = $this->platformClient->post('/admin/account/register', $validated);
            $publicKeys = $platformData['package_public_keys'] ?? [];
        } else {
            if ($this->currentUser->findUser(['email' => $email, 'user_type' => Type::SYSTEM])
                || $this->currentUser->findUser(['username' => $email])) {
                throw new BusinessException(message: trans('user.username_exist'));
            }

            if (!VerifyCodeService::verify(
                VerifyCodeService::TYPE_EMAIL,
                $email,
                (string) $validated['vcode'],
                VerifyCodeService::SCENE_REGISTER
            )) {
                throw new BusinessException(message: trans('auth.email_code_invalid'));
            }
        }

        $nickname = strstr($email, '@', true) ?: $email;
        $userPayload = [
            'username' => $email,
            'email' => $email,
            'password' => $password,
            'user_type' => Type::SYSTEM->value,
            'status' => Status::Normal->value,
            'nickname' => $nickname,
        ];
        if ($publicKeys) {
            $userPayload['package_public_keys'] = $publicKeys;
        }

        $user = $this->currentUser->createUser($userPayload);

        if ($desktop) {
            $this->roleService->ensureSuperAdmin();
            $this->currentUser->grantRoles($user->id, [Role::CODE_SUPER_ADMIN]);
        } else {
            $this->roleService->ensureRegisterDefault();
            $this->currentUser->grantRoles($user->id, [Role::CODE_REGISTER_DEFAULT]);
        }

        $token = $this->currentUser->formatToken(
            $user,
            $request->ip(),
            $request->header('User-Agent') ?: 'unknown',
            $request->os()
        );

        if (!$desktop) {
            $backendSetting = $user->adminSetting?->backend_setting ?? [];
            $keys = $backendSetting['package_public_keys'] ?? [];
            if ($keys) {
                $token['package_public_keys'] = $keys;
            }
        }

        return $this->success($token);
    }

    #[PostMapping(path: '/admin/account/resetPassword')]
    public function resetPassword(AccountRequest $request): Result
    {
        $validated = $request->validated();
        $email = (string) $validated['email'];
        $password = (string) $validated['password'];

        if (Tools::is_desktop_runtime()) {
            $this->platformClient->post('/admin/account/resetPassword', $validated);
        }

        $user = $this->currentUser->findUser([
            'email' => $email,
            'user_type' => Type::SYSTEM,
        ]);
        if (!$user) {
            throw new BusinessException(message: trans('auth.user_not_register'));
        }

        if (!Tools::is_desktop_runtime()
            && !VerifyCodeService::verify(
                VerifyCodeService::TYPE_EMAIL,
                $email,
                (string) $validated['vcode'],
                VerifyCodeService::SCENE_RESET_PASSWORD
            )) {
            throw new BusinessException(message: trans('auth.email_code_invalid'));
        }

        $user->password = $password;
        $user->save();

        return $this->success();
    }
}
