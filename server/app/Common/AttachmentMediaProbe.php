<?php

declare(strict_types=1);

namespace App\Common;

/**
 * 上传 / 落库前探测 gif·mp4 真实宽高与时长。
 * image_wh 只写真实像素；png/jpg 不写（仍靠 normalize 画布预设）。
 */
final class AttachmentMediaProbe
{
    /**
     * @return array{image_wh: list{int, int}|null, duration_ms: int|null}
     */
    public static function forUpload(string $absolutePath, string $suffix, string $mime = ''): array
    {
        $suffix = strtolower(ltrim($suffix, '.'));
        $mime = strtolower($mime);
        $imageWh = null;
        $durationMs = null;

        if ($suffix == 'gif' || str_starts_with($mime, 'image/gif')) {
            $imageWh = self::imageSize($absolutePath);
            $dur = self::probeDurationMs($absolutePath);
            if ($dur > 0) {
                $durationMs = $dur;
            }
        } elseif ($suffix == 'mp4' || str_starts_with($mime, 'video/')) {
            $size = self::probeVideoSize($absolutePath);
            if ($size['w'] > 0 && $size['h'] > 0) {
                $imageWh = [$size['w'], $size['h']];
            }
            $dur = self::probeDurationMs($absolutePath);
            if ($dur > 0) {
                $durationMs = $dur;
            }
        }

        return [
            'image_wh' => $imageWh,
            'duration_ms' => $durationMs,
        ];
    }

    /**
     * 二次加工出料：gif / mp4 写真实宽高；音频不写。
     *
     * @return list{int, int}|null
     */
    public static function imageWhForProcessed(string $absolutePath, string $ext): ?array
    {
        $ext = strtolower(ltrim($ext, '.'));
        if ($ext == 'gif') {
            return self::imageSize($absolutePath);
        }
        if ($ext == 'mp4') {
            $size = self::probeVideoSize($absolutePath);
            if ($size['w'] > 0 && $size['h'] > 0) {
                return [$size['w'], $size['h']];
            }
        }

        return null;
    }

    /** @return list{int, int}|null */
    public static function imageSize(string $path): ?array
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

    /**
     * @return array{w: int, h: int}
     */
    public static function probeVideoSize(string $path): array
    {
        if (!$path || !is_file($path)) {
            return ['w' => 0, 'h' => 0];
        }
        $ffprobe = self::ffprobeBin();
        if (!$ffprobe) {
            return ['w' => 0, 'h' => 0];
        }
        $cmd = sprintf(
            '%s -v error -select_streams v:0 -show_entries stream=width,height -of csv=p=0:s=x %s 2>&1',
            escapeshellarg($ffprobe),
            escapeshellarg($path),
        );
        $line = trim((string) shell_exec($cmd));
        if (!$line || !str_contains($line, 'x')) {
            return ['w' => 0, 'h' => 0];
        }
        [$w, $h] = array_map('intval', explode('x', $line, 2));

        return ['w' => max(0, $w), 'h' => max(0, $h)];
    }

    public static function probeDurationMs(string $path): int
    {
        if (!$path || !is_file($path)) {
            return 0;
        }
        $ffprobe = self::ffprobeBin();
        if (!$ffprobe) {
            return 0;
        }
        $cmd = sprintf(
            '%s -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 %s 2>&1',
            escapeshellarg($ffprobe),
            escapeshellarg($path),
        );
        $sec = (float) trim((string) shell_exec($cmd));
        if ($sec <= 0) {
            return 0;
        }

        return (int) round($sec * 1000);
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
