<?php

declare(strict_types=1);

namespace App\Command;

use App\Common\PackageSignKeys;
use Hyperf\Command\Annotation\AsCommand;
use Hyperf\Command\Command;

/**
 * 按 major 生成 Ed25519 公私钥，写入 .env PACKAGE_SIGN_KEYS。
 */
#[AsCommand(
    signature: 'ed25519:key {--major=1 : 版本键} {--force : 覆盖已有} {--print : 仅打印}',
    description: '生成 Ed25519 公私钥 → PACKAGE_SIGN_KEYS',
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

        if ($this->option('print')) {
            $this->info('已生成（未写入）');
            $this->show($major, PackageSignKeys::generate());

            return self::SUCCESS;
        }

        $envPath = BASE_PATH . '/.env';
        if (! file_exists($envPath)) {
            $this->error('.env 不存在');

            return self::FAILURE;
        }
        $envContent = file_get_contents($envPath);
        if (! is_string($envContent)) {
            $this->error('无法读取 .env');

            return self::FAILURE;
        }

        $envKey = PackageSignKeys::ENV_KEY;
        $map = $this->readMap($envContent, $envKey);
        $existing = $map[(string) $major] ?? null;
        if ($existing && ! $this->option('force')) {
            $this->warn($envKey . ' major=' . $major . ' 已有；轮换请加 --force');
            $this->show($major, $existing);

            return self::SUCCESS;
        }

        $pair = PackageSignKeys::generate();
        $map[(string) $major] = $pair;
        ksort($map, SORT_STRING);
        $json = json_encode($map, JSON_UNESCAPED_SLASHES);
        if (! $json) {
            $this->error('无法编码 ' . $envKey);

            return self::FAILURE;
        }

        $line = $envKey . '=' . $json;
        $pattern = '/^' . preg_quote($envKey, '/') . '=.*$/m';
        $envContent = preg_match($pattern, $envContent)
            ? (string) preg_replace($pattern, $line, $envContent)
            : rtrim($envContent) . "\n" . $line . "\n";

        if (! is_int(file_put_contents($envPath, $envContent))) {
            $this->error('无法写入 .env');

            return self::FAILURE;
        }

        $this->info('已写入 ' . $envKey . ' major=' . $major);
        $this->show($major, $pair);

        return self::SUCCESS;
    }

    /**
     * @return array<string, array{private: string, public: string}>
     */
    private function readMap(string $envContent, string $envKey): array
    {
        if (! preg_match('/^' . preg_quote($envKey, '/') . '=(.*)$/m', $envContent, $m)) {
            return [];
        }

        return PackageSignKeys::decode($m[1]);
    }

    /** @param array{private: string, public: string} $pair */
    private function show(int $major, array $pair): void
    {
        $this->newLine();
        $this->line('major=' . $major);
        $this->line('private=' . $pair['private']);
        $this->line('public=' . $pair['public']);
    }
}
