<?php

declare(strict_types=1);

namespace App\Common;

use App\Model\Attachment;
use App\Repository\AttachmentRepository;

/**
 * 附件落库元数据（尺寸 / 大小 / 时长）唯一入口。
 *
 * 边界：
 * - fillMeta：唯一写元数据方法；入参只有基础行与最终文件路径，只认最终文件的真实信息。
 * - fillAttachment：同 hash 命中旧行时按最终文件补齐元数据。
 * - probeImageWh / probeVideoSize：纯探测工具，只返回最终文件真实值，不写库、不做业务兜底。
 *
 * image_wh 只记真实像素；标准化另按 asset_type 宽高比判定，与是否写入元数据无关。
 * 字段口径与调用边界统一见 storyStudio/docs/视频创作/数据库.md §2，新增落库路径不要再散写元数据。
 */
final class AttachmentMediaProbe
{
    /**
     * 填充附件落库元数据：尺寸 / 大小 / 时长。create / update 均走这里。
     *
     * 只从最终文件读取：图片真实像素、ffprobe 时长、filesize；探测不到时留空，不写业务兜底。
     * 标准化另按 asset_type 比例判定，不作为写入门槛。
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function fillMeta(array $row, string $absolutePath): array
    {
        if (!isset($row['size_byte']) || (int) $row['size_byte'] <= 0) {
            $size = is_file($absolutePath) ? (int) filesize($absolutePath) : 0;
            if ($size > 0) {
                $row['size_byte'] = $size;
            }
        }

        $wh = self::probeImageWh($absolutePath);
        if ($wh) {
            $row['image_wh'] = $wh;
        }

        $suffix = strtolower(ltrim((string) ($row['suffix'] ?? ''), '.'));
        $mime = strtolower((string) ($row['mime_type'] ?? ''));
        if (self::hasDuration($suffix, $mime, $absolutePath)) {
            $duration = self::probeDurationMs($absolutePath);
            if ($duration > 0) {
                $row['duration_ms'] = $duration;
            }
        }

        return $row;
    }

    /** 重复哈希命中旧行时按最终文件统一补齐尺寸 / 大小 / 时长落库。 */
    public static function fillAttachment(Attachment $att, AttachmentRepository $repository): Attachment
    {
        $patch = self::fillMeta([], $att->absoluteStoragePath());
        if (!$patch) {
            return $att;
        }
        $repository->updateById($att->id, $patch);

        return $repository->findById($att->id) ?? $att;
    }

    /**
     * 最终文件真实像素探测：静态图读像素，视频走 ffprobe；失败返回 null，无兜底。
     *
     * @return list<int>|null
     */
    public static function probeImageWh(string $path): ?array
    {
        $wh = self::imageSize($path);
        if ($wh) {
            return $wh;
        }
        if (!self::isVideo($path)) {
            return null;
        }
        $size = self::probeVideoSize($path);

        return $size['w'] > 0 && $size['h'] > 0 ? [$size['w'], $size['h']] : null;
    }

    /** @return array{w: int, h: int} */
    public static function probeVideoSize(string $path): array
    {
        $line = self::ffprobeOutput($path, '-select_streams v:0 -show_entries stream=width,height -of csv=p=0:s=x');
        if (!$line || !str_contains($line, 'x')) {
            return ['w' => 0, 'h' => 0];
        }
        [$w, $h] = array_map('intval', explode('x', $line, 2));

        return ['w' => max(0, $w), 'h' => max(0, $h)];
    }

    private static function isVideo(string $path): bool
    {
        return in_array(
            strtolower(pathinfo($path, PATHINFO_EXTENSION)),
            ['mp4', 'm4v', 'mov', 'webm', 'avi', 'mkv', 'flv', 'wmv', 'mpg', 'mpeg', '3gp', 'ogv']
        );
    }

    private static function hasDuration(string $suffix, string $mime, string $path): bool
    {
        if ($suffix == 'gif' || str_starts_with($mime, 'image/gif')) {
            return true;
        }
        if (self::isVideo($path) || str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/')) {
            return true;
        }

        return in_array(
            $suffix ?: strtolower(pathinfo($path, PATHINFO_EXTENSION)),
            ['mp3', 'wav', 'm4a', 'aac', 'flac', 'ogg', 'wma']
        );
    }

    /** @return list{int, int}|null */
    private static function imageSize(string $path): ?array
    {
        if (!$path || !is_file($path)) {
            return null;
        }
        $info = @getimagesize($path);
        if (!$info) {
            return null;
        }
        $w = (int) ($info[0] ?? 0);
        $h = (int) ($info[1] ?? 0);
        if ($w <= 0 || $h <= 0) {
            return null;
        }

        return [$w, $h];
    }

    private static function probeDurationMs(string $path): int
    {
        $sec = (float) self::ffprobeOutput($path, '-show_entries format=duration -of default=noprint_wrappers=1:nokey=1');

        return $sec > 0 ? (int) round($sec * 1000) : 0;
    }

    /** ffprobe 原始输出；文件缺失或未配置 ffprobe 时返回空串。 */
    private static function ffprobeOutput(string $path, string $args): string
    {
        if (!$path || !is_file($path)) {
            return '';
        }
        $ffprobe = self::ffprobeBin();
        if (!$ffprobe) {
            return '';
        }
        $cmd = sprintf('%s -v error %s %s 2>&1', escapeshellarg($ffprobe), $args, escapeshellarg($path));

        return trim((string) shell_exec($cmd));
    }

    private static function ffprobeBin(): ?string
    {
        $file = 'ffprobe' . (PHP_OS_FAMILY == 'Windows' ? '.exe' : '');
        try {
            if (Tools::is_desktop_runtime()) {
                $path = Tools::disk_path('cmd/' . $file);
            } else {
                $path = dirname(Tools::app_root()) . env('ffmpeg') . '/' . $file;
            }
        } catch (\Throwable) {
            return null;
        }
        if (!is_file($path)) {
            return null;
        }

        return $path;
    }
}
