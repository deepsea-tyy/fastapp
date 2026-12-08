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

    'accepted' => ':attribute に同意する必要があります',
    'active_url' => ':attribute は有効なURLではありません',
    'after' => ':attribute は :date より後の日付にする必要があります',
    'after_or_equal' => ':attribute は :date 以降の日付にする必要があります',
    'alpha' => ':attribute はアルファベットのみ使用できます',
    'alpha_dash' => ':attribute はアルファベット、数字、ハイフン、アンダースコアのみ使用できます',
    'alpha_num' => ':attribute はアルファベットと数字のみ使用できます',
    'array' => ':attribute は配列にする必要があります',
    'before' => ':attribute は :date より前の日付にする必要があります',
    'before_or_equal' => ':attribute は :date 以前の日付にする必要があります',
    'between' => [
        'numeric' => ':attribute は :min から :max の間にする必要があります',
        'file' => ':attribute は :min から :max KB の間にする必要があります',
        'string' => ':attribute は :min から :max 文字の間にする必要があります',
        'array' => ':attribute は :min から :max 件の間にする必要があります',
    ],
    'boolean' => ':attribute は true または false にする必要があります',
    'confirmed' => ':attribute と確認用の入力が一致しません',
    'date' => ':attribute は有効な日付ではありません',
    'date_format' => ':attribute は :format 形式と一致しません',
    'different' => ':attribute と :other は異なる必要があります',
    'digits' => ':attribute は :digits 桁にする必要があります',
    'digits_between' => ':attribute は :min 桁から :max 桁の間にする必要があります',
    'dimensions' => ':attribute の画像サイズが不正です',
    'distinct' => ':attribute に重複した値があります',
    'email' => ':attribute は有効なメールアドレスにする必要があります',
    'exists' => '選択された :attribute は無効です',
    'file' => ':attribute はファイルにする必要があります',
    'filled' => ':attribute は必須です',
    'gt' => [
        'numeric' => ':attribute は :value より大きい必要があります',
        'file' => ':attribute は :value KB より大きい必要があります',
        'string' => ':attribute は :value 文字より大きい必要があります',
        'array' => ':attribute は :value 件より大きい必要があります',
    ],
    'gte' => [
        'numeric' => ':attribute は :value 以上にする必要があります',
        'file' => ':attribute は :value KB 以上にする必要があります',
        'string' => ':attribute は :value 文字以上にする必要があります',
        'array' => ':attribute は :value 件以上にする必要があります',
    ],
    'image' => ':attribute は画像にする必要があります',
    'in' => '選択された :attribute は無効です',
    'in_array' => ':attribute は :other に含まれていません',
    'integer' => ':attribute は整数にする必要があります',
    'ip' => ':attribute は有効なIPアドレスにする必要があります',
    'ipv4' => ':attribute は有効なIPv4アドレスにする必要があります',
    'ipv6' => ':attribute は有効なIPv6アドレスにする必要があります',
    'json' => ':attribute は有効なJSON文字列にする必要があります',
    'lt' => [
        'numeric' => ':attribute は :value より小さい必要があります',
        'file' => ':attribute は :value KB より小さい必要があります',
        'string' => ':attribute は :value 文字より小さい必要があります',
        'array' => ':attribute は :value 件より小さい必要があります',
    ],
    'lte' => [
        'numeric' => ':attribute は :value 以下にする必要があります',
        'file' => ':attribute は :value KB 以下にする必要があります',
        'string' => ':attribute は :value 文字以下にする必要があります',
        'array' => ':attribute は :value 件以下にする必要があります',
    ],
    'max' => [
        'numeric' => ':attribute は :max 以下にする必要があります',
        'file' => ':attribute は :max KB 以下にする必要があります',
        'string' => ':attribute は :max 文字以下にする必要があります',
        'array' => ':attribute は :max 件以下にする必要があります',
    ],
    'mimes' => ':attribute のファイル形式は :values にする必要があります',
    'mimetypes' => ':attribute のMIMEタイプは :values にする必要があります',
    'min' => [
        'numeric' => ':attribute は :min 以上にする必要があります',
        'file' => ':attribute は :min KB 以上にする必要があります',
        'string' => ':attribute は :min 文字以上にする必要があります',
        'array' => ':attribute は :min 件以上にする必要があります',
    ],
    'not_in' => '選択された :attribute は無効です',
    'not_regex' => ':attribute は指定された正規表現に一致できません',
    'numeric' => ':attribute は数値にする必要があります',
    'present' => ':attribute は入力に含める必要があります',
    'regex' => ':attribute の形式が不正です',
    'required' => ':attribute は必須です',
    'required_if' => ':other が :value の場合、:attribute は必須です',
    'required_unless' => ':other が :values のいずれでもない場合、:attribute は必須です',
    'required_with' => ':values が入力されている場合、:attribute は必須です',
    'required_with_all' => ':values がすべて入力されている場合、:attribute は必須です',
    'required_without' => ':values が入力されていない場合、:attribute は必須です',
    'required_without_all' => ':values がすべて入力されていない場合、:attribute は必須です',
    'same' => ':attribute と :other は一致する必要があります',
    'size' => [
        'numeric' => ':attribute は :size にする必要があります',
        'file' => ':attribute は :size KB にする必要があります',
        'string' => ':attribute は :size 文字にする必要があります',
        'array' => ':attribute は :size 件にする必要があります',
    ],
    'starts_with' => ':attribute は :values で始める必要があります ',
    'string' => ':attribute は文字列にする必要があります',
    'timezone' => ':attribute は有効なタイムゾーンにする必要があります',
    'unique' => ':attribute は既に使用されています',
    'uploaded' => ':attribute のアップロードに失敗しました',
    'url' => ':attribute の形式が不正です',
    'uuid' => ':attribute は有効なUUIDではありません',
    'max_if' => [
        'numeric' => ':other が :value の場合、:attribute は :max 以下にする必要があります',
        'file' => ':other が :value の場合、:attribute は :max KB 以下にする必要があります',
        'string' => ':other が :value の場合、:attribute は :max 文字以下にする必要があります',
        'array' => ':other が :value の場合、:attribute は :max 件以下にする必要があります',
    ],
    'min_if' => [
        'numeric' => ':other が :value の場合、:attribute は :min 以上にする必要があります',
        'file' => ':other が :value の場合、:attribute は :min KB 以上にする必要があります',
        'string' => ':other が :value の場合、:attribute は :min 文字以上にする必要があります',
        'array' => ':other が :value の場合、:attribute は :min 件以上にする必要があります',
    ],
    'between_if' => [
        'numeric' => ':other が :value の場合、:attribute は :min から :max の間にする必要があります',
        'file' => ':other が :value の場合、:attribute は :min から :max KB の間にする必要があります',
        'string' => ':other が :value の場合、:attribute は :min から :max 文字の間にする必要があります',
        'array' => ':other が :value の場合、:attribute は :min から :max 件の間にする必要があります',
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
            'rule-name' => 'カスタムメッセージ',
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
    'phone_number' => ':attribute は有効な電話番号にする必要があります',
    'telephone_number' => ':attribute は有効な固定電話番号にする必要があります',

    'chinese_word' => ':attribute は有効な文字（中国語・英語・数字・アンダースコア）のみ使用できます',
    'sequential_array' => ':attribute は連続した配列にする必要があります',
];
