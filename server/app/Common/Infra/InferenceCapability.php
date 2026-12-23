<?php

declare(strict_types=1);

namespace App\Common\Infra;

/** Story Studio 推理 capability，与 tools 服务名对齐。 */
enum InferenceCapability: string
{
    case Llm = 'llm';
    case QwenImageFlash = 'qwen_image_flash';
    case QwenImageEdit = 'qwen_image_edit';
    case Birefnet = 'birefnet';
    case VoiceCustom = 'voice_custom';
    case VoiceDesign = 'voice_design';
    case VoiceBase = 'voice_base';
    case MossSoundEffect = 'moss_soundeffect';
    case MusicgenMedium = 'musicgen_medium';
    case AceStep = 'ace_step';
    case Rife = 'rife';
    case ForcedAlign = 'forced_align';

    /** @param 'txt2img'|'outfit'|'pose'|'style'|'view'|'outpaint'|'content'|'generate'|'synthesize'|'matting'|'layout'|'cut'|'mask_erase'|'flip'|'extract'|'interpolate'|'align' $mode */
    public function inferPath(string $mode = ''): string
    {
        return match ($this) {
            self::Llm => 'chat/completions',
            self::Birefnet => $mode != '' ? $mode : throw new \InvalidArgumentException(trans('support.error.birefnet_infer_path_required')),
            self::QwenImageFlash => 'txt2img',
            self::QwenImageEdit => $mode ?: 'outfit',
            self::VoiceCustom, self::VoiceDesign, self::VoiceBase => 'synthesize',
            self::MossSoundEffect, self::MusicgenMedium, self::AceStep => 'generate',
            self::Rife => 'interpolate',
            self::ForcedAlign => 'align',
        };
    }

    /** 逻辑 model，对齐 tools/inferkit/config/kinds/*.json services default_model。 */
    public function defaultModel(): string
    {
        return match ($this) {
            self::Llm => 'qwen2.5-14b-instruct',
            self::VoiceCustom => 'qwen3-tts-1.7b-custom-voice',
            self::VoiceDesign => 'qwen3-tts-1.7b-voice-design',
            self::VoiceBase => 'qwen3-tts-1.7b-base',
            self::MossSoundEffect => 'moss-soundeffect-v2.0',
            self::MusicgenMedium => 'musicgen-medium',
            self::AceStep => 'ace-step',
            self::QwenImageFlash => 'qwen-image-flash',
            self::QwenImageEdit => 'qwen-image-edit',
            self::Birefnet => 'matting-hr',
            self::Rife => 'rife-4.25',
            self::ForcedAlign => 'qwen3-forced-aligner-0.6b-hf',
        };
    }
}
