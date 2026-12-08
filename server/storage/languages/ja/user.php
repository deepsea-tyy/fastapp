<?php

declare(strict_types=1);

return [
    'id' => 'ユーザーID（主キー）',
    'username' => 'ユーザー名',
    'user_type' => 'ユーザー種別（100はシステムユーザー）',
    'nickname' => 'ユーザーニックネーム',
    'phone' => '電話番号',
    'email' => 'メールアドレス',
    'avatar' => 'ユーザーアバター',
    'signed' => '自己紹介文',
    'dashboard' => '管理画面ホームの種類',
    'status' => 'ステータス（1: 有効 2: 無効）',
    'code' => '電話番号の国・地域コード',
    'mobile' => 'ログイン用電話番号',
    'invite_code' => '招待コード',
    'google2fa' => 'Google2FAシークレットキー',
    'login_ip' => '最終ログインIP',
    'login_time' => '最終ログイン日時',
    'backend_setting' => '管理画面設定データ',
    'created_by' => '作成者',
    'updated_by' => '更新者',
    'created_at' => '作成日時',
    'updated_at' => '更新日時',
    'remark' => '備考',
    'username_exist' => 'ユーザー名は既に存在します',
    'enums' => [
        'type' => [
            100 => 'システムユーザー',
            200 => '一般ユーザー',
        ],
        'status' => [
            1 => '有効',
            2 => '無効',
        ],
    ],
    'vcode' => '認証コード',
    'vcode_invalid' => '認証コードが不正です',
    'password' => 'パスワード',
    'password_error' => 'パスワードが不正です',
    'old_password_error' => '旧パスワードが不正です',
    'old_password' => '旧パスワード',
    'password_confirmation' => 'パスワード確認',
    'password_change_success' => 'パスワードを再設定しました',
    'disable' => 'アカウントが無効化されています',
];
