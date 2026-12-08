<?php

declare(strict_types=1);

namespace App\Common\Translation;

use Hyperf\Support\Filesystem\Filesystem;
use Hyperf\Translation\FileLoader as HyperfFileLoader;

class FileLoader extends HyperfFileLoader
{
    protected array $paths = [];

    /**
     * @param string[] $paths 插件语言包目录
     */
    public function __construct(Filesystem $files, string $path, array $paths = [])
    {
        parent::__construct($files, $path);

        $this->paths = $paths;
        foreach ($paths as $item) {
            $this->addJsonPath($item);
        }
    }

    public function load(string $locale, string $group, ?string $namespace = null): array
    {
        $lines = parent::load($locale, $group, $namespace);

        if (($group == '*' && $namespace == '*') || (! is_null($namespace) && $namespace != '*')) {
            return $lines;
        }

        foreach ($this->paths as $path) {
            $file = "{$path}/{$locale}/{$group}.php";
            if (! $this->files->exists($file)) {
                continue;
            }

            $pluginLines = $this->files->getRequire($file);
            if (is_array($pluginLines)) {
                $lines = array_replace_recursive($lines, $pluginLines);
            }
        }

        return $lines;
    }
}
