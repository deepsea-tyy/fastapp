<?php

declare(strict_types=1);

namespace App\Http\Admin\Request;

use App\Common\Request\Traits\ActionRulesTrait;
use App\Common\Request\Traits\ClientIpRequestTrait;
use App\Common\Request\Traits\ClientOsTrait;
use App\Common\Request\Traits\NoAuthorizeTrait;
use Hyperf\Collection\Arr;
use Hyperf\Validation\Request\FormRequest;

class AccountRequest extends FormRequest
{
    use ActionRulesTrait;
    use ClientIpRequestTrait;
    use ClientOsTrait;
    use NoAuthorizeTrait;

    public function commonRules(): array
    {
        return [];
    }

    public function sendCodeRules(): array
    {
        return [
            'email' => 'required|email|max:50',
            'scene' => 'required|string|in:register,reset_password',
        ];
    }

    public function registerRules(): array
    {
        return [
            'email' => 'required|email|max:50',
            'vcode' => 'required|string|max:6',
            'password' => 'required|string|min:6|max:32',
        ];
    }

    public function resetPasswordRules(): array
    {
        return [
            'email' => 'required|email|max:50',
            'vcode' => 'required|string|max:6',
            'password' => 'required|string|min:6|max:32',
        ];
    }

    public function attributes(): array
    {
        return [
            'email' => trans('user.email'),
            'vcode' => trans('user.vcode'),
            'password' => trans('user.password'),
            'scene' => 'scene',
        ];
    }

    public function ip(): string
    {
        return Arr::first($this->getClientIps(), static fn ($ip) => $ip, '0.0.0.0');
    }
}
