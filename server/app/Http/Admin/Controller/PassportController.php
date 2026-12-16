<?php

declare(strict_types=1);


namespace App\Http\Admin\Controller;

use App\Common\AbstractController;
use App\Common\Middleware\AdminTokenMiddleware;
use App\Common\PackageSignKeys;
use App\Common\Result;
use App\Common\Tools;
use App\Common\Service\TwoFactorAuthService;
use App\Exception\BusinessException;
use App\Http\Admin\Request\PassportRequest;
use App\Http\Admin\Service\Permission\RoleService;
use App\Http\CurrentUser;
use App\Http\PlatformClient;
use App\Model\Enums\User\Status;
use App\Model\Enums\User\Type;
use App\Model\Permission\Role;
use Hyperf\Context\RequestContext;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\GetMapping;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Annotation\PostMapping;
#[Controller]
final class PassportController extends AbstractController
{

    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly TwoFactorAuthService $twoFAService,
        private readonly RoleService $roleService,
        private readonly PlatformClient $platformClient,
    )
    {
    }

    #[PostMapping(path: '/admin/passport/login')]
    public function login(PassportRequest $request): Result
    {
        $validated = $request->validated();
        $username = (string)$validated['username'];
        $password = (string)$validated['password'];

        // 先查本地：系统账号与通用账号都算本地账号；桌面仅本地不存在时才走平台验证
        $user = $this->currentUser->findUser([
            'username' => $username,
            'user_type' => [Type::UNIVERSAL->value, Type::SYSTEM->value],
        ]);
        $desktop = Tools::is_desktop_runtime();
        if (!$user && $desktop) {
            $platformData = $this->platformClient->post('/admin/passport/login', $validated);
            if (!empty($platformData['verify_again'])) {
                return $this->success(['verify_again' => $platformData['verify_again']]);
            }

            $user = $this->currentUser->createUser([
                'username' => $username,
                'email' => filter_var($username, FILTER_VALIDATE_EMAIL) ?: '',
                'password' => $password,
                'user_type' => Type::SYSTEM->value,
                'status' => Status::Normal->value,
                'nickname' => strstr($username, '@', true) ?: $username,
                'package_public_keys' => $platformData['package_public_keys'] ?? [],
            ]);
            $this->roleService->ensureSuperAdmin();
            $this->currentUser->assignRoles($user->id, [Role::CODE_SUPER_ADMIN]);
        }
        if (!$user || !$user->verifyPassword($password)) {
            throw new BusinessException(message: trans('user.password_error'));
        }
        // 根据验证码类型进行验证
        if (env('Login_ADMIN_CAPTCHA')) {
            // 验证图形验证码
            $code = $validated['code'] ?? '';
            $cacheKey = 'admin:captcha:' . $request->ip();
            $cache = Tools::getCache();
            $storedCode = $cache->get($cacheKey);

            if (!$storedCode || strtolower($storedCode) !== strtolower($code)) {
                throw new BusinessException(message: trans('user.vcode_invalid'));
            }

            $cache->delete($cacheKey);
        }
        if (empty($validated['google2fa_code']) && $user->google2fa) {
            return $this->success(['verify_again' => 'google2fa_code']);
        }
        if ($user->google2fa) {
            $this->twoFAService->verifyGoogle2fa($user->google2fa, $validated['google2fa_code']);
        }

        $browser = $request->header('User-Agent') ?: 'unknown';
        $token = $this->currentUser->formatToken(
            $user,
            $request->ip(),
            $browser,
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

    #[PostMapping(path: '/admin/passport/logout')]
    #[Middleware(AdminTokenMiddleware::class)]
    public function logout(): Result
    {
        $this->currentUser->logout(RequestContext::get()->getAttribute('token'));
        return $this->success();
    }

    #[GetMapping(path: '/admin/passport/getInfo')]
    #[Middleware(AdminTokenMiddleware::class)]
    public function getInfo(): Result
    {
        $user = $this->currentUser->getInfo($this->currentUser->id());
        $user->is_google2fa = $user->google2fa ? 1 : 0;
        $user->nickname = $user->profile?->nickname;
        $user->avatar = $user->profile?->avatar;
        $user->signed = $user->profile?->signed;
        $user->lang = $user->profile?->lang;
        $user->theme = CurrentUser::backendSetting($user->id)['theme'] ?? 'light';
        return $this->success($user);
    }

    #[GetMapping(path: '/admin/passport/refresh')]
    public function refresh(): Result
    {
        $token = $this->getRequest()->input('refresh_token');
        if (empty($token)) {
            throw new BusinessException(message: trans('jwt.token_required'));
        }
        $pasToken = $this->currentUser->getJwt()->parserRefreshToken($token);
        $tokenData = $this->currentUser->refreshToken($pasToken);
        return $this->success($tokenData);
    }

    #[GetMapping(path: '/admin/passport/captcha')]
    public function captcha(): Result
    {
        // 生成验证码
        $code = $this->generateCaptchaCode();
        $image = $this->generateCaptchaImage($code);

        $request = RequestContext::get();
        $serverParams = $request->getServerParams();
        $ip = $serverParams['remote_addr'] ?? '0.0.0.0';
        $cacheKey = 'admin:captcha:' . $ip;
        Tools::getCache()->set($cacheKey, $code, 300);

        return $this->success([
            'image' => 'data:image/png;base64,' . base64_encode($image),
        ]);
    }

    #[GetMapping(path: '/admin/passport/google2fa/qrcode')]
    #[Middleware(AdminTokenMiddleware::class)]
    public function google2faQrcode(): Result
    {
        $user = $this->currentUser->user();
        if ($user->google2fa) {
            throw new BusinessException(message: trans('auth.google_code_bind'));
        }

        $secret = $this->twoFAService->generateSecret();
        $qrCodeUrl = $this->twoFAService->generateQrCodeUrl($secret, $user->email ?: ($user->username ?: $user->mobile));
        $qrcodeBase64 = $this->twoFAService->generateQrCodeBase64($qrCodeUrl);

        return $this->success([
            'google2fa' => $secret,
            'qrcode' => $qrcodeBase64,
        ]);
    }

    #[PostMapping(path: '/admin/passport/google2fa/bind')]
    #[Middleware(AdminTokenMiddleware::class)]
    public function google2faBind(PassportRequest $request): Result
    {
        $validated = $request->validated();
        $user = $this->currentUser->user();
        $secret = $validated['google2fa'];
        $code = $validated['google2fa_code'];

        if ($user->google2fa) {
            throw new BusinessException(message: trans('auth.google_code_bind'));
        }

        $this->twoFAService->verifyGoogle2fa($secret, $code);
        $user->google2fa = $secret;
        $user->save();

        return $this->success(message: trans('auth.bind_success'));
    }

    #[PostMapping(path: '/admin/passport/google2fa/unbind')]
    #[Middleware(AdminTokenMiddleware::class)]
    public function google2faUnbind(PassportRequest $request): Result
    {
        $validated = $request->validated();
        $user = $this->currentUser->user();
        $code = $validated['google2fa_code'];

        if (empty($user->google2fa)) {
            throw new BusinessException(message: trans('auth.google_code_unbind'));
        }

        $this->twoFAService->verifyGoogle2fa($user->google2fa, $code);
        $user->google2fa = '';
        $user->save();

        return $this->success(message: trans('auth.unbind_success'));
    }

    /**
     * 生成验证码字符串
     */
    private function generateCaptchaCode(int $length = 4): string
    {
        $pool = 'abcdefghjkmnpqrstuvwxyz23456789';
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $pool[random_int(0, strlen($pool) - 1)];
        }
        return $code;
    }

    /**
     * 生成验证码图片
     */
    private function generateCaptchaImage(string $code): string
    {
        $width = 120;
        $height = 36;

        // 创建画布
        $image = imagecreatetruecolor($width, $height);

        // 设置背景色（浅色）
        $bgColor = imagecolorallocate($image, random_int(230, 255), random_int(230, 255), random_int(230, 255));
        imagefill($image, 0, 0, $bgColor);

        // 绘制验证码文字
        $fontSize = 20;
        $x = 15;
        $fontPath = '';//字体


        for ($i = 0; $i < strlen($code); $i++) {
            $textColor = imagecolorallocate($image, random_int(80, 150), random_int(80, 150), random_int(80, 150));
            $y = $height / 2 + 8;

            if ($fontPath) {
                imagettftext($image, $fontSize, 0, $x, $y, $textColor, $fontPath, $code[$i]);
            } else {
                imagestring($image, 5, $x, $y - 12, $code[$i], $textColor);
            }
            $x += 24;
        }

        // 绘制干扰线
        for ($i = 0; $i < 5; $i++) {
            $lineColor = imagecolorallocate($image, random_int(180, 230), random_int(180, 230), random_int(180, 230));
            imageline($image, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $lineColor);
        }

        // 绘制干扰点
        for ($i = 0; $i < 40; $i++) {
            $pointColor = imagecolorallocate($image, random_int(150, 200), random_int(150, 200), random_int(150, 200));
            imagesetpixel($image, random_int(0, $width), random_int(0, $height), $pointColor);
        }

        // 输出图片
        ob_start();
        imagepng($image);
        $imageData = ob_get_contents();
        ob_end_clean();
        imagedestroy($image);

        return $imageData;
    }

}
