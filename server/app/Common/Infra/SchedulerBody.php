<?php

declare(strict_types=1);

namespace App\Common\Infra;

/** scheduler 信封：推理 infer / 拓展 extension。空数组 json 成 object。 */
final class SchedulerBody
{
    /**
     * 图像类 model_params 白名单（对齐 能力表.md img_edit / matting + kinds/*.json）。
     * 其余扁平键一律进 user_params（prompt、路径、outpaint 几何等）。
     */
    public const IMAGE_MODEL_KEYS = [
        'steps', 'cfg', 'guidance_scale', 'seed', 'width', 'height',
        'garment_width', 'garment_height',
        'release_cache_before_denoise',
        'fit_fill', 'fit_bg_r', 'fit_bg_g', 'fit_bg_b', 'fit_resample',
        'outpaint_resample', 'outpaint_pad_blur_sigma',
        'birefnet_size', 'fg_thresh', 'min_area_ratio',
        'loras',
    ];

    /**
     * 推理信封：job_id + model + model_params + user_params。
     *
     * @param  array<string, mixed>  $modelParams
     * @param  array<string, mixed>  $userParams
     * @return array{job_id: string, model: string, model_params: array<string, mixed>|object, user_params: array<string, mixed>|object}
     */
    public static function infer(
        string $jobId,
        array $modelParams,
        array $userParams,
        string $model,
    ): array {
        return [
            'job_id' => $jobId,
            'model' => $model,
            'model_params' => self::object($modelParams),
            'user_params' => self::object($userParams),
        ];
    }

    /**
     * 拓展信封：job_id + command_params + user_params（无 model）。
     *
     * @param  array<string, mixed>  $commandParams
     * @param  array<string, mixed>  $userParams
     * @return array{job_id: string, command_params: array<string, mixed>|object, user_params: array<string, mixed>|object}
     */
    public static function extension(string $jobId, array $commandParams, array $userParams): array
    {
        return [
            'job_id' => $jobId,
            'command_params' => self::object($commandParams),
            'user_params' => self::object($userParams),
        ];
    }

    /**
     * 扁平字段按键列表拆成 model_params / user_params。
     *
     * @param  array<string, mixed>  $flat
     * @param  list<string>  $modelKeys
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function partition(array $flat, array $modelKeys = self::IMAGE_MODEL_KEYS): array
    {
        $mp = [];
        $up = [];
        foreach ($flat as $k => $v) {
            if (in_array($k, $modelKeys)) {
                $mp[$k] = $v;
            } else {
                $up[$k] = $v;
            }
        }

        return [$mp, $up];
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>|object
     */
    private static function object(array $value): array|object
    {
        return $value ?: new \stdClass();
    }
}
