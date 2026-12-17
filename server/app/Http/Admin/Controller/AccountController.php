<?php

declare(strict_types=1);

namespace App\Http\Admin\Controller;

use App\Common\AbstractController;
use App\Common\PackageSignKeys;
use App\Common\Result;
use App\Common\Service\AttachmentService;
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
        private readonly AttachmentService $attachmentService,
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
            'user_type' => Type::UNIVERSAL,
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
            if ($this->currentUser->findUser(['email' => $email, 'user_type' => Type::UNIVERSAL])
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
            'user_type' => Type::UNIVERSAL->value,
            'status' => Status::Normal->value,
            'nickname' => $nickname,
        ];
        if ($publicKeys) {
            $userPayload['package_public_keys'] = $publicKeys;
        }

        $user = $this->currentUser->createUser($userPayload);

        // 注册是无账户操作：角色授权只做数据写入，不穿插需要登录态的超管自检
        if ($desktop) {
            $this->roleService->ensureSuperAdmin();
            $this->currentUser->assignRoles($user->id, [Role::CODE_SUPER_ADMIN]);
        } else {
            $this->roleService->ensureRegisterDefault();
            $this->currentUser->assignRoles($user->id, [Role::CODE_REGISTER_DEFAULT]);
        }

        $token = $this->currentUser->formatToken(
            $user,
            $request->ip(),
            $request->header('User-Agent') ?: 'unknown',
            $request->os()
        );

        if (!$desktop) {
            $keys = PackageSignKeys::publicKeys();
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
            'user_type' => Type::UNIVERSAL,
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

    /**
     * 账户信息（昵称 / 签名 / 头像）：桌面封包转发平台；平台解包按邮箱定位用户。
     * 桌面邮箱只取注入的 CurrentUser，禁止前端传邮箱；与密码更新（permission/update）分离。
     */
    #[PostMapping(path: '/admin/account/updateInfo')]
    public function updateInfo(AccountRequest $request): Result
    {
        $profile = [
            'nickname' => (string) $request->input('nickname', ''),
            'signed' => (string) $request->input('signed', ''),
            'avatar' => (string) $request->input('avatar', ''),
        ];

        if (Tools::is_desktop_runtime()) {
            // 桌面：邮箱取自注入的 CurrentUser，公钥只取该账户 backendSetting，忽略请求里的 email
            $user = $this->currentUser->user();
            if (!$user) {
                throw new BusinessException(message: trans('auth.user_not_register'));
            }
            $userId = $user->id;

            // 本地同步更新：必做，与平台转发结果无关
            $this->currentUser->updateUser($userId, $profile);

            // 平台转发失败可接收：异常不外抛，仍按成功返回
            try {
                // 先上传本地头像拿到平台附件，再走资料接口更新平台头像
                $platformProfile = $profile;
                $avatar = $this->attachmentService->findById($profile['avatar']);
                if ($avatar) {
                    $uploaded = $this->platformClient->uploadImage($avatar);
                    $platformProfile['avatar'] = (string) $uploaded['id'];
                }

                $this->platformClient->post(
                    '/admin/account/updateInfo',
                    $this->platformClient->seal($platformProfile),
                );
            } catch (\Throwable $e) {
            }

            return $this->success();
        }

        // 平台：解包后按邮箱定位用户；web 端非转发请求回退为请求数据 + 当前登录用户
        try {
            [$payload, $userId] = $this->platformClient->open($request->all());
        } catch (\Throwable) {
            $payload = $request->all();
            $userId = $this->currentUser->id();
        }
        $this->currentUser->updateUser($userId, array_intersect_key($payload, $profile));

        return $this->success();
    }
}
