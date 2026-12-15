<?php

declare(strict_types=1);

namespace App\Common;

use App\Exception\BusinessException;

/**
 * 全局签钥（说明只认 code/02-后端架构.md）。
 * Ed25519 签验 ⊥ Box 封包解包，互不穿插；Box 内正常 / 调试通道分流，算法不混写。
 */
final class PackageSignKeys
{
    public const ENV_KEY = 'PACKAGE_SIGN_KEYS';

    public static function isDev(): bool
    {
        return env('APP_ENV', 'prod') == 'dev';
    }

    // ─── 钥库 ───────────────────────────────────────────────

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
        if (!$raw) {
            return [];
        }
        if (
            (str_starts_with($raw, '"') && str_ends_with($raw, '"'))
            || (str_starts_with($raw, "'") && str_ends_with($raw, "'"))
        ) {
            $raw = substr($raw, 1, -1);
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $major => $entry) {
            if (!is_array($entry)) {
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

    /** @param array<string, string>|null $publicKeys major → public */
    public static function latestMajor(?array $publicKeys = null): int
    {
        $keys = $publicKeys ?? self::publicKeys();
        $majors = [];
        foreach (array_keys($keys) as $k) {
            $n = (int) $k;
            if ($n > 0) {
                $majors[] = $n;
            }
        }
        if (!$majors) {
            throw new BusinessException(message: '未配置 ' . self::ENV_KEY);
        }

        return max($majors);
    }

    public static function publicForMajor(int $major, ?array $publicKeys = null): string
    {
        $keys = $publicKeys ?? self::publicKeys();
        $b64 = trim((string) ($keys[(string) $major] ?? ''));
        if (!$b64) {
            throw new BusinessException(message: '未配置 major=' . $major . ' 的 public');
        }

        return $b64;
    }

    /** @return non-empty-string sodium Ed25519 keypair */
    public static function keypairForMajor(int $major): string
    {
        $map = self::map();
        $b64 = $map[(string) $major]['private'] ?? '';
        if (!$b64) {
            throw new \RuntimeException(
                $map
                    ? '未配置 major=' . $major . ' 的签钥 private'
                    : '未配置 ' . self::ENV_KEY
            );
        }
        $seed = base64_decode($b64, true);
        if (!$seed || strlen($seed) != SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            throw new \RuntimeException('major=' . $major . ' 的 private 须为 32 字节 base64');
        }

        return sodium_crypto_sign_seed_keypair($seed);
    }

    // ─── Ed25519：detached 签 / 验 ─────────────────────────

    /** @return non-empty-string hex */
    public static function signDetached(string $material, int $major): string
    {
        $sk = sodium_crypto_sign_secretkey(self::keypairForMajor($major));
        $sig = sodium_crypto_sign_detached($material, $sk);

        return bin2hex($sig);
    }

    public static function verifyDetached(string $material, string $signatureHex, int $major): bool
    {
        $sig = @hex2bin(strtolower(trim($signatureHex)));
        if (!$sig || strlen($sig) != SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        $pk = sodium_crypto_sign_publickey(self::keypairForMajor($major));

        return sodium_crypto_sign_verify_detached($sig, $material, $pk);
    }

    // ─── Box（X25519 sealed box）：封包 / 解包 ──────────────
    //
    // 载荷：JSON 对象（email / ts + 业务字段，接口由路由区分）
    // 请求：{signature: string, major: int}；debug 下直传载荷
    // 正常 / 调试两条算法各自连续，只在入口分流，不互相穿插

    /**
     * 组请求：debug 直传载荷，正常走 sealed box。
     *
     * @param array<string, mixed> $payload 封包结构
     * @param array<string, string> $publicKeys major → public（个人账户公钥，必传；不回退平台公钥）
     * @return array<string, mixed> 请求结构；debug 下为载荷本身
     */
    public static function sealRequest(array $payload, array $publicKeys): array
    {
        if (self::isDev()) {
            return $payload;
        }

        $major = self::latestMajor($publicKeys);

        return [
            'signature' => self::seal($payload, $major, self::publicForMajor($major, $publicKeys)),
            'major' => $major,
        ];
    }

    /**
     * 拆请求：debug 直传或解 base64(JSON)，正常解 sealed box。
     *
     * @param array<string, mixed> $body 请求结构
     * @return array<string, mixed> 封包结构
     */
    public static function openRequest(array $body): array
    {
        if (self::isDev()) {
            return empty($body['signature'])
                ? $body
                : self::open((string) $body['signature'], 0);
        }

        return self::open((string) ($body['signature'] ?? ''), (int) ($body['major'] ?? 0));
    }

    /**
     * 封包：debug 只做 base64(JSON)，正常走 X25519 sealed box。
     *
     * @param array<string, mixed> $payload 封包结构
     * @param string $publicB64 封包 public（个人账户，必传；不回退平台公钥）
     */
    public static function seal(array $payload, int $major, string $publicB64): string
    {
        $plain = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!$plain) {
            throw new BusinessException(message: '封包载荷无效');
        }
        if (self::isDev()) {
            return base64_encode($plain);
        }

        $edPk = base64_decode(trim($publicB64), true);
        if (!$edPk || strlen($edPk) != SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new BusinessException(message: '封包 public 无效');
        }
        $xPk = sodium_crypto_sign_ed25519_pk_to_curve25519($edPk);

        return base64_encode(sodium_crypto_box_seal($plain, $xPk));
    }

    /**
     * 解包：debug 只解 base64(JSON)，正常走 X25519 sealed box。
     *
     * @return array<string, mixed> 封包结构
     */
    public static function open(string $sealedB64, int $major): array
    {
        $sealedB64 = trim($sealedB64);
        if (!$sealedB64) {
            throw new BusinessException(message: '解包签名无效');
        }

        if (self::isDev()) {
            $plain = base64_decode($sealedB64, true);
            if (!$plain) {
                throw new BusinessException(message: '解包载荷无效');
            }
        } else {
            if ($major <= 0) {
                throw new BusinessException(message: '解包签名无效');
            }
            $raw = base64_decode($sealedB64, true);
            if (!$raw) {
                throw new BusinessException(message: '解包签名无效');
            }

            $edKp = self::keypairForMajor($major);
            $xSk = sodium_crypto_sign_ed25519_sk_to_curve25519(sodium_crypto_sign_secretkey($edKp));
            $xPk = sodium_crypto_sign_ed25519_pk_to_curve25519(sodium_crypto_sign_publickey($edKp));
            $boxKp = sodium_crypto_box_keypair_from_secretkey_and_publickey($xSk, $xPk);
            $plain = sodium_crypto_box_seal_open($raw, $boxKp);
            if ($plain === false) {
                throw new BusinessException(message: '解包校验失败');
            }
        }

        $decoded = json_decode($plain, true);
        if (!is_array($decoded)) {
            throw new BusinessException(message: '解包载荷无效');
        }

        return $decoded;
    }
}
