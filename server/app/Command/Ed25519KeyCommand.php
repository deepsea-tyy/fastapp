<?php

declare(strict_types=1);

namespace App\Command;

use Hyperf\Command\Annotation\AsCommand;
use Hyperf\Command\Command;

/**
 * 通用 Ed25519 密钥：生成 seed + 公钥；可选按 major 写入 .env 的 JSON map。
 */
#[AsCommand(
    signature: 'ed25519:key {--major=1 : 版本键（JSON map）} {--env= : 写入 .env 的变量名；省略则仅打印} {--force : 强制覆盖该 major 已有 seed}',
    description: '生成 Ed25519 seed / 公钥（可选写入 .env）',
)]
class Ed25519KeyCommand extends Command
{
    public function handle(): int
    {
        $major = (int) $this->option('major');
        if ($major <= 0) {
            $this->error('--major 须为正整数');

            return self::FAILURE;
        }
        $envKey = trim((string) $this->option('env'));
        $force = (bool) $this->option('force');

        if (! $envKey) {
            $seed = random_bytes(SODIUM_CRYPTO_SIGN_SEEDBYTES);
            $seedB64 = base64_encode($seed);
            $this->info('已生成 Ed25519 密钥（未写入文件）');
            $this->displayKeypair($major, $seedB64);

            return self::SUCCESS;
        }

        $envPath = BASE_PATH . '/.env';
        if (! file_exists($envPath)) {
            $this->error('.env 文件不存在，请先创建 .env 文件');

            return self::FAILURE;
        }

        $envContent = file_get_contents($envPath);
        if ($envContent === false) {
            $this->error('无法读取 .env 文件');

            return self::FAILURE;
        }

        $map = $this->parseExistingMap($envContent, $envKey);
        $existing = trim((string) ($map[(string) $major] ?? ''));
        if ($existing && ! $force) {
            $this->warn($envKey . ' major=' . $major . ' 已有 seed；如需轮换请加 --force');
            $this->displayKeypair($major, $existing);

            return self::SUCCESS;
        }

        $seed = random_bytes(SODIUM_CRYPTO_SIGN_SEEDBYTES);
        $seedB64 = base64_encode($seed);
        $map[(string) $major] = $seedB64;
        ksort($map, SORT_STRING);

        $json = json_encode($map, JSON_UNESCAPED_SLASHES);
        if (! $json) {
            $this->error('无法编码 ' . $envKey);

            return self::FAILURE;
        }

        $envContent = $this->updateEnvKey($envContent, $envKey, $json);
        if (file_put_contents($envPath, $envContent) === false) {
            $this->error('无法写入 .env 文件');

            return self::FAILURE;
        }

        $this->info('已写入 ' . $envKey . ' major=' . $major);
        $this->displayKeypair($major, $seedB64);

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function parseExistingMap(string $envContent, string $envKey): array
    {
        if (! preg_match('/^' . preg_quote($envKey, '/') . '=(.*)$/m', $envContent, $m)) {
            return [];
        }
        $raw = trim($m[1]);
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
        foreach ($decoded as $k => $v) {
            $v = trim((string) $v);
            if ($v) {
                $out[(string) $k] = $v;
            }
        }

        return $out;
    }

    private function updateEnvKey(string $envContent, string $key, string $value): string
    {
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';
        $line = $key . '=' . $value;
        if (preg_match($pattern, $envContent)) {
            return (string) preg_replace($pattern, $line, $envContent);
        }

        return rtrim($envContent) . "\n" . $line . "\n";
    }

    private function displayKeypair(int $major, string $seedB64): void
    {
        $seed = base64_decode($seedB64, true);
        if (! $seed || strlen($seed) != SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            $this->error('seed 无效（须为 32 字节 base64）');

            return;
        }
        $keypair = sodium_crypto_sign_seed_keypair($seed);
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keypair));

        $this->newLine();
        $this->line('major=' . $major);
        $this->line('seed(base64)=' . $seedB64);
        $this->line('public_key(base64)=' . $publicKey);
        $this->newLine();
        $this->comment('seed 仅作平台私钥材料；public_key 可分发验签。');
    }
}
