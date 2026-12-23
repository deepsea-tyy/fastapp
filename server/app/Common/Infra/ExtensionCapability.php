<?php

declare(strict_types=1);

namespace App\Common\Infra;

/** Story Studio 拓展 capability，与 tools/inferkit/config/extensions.json 对齐。 */
enum ExtensionCapability: string
{
    case Blender = 'blender';
    case ImagePost = 'image_post';
}
