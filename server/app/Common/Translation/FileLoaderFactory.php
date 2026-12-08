<?php

declare(strict_types=1);

namespace App\Common\Translation;

use Hyperf\Contract\ConfigInterface;
use Hyperf\Support\Filesystem\Filesystem;
use Psr\Container\ContainerInterface;

use function Hyperf\Support\make;

class FileLoaderFactory
{
    public function __invoke(ContainerInterface $container)
    {
        $config = $container->get(ConfigInterface::class);
        $files = $container->get(Filesystem::class);
        $path = $config->get('translation.path', BASE_PATH . '/storage/languages');
        $paths = $config->get('translation.paths', []);

        if (! is_array($paths)) {
            $paths = [];
        }

        $paths = array_values(array_unique(array_filter($paths, static function ($item) {
            return is_string($item) && is_dir($item);
        })));

        return make(FileLoader::class, compact('files', 'path', 'paths'));
    }
}
