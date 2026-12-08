<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => ':attribute은(는) 반드시 수락해야 합니다.',
    'active_url' => ':attribute은(는) 유효한 URL이 아닙니다.',
    'after' => ':attribute은(는) :date 이후의 날짜여야 합니다.',
    'after_or_equal' => ':attribute은(는) :date 이후이거나 같은 날짜여야 합니다.',
    'alpha' => ':attribute은(는) 알파벳만 포함할 수 있습니다.',
    'alpha_dash' => ':attribute은(는) 알파벳, 숫자, 하이픈(-), 밑줄(_)만 포함할 수 있습니다.',
    'alpha_num' => ':attribute은(는) 알파벳과 숫자만 포함할 수 있습니다.',
    'array' => ':attribute은(는) 배열이어야 합니다.',
    'before' => ':attribute은(는) :date 이전의 날짜여야 합니다.',
    'before_or_equal' => ':attribute은(는) :date 이전이거나 같은 날짜여야 합니다.',
    'between' => [
        'numeric' => ':attribute은(는) :min과 :max 사이여야 합니다.',
        'file' => ':attribute은(는) :min킬로바이트와 :max킬로바이트 사이여야 합니다.',
        'string' => ':attribute은(는) :min자와 :max자 사이여야 합니다.',
        'array' => ':attribute은(는) :min개와 :max개 사이여야 합니다.',
    ],
    'boolean' => ':attribute 필드는 true 또는 false여야 합니다.',
    'confirmed' => ':attribute 확인이 일치하지 않습니다.',
    'date' => ':attribute은(는) 유효한 날짜가 아닙니다.',
    'date_format' => ':attribute은(는) :format 형식과 일치하지 않습니다.',
    'different' => ':attribute과(와) :other은(는) 서로 달라야 합니다.',
    'digits' => ':attribute은(는) :digits자리 숫자여야 합니다.',
    'digits_between' => ':attribute은(는) :min자리와 :max자리 사이여야 합니다.',
    'dimensions' => ':attribute은(는) 이미지 크기가 유효하지 않습니다.',
    'distinct' => ':attribute 필드에 중복된 값이 있습니다.',
    'email' => ':attribute은(는) 유효한 이메일 주소여야 합니다.',
    'exists' => '선택한 :attribute은(는) 유효하지 않습니다.',
    'file' => ':attribute은(는) 파일이어야 합니다.',
    'filled' => ':attribute 필드는 필수입니다.',
    'gt' => [
        'numeric' => ':attribute은(는) :value보다 커야 합니다.',
        'file' => ':attribute은(는) :value킬로바이트보다 커야 합니다.',
        'string' => ':attribute은(는) :value자보다 커야 합니다.',
        'array' => ':attribute은(는) :value개보다 많아야 합니다.',
    ],
    'gte' => [
        'numeric' => ':attribute은(는) :value 이상이어야 합니다.',
        'file' => ':attribute은(는) :value킬로바이트 이상이어야 합니다.',
        'string' => ':attribute은(는) :value자 이상이어야 합니다.',
        'array' => ':attribute은(는) :value개 이상이어야 합니다.',
    ],
    'image' => ':attribute은(는) 이미지여야 합니다.',
    'in' => '선택한 :attribute은(는) 유효하지 않습니다.',
    'in_array' => ':attribute 필드가 :other에 존재하지 않습니다.',
    'integer' => ':attribute은(는) 정수여야 합니다.',
    'ip' => ':attribute은(는) 유효한 IP 주소여야 합니다.',
    'ipv4' => ':attribute은(는) 유효한 IPv4 주소여야 합니다.',
    'ipv6' => ':attribute은(는) 유효한 IPv6 주소여야 합니다.',
    'json' => ':attribute은(는) 유효한 JSON 문자열이어야 합니다.',
    'lt' => [
        'numeric' => ':attribute은(는) :value보다 작아야 합니다.',
        'file' => ':attribute은(는) :value킬로바이트보다 작아야 합니다.',
        'string' => ':attribute은(는) :value자보다 작아야 합니다.',
        'array' => ':attribute은(는) :value개보다 적어야 합니다.',
    ],
    'lte' => [
        'numeric' => ':attribute은(는) :value 이하여야 합니다.',
        'file' => ':attribute은(는) :value킬로바이트 이하여야 합니다.',
        'string' => ':attribute은(는) :value자 이하여야 합니다.',
        'array' => ':attribute은(는) :value개 이하여야 합니다.',
    ],
    'max' => [
        'numeric' => ':attribute은(는) :max보다 클 수 없습니다.',
        'file' => ':attribute은(는) :max킬로바이트보다 클 수 없습니다.',
        'string' => ':attribute은(는) :max자보다 길 수 없습니다.',
        'array' => ':attribute은(는) :max개보다 많을 수 없습니다.',
    ],
    'mimes' => ':attribute 파일 형식은 다음이어야 합니다: :values.',
    'mimetypes' => ':attribute 파일 MIME 형식은 다음이어야 합니다: :values.',
    'min' => [
        'numeric' => ':attribute은(는) :min 이상이어야 합니다.',
        'file' => ':attribute은(는) :min킬로바이트 이상이어야 합니다.',
        'string' => ':attribute은(는) :min자 이상이어야 합니다.',
        'array' => ':attribute은(는) :min개 이상이어야 합니다.',
    ],
    'not_in' => '선택한 :attribute은(는) 유효하지 않습니다.',
    'not_regex' => ':attribute은(는) 지정된 정규식과 일치할 수 없습니다.',
    'numeric' => ':attribute은(는) 숫자여야 합니다.',
    'present' => ':attribute 필드가 존재해야 합니다.',
    'regex' => ':attribute 형식이 유효하지 않습니다.',
    'required' => ':attribute 필드는 필수입니다.',
    'required_if' => ':other이(가) :value일 때 :attribute 필드는 필수입니다.',
    'required_unless' => ':other이(가) :values에 포함되지 않는 한 :attribute 필드는 필수입니다.',
    'required_with' => ':values이(가) 존재할 때 :attribute 필드는 필수입니다.',
    'required_with_all' => ':values이(가) 존재할 때 :attribute 필드는 필수입니다.',
    'required_without' => ':values이(가) 존재하지 않을 때 :attribute 필드는 필수입니다.',
    'required_without_all' => ':values이(가) 모두 존재하지 않을 때 :attribute 필드는 필수입니다.',
    'same' => ':attribute과(와) :other은(는) 일치해야 합니다.',
    'size' => [
        'numeric' => ':attribute은(는) :size여야 합니다.',
        'file' => ':attribute은(는) :size킬로바이트여야 합니다.',
        'string' => ':attribute은(는) :size자여야 합니다.',
        'array' => ':attribute은(는) :size개여야 합니다.',
    ],
    'starts_with' => ':attribute은(는) :values으로 시작해야 합니다.',
    'string' => ':attribute은(는) 문자열이어야 합니다.',
    'timezone' => ':attribute은(는) 유효한 시간대여야 합니다.',
    'unique' => ':attribute이(가) 이미 사용 중입니다.',
    'uploaded' => ':attribute 업로드에 실패했습니다.',
    'url' => ':attribute 형식이 유효하지 않습니다.',
    'uuid' => ':attribute은(는) 유효한 UUID가 아닙니다.',
    'max_if' => [
        'numeric' => ':other이(가) :value일 때 :attribute은(는) :max보다 클 수 없습니다.',
        'file' => ':other이(가) :value일 때 :attribute은(는) :max킬로바이트보다 클 수 없습니다.',
        'string' => ':other이(가) :value일 때 :attribute은(는) :max자보다 길 수 없습니다.',
        'array' => ':other이(가) :value일 때 :attribute은(는) :max개보다 많을 수 없습니다.',
    ],
    'min_if' => [
        'numeric' => ':other이(가) :value일 때 :attribute은(는) :min 이상이어야 합니다.',
        'file' => ':other이(가) :value일 때 :attribute은(는) :min킬로바이트 이상이어야 합니다.',
        'string' => ':other이(가) :value일 때 :attribute은(는) :min자 이상이어야 합니다.',
        'array' => ':other이(가) :value일 때 :attribute은(는) :min개 이상이어야 합니다.',
    ],
    'between_if' => [
        'numeric' => ':other이(가) :value일 때 :attribute은(는) :min과 :max 사이여야 합니다.',
        'file' => ':other이(가) :value일 때 :attribute은(는) :min킬로바이트와 :max킬로바이트 사이여야 합니다.',
        'string' => ':other이(가) :value일 때 :attribute은(는) :min자와 :max자 사이여야 합니다.',
        'array' => ':other이(가) :value일 때 :attribute은(는) :min개와 :max개 사이여야 합니다.',
    ],
    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap attribute place-holders
    | with something more reader friendly such as E-Mail Address instead
    | of "email". This simply helps us make messages a little cleaner.
    |
    */

    'attributes' => [],
    'phone_number' => ':attribute은(는) 유효한 전화번호여야 합니다.',
    'telephone_number' => ':attribute은(는) 유효한 휴대폰 번호여야 합니다.',

    'chinese_word' => ':attribute은(는) 유효한 문자(한글/영문, 숫자, 밑줄)만 포함해야 합니다.',
    'sequential_array' => ':attribute은(는) 순차 배열이어야 합니다.',
];
