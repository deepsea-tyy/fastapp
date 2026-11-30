<?php

/**
 * Initialize a dependency injection container that implemented PSR-11 and return the container.
 */

declare(strict_types=1);

use App\Command\Plugin\Plugin;
use App\Common\Tools;
use Hyperf\Context\ApplicationContext;
use Hyperf\Di\Container;
use Hyperf\Di\Definition\DefinitionSource;

$configFromProviders = Plugin::loadProviderConfig();
$serverDependencies = $configFromProviders['dependencies'] ?? [];
$dependenciesPath = Tools::app_root() . '/config/autoload/dependencies.php';
if (file_exists($dependenciesPath)) {
    $definitions = include $dependenciesPath;
    $serverDependencies = array_replace($serverDependencies, $definitions ?? []);
}

return ApplicationContext::setContainer(new Container(new DefinitionSource($serverDependencies)));
