<?php

declare(strict_types=1);

namespace App\Common;

/**
 * 平台包签钥：PACKAGE_SIGN_KEYS = major → {private, public}（base64）。
 */
final class PackageSignKeys
{
    public const ENV_KEY = 'PACKAGE_SIGN_KEYS';

    /**
     * @return array{private: string, public: string}
     */
    public static function generate(): array
    {
        $seed = random_bytes(SODIUM_CRYPTO_SIGN_SEEDBYTES);
        $keypair = sodium_crypto_sign_seed_keypair($seed);

        return [
            'private' => base64_encode($seed),
            'public' => base64_encode(sodium_crypto_sign_publickey($keypair)),
        ];
    }

    /**
     * @return array<string, array{private: string, public: string}>
     */
    public static function decode(string $raw): array
    {
        $raw = trim($raw);
        if (! $raw) {
            return [];
        }
        if (
            (str_starts_with($raw, '"') && str_ends_with($raw, '"'))
            || (str_starts_with($raw, "'") && str_ends_with($raw, "'"))
        ) {
            $raw = substr($raw, 1, -1);
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $major => $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $private = trim((string) ($entry['private'] ?? ''));
            $public = trim((string) ($entry['public'] ?? ''));
            if ($private && $public) {
                $out[(string) $major] = [
                    'private' => $private,
                    'public' => $public,
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<string, array{private: string, public: string}>
     */
    public static function map(): array
    {
        return self::decode((string) env(self::ENV_KEY, ''));
    }

    /** @return array<string, string> major → public */
    public static function publicKeys(): array
    {
        $out = [];
        foreach (self::map() as $major => $entry) {
            $out[$major] = $entry['public'];
        }

        return $out;
    }

    /** @return non-empty-string sodium keypair */
    public static function keypairForMajor(int $major): string
    {
        $map = self::map();
        $b64 = $map[(string) $major]['private'] ?? '';
        if (! $b64) {
            throw new \RuntimeException(
                $map
                    ? '未配置 major=' . $major . ' 的签钥 private'
                    : '未配置 ' . self::ENV_KEY
            );
        }
        $seed = base64_decode($b64, true);
        if (! $seed || strlen($seed) != SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            throw new \RuntimeException('major=' . $major . ' 的 private 须为 32 字节 base64');
        }

        return sodium_crypto_sign_seed_keypair($seed);
    }
}
