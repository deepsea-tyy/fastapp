<?php

declare(strict_types=1);

namespace App\Common\Service;

/**
 * 中国 IP 查询：只读离线 server/qqwry.ipdb，不依赖外部接口或额外配置。
 */
final class ChinaIpService
{
    private const DB_FILE = 'qqwry.ipdb';
    private const LANGUAGE = 'CN';

    /** 机房 / 云主机 / 代理标签，挂 VPN 时命中，按境外处理防薅差价。 */
    private const HOSTING_TAGS = [
        '阿里云', '腾讯云', '华为云', '百度云', '京东云', '天翼云', 'UCloud', '七牛',
        'AWS', 'Amazon', 'Google', 'Microsoft', 'Azure', 'Oracle', 'OVH', 'Hetzner',
        'DigitalOcean', 'Linode', 'Vultr', 'Cloudflare', '机架', '数据中心', 'IDC',
    ];

    /** 国内判定：库缺失/IP 非法/查询失败按国内，机房标签按境外。 */
    public static function isDomestic(string $ip): bool
    {
//        if ($ip == '127.0.0.1') return true;
        $region = self::region($ip);
        if (!$region) {
            return true;
        }

        foreach (self::HOSTING_TAGS as $tag) {
            if (str_contains($region, $tag)) {
                return false;
            }
        }

        return str_contains($region, '中国');
    }

    /** CN 字段拼接的归属地；查询失败返回 null。 */
    public static function region(string $ip): ?string
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        try {
            $fields = self::findFields($ip);
            if (!$fields) {
                return null;
            }

            return implode(' ', array_filter($fields, 'strlen'));
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return array<int, string>|null */
    private static function findFields(string $ip): ?array
    {
        $path = BASE_PATH . '/' . self::DB_FILE;
        if (!is_file($path)) {
            return null;
        }

        $handle = fopen($path, 'rb');
        if (!is_resource($handle)) {
            return null;
        }

        try {
            $header = fread($handle, 4);
            if (strlen($header) != 4) {
                return null;
            }
            $metaLength = unpack('N', $header)[1];
            $meta = json_decode((string) fread($handle, $metaLength), true);
            if (!is_array($meta) || !isset($meta['node_count'], $meta['languages'][self::LANGUAGE], $meta['fields'])) {
                return null;
            }

            $nodeCount = (int) $meta['node_count'];
            $fieldCount = count($meta['fields']);
            if ($nodeCount <= 0 || $fieldCount <= 0) {
                return null;
            }

            $nodeOffset = 4 + $metaLength;
            if (filesize($path) != $nodeOffset + (int) ($meta['total_size'] ?? 0)) {
                return null;
            }

            $node = self::findNode($handle, $nodeOffset, $nodeCount, $meta, $ip);
            if ($node <= $nodeCount) {
                return null;
            }

            $dataOffset = $node - $nodeCount + $nodeCount * 8;
            $size = unpack('n', self::read($handle, $nodeOffset + $dataOffset, 2))[1];
            $values = explode("\t", self::read($handle, $nodeOffset + $dataOffset + 2, $size));
            $fields = array_slice($values, (int) $meta['languages'][self::LANGUAGE], $fieldCount);

            return count($fields) == $fieldCount ? $fields : null;
        } finally {
            fclose($handle);
        }
    }

    /** @param resource $handle */
    private static function findNode($handle, int $nodeOffset, int $nodeCount, array $meta, string $ip): int
    {
        $binary = inet_pton($ip);
        if (!$binary) {
            return 0;
        }

        $bitCount = strlen($binary) * 8;
        $version = (int) ($meta['ip_version'] ?? 0);
        if ($bitCount == 32 && ($version & 1) == 0) {
            return 0;
        }
        if ($bitCount == 128 && ($version & 2) == 0) {
            return 0;
        }

        $node = 0;
        if ($bitCount == 32) {
            $v4Node = (int) ($meta['v4node'] ?? 0);
            if ($v4Node > 0 && $v4Node < $nodeCount) {
                $node = $v4Node;
            } else {
                for ($i = 0; $i < 96 && $node < $nodeCount; $i++) {
                    $node = self::readNode($handle, $nodeOffset, $node, $i >= 80 ? 1 : 0);
                    if ($node > $nodeCount) {
                        return 0;
                    }
                }
            }
        }

        for ($i = 0; $i < $bitCount && $node < $nodeCount; $i++) {
            $bit = (ord($binary[$i >> 3]) >> (7 - ($i % 8))) & 1;
            $node = self::readNode($handle, $nodeOffset, $node, $bit);
        }

        return $node;
    }

    /** @param resource $handle */
    private static function readNode($handle, int $nodeOffset, int $node, int $branch): int
    {
        return unpack('N', self::read($handle, $nodeOffset + $node * 8 + $branch * 4, 4))[1];
    }

    /** @param resource $handle */
    private static function read($handle, int $offset, int $length): string
    {
        if (fseek($handle, $offset) != 0) {
            throw new \RuntimeException('ipdb seek failed');
        }
        $data = fread($handle, $length);
        if (strlen($data) != $length) {
            throw new \RuntimeException('ipdb read failed');
        }

        return $data;
    }
}
