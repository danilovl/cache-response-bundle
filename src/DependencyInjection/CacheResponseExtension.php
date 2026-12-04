<?php declare(strict_types=1);

namespace Danilovl\CacheResponseBundle\DependencyInjection;

use Danilovl\CacheResponseBundle\EventListener\{
    KernelResponseListener,
    KernelControllerListener
};
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

class CacheResponseExtension extends Extension
{
    private const string DIR_CONFIG = '/../Resources/config';

    public function load(array $configs, ContainerBuilder $container): void
    {
        $configDir = __DIR__ . self::DIR_CONFIG;
        $loader = new YamlFileLoader($container, new FileLocator($configDir));
        $loader->load('services.yaml');

        $configuration = new Configuration;
        $config = $this->processConfiguration($configuration, $configs);

        $kernelControllerPriority = $config['kernel_controller_priority'];
        if ($kernelControllerPriority !== null) {
            KernelControllerListener::$priority = $kernelControllerPriority;
        }

        $kernelResponsePriority = $config['kernel_response_priority'];
        if ($kernelResponsePriority !== null) {
            KernelResponseListener::$priority = $kernelResponsePriority;
        }
    }

    public function getAlias(): string
    {
        return Configuration::ALIAS;
    }
}
