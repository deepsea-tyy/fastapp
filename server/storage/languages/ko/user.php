<?php

declare(strict_types=1);

return [
    'id' => '사용자 ID, 기본 키',
    'username' => '사용자 이름',
    'user_type' => '사용자 유형: (100 시스템 사용자)',
    'nickname' => '사용자 닉네임',
    'phone' => '전화번호',
    'email' => '사용자 이메일',
    'avatar' => '사용자 아바타',
    'signed' => '개인 서명',
    'dashboard' => '백오피스 홈 유형',
    'status' => '상태 (1 정상 2 비활성)',
    'code' => '휴대폰지역 코드',
    'mobile' => '로그인 휴대폰 번호',
    'invite_code' => '초대 코드',
    'google2fa' => 'Google2FA 비밀 키',
    'login_ip' => '마지막 로그인 IP',
    'login_time' => '마지막 로그인 시간',
    'backend_setting' => '백오피스 설정 데이터',
    'created_by' => '생성자',
    'updated_by' => '수정자',
    'created_at' => '생성 시간',
    'updated_at' => '수정 시간',
    'remark' => '비고',
    'username_exist' => '사용자 이름이 이미 존재합니다',
    'enums' => [
        'type' => [
            100 => '시스템 사용자',
            200 => '일반 사용자',
        ],
        'status' => [
            1 => '정상',
            2 => '비활성',
        ],
    ],
    'vcode' => '인증 코드',
    'vcode_invalid' => '인증 코드 오류',
    'password' => '비밀번호',
    'password_error' => '비밀번호 오류',
    'old_password_error' => '기존 비밀번호 오류',
    'old_password' => '기존 비밀번호',
    'password_confirmation' => '비밀번호 확인',
    'password_change_success' => '비밀번호 재설정 성공',
    'disable' => '계정이 비활성화되었습니다',
];
