<?php

declare(strict_types=1);

namespace App\Http\Admin\Controller;

use App\Common\AbstractController;
use App\Common\Result;
use App\Common\Service\VerifyCodeService;
use App\Exception\BusinessException;
use App\Http\Admin\Request\AccountRequest;
use App\Http\Admin\Service\Permission\RoleService;
use App\Http\CurrentUser;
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
    ) {
    }

    #[PostMapping(path: '/admin/account/sendCode')]
    public function sendCode(AccountRequest $request): Result
    {
        $validated = $request->validated();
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
        $vcode = (string) $validated['vcode'];

        if ($this->currentUser->findUser(['email' => $email, 'user_type' => Type::SYSTEM])
            || $this->currentUser->findUser(['username' => $email])) {
            throw new BusinessException(message: trans('user.username_exist'));
        }

        if (!VerifyCodeService::verify(
            VerifyCodeService::TYPE_EMAIL,
            $email,
            $vcode,
            VerifyCodeService::SCENE_REGISTER
        )) {
            throw new BusinessException(message: trans('auth.email_code_invalid'));
        }

        $nickname = strstr($email, '@', true);
        if (!$nickname) {
            $nickname = $email;
        }

        $user = $this->currentUser->createUser([
            'username' => $email,
            'email' => $email,
            'password' => $password,
            'user_type' => Type::SYSTEM->value,
            'status' => Status::Normal->value,
            'nickname' => $nickname,
        ]);

        if (!$user) {
            throw new BusinessException(message: trans('user.register_fail'));
        }

        $this->roleService->ensureRegisterDefault();
        $this->currentUser->grantRoles($user->id, [Role::CODE_REGISTER_DEFAULT]);

        $browser = $request->header('User-Agent') ?: 'unknown';

        return $this->success(
            $this->currentUser->formatToken(
                $user,
                $request->ip(),
                $browser,
                $request->os()
            )
        );
    }

    #[PostMapping(path: '/admin/account/resetPassword')]
    public function resetPassword(AccountRequest $request): Result
    {
        $validated = $request->validated();
        $email = (string) $validated['email'];
        $password = (string) $validated['password'];
        $vcode = (string) $validated['vcode'];

        $user = $this->currentUser->findUser([
            'email' => $email,
            'user_type' => Type::SYSTEM,
        ]);
        if (!$user) {
            throw new BusinessException(message: trans('auth.user_not_register'));
        }

        if (!VerifyCodeService::verify(
            VerifyCodeService::TYPE_EMAIL,
            $email,
            $vcode,
            VerifyCodeService::SCENE_RESET_PASSWORD
        )) {
            throw new BusinessException(message: trans('auth.email_code_invalid'));
        }

        $user->password = $password;
        $user->save();

        return $this->success();
    }
}
