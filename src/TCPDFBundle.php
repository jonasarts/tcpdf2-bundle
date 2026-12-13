<?php

declare(strict_types=1);

/*
 * This file is part of the jonasarts/tcpdf2-bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\TCPDFBundle;

use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\SwissQrBill\Mode;
use Override;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * TCPDF Bundle.
 *
 * Single-class bundle (AbstractBundle): there is no separate Extension /
 * Configuration class. The configuration tree and container wiring live here.
 */
class TCPDFBundle extends AbstractBundle
{
    /**
     * Pin the config/extension alias to "tcpdf".
     *
     * Keeps the historical `tcpdf:` configuration key stable regardless of how
     * AbstractBundle would otherwise derive it from the class name.
     */
    protected string $extensionAlias = 'tcpdf';

    /**
     * Keep the package root (next to config/, src/ and tests/) as the bundle path.
     */
    #[Override]
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    /**
     * Configuration tree.
     *
     * ```yaml
     * tcpdf:
     *     qr_bill:
     *         mode: strict   # or lenient (the default, deprecated)
     * ```
     */
    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('qr_bill')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('mode')
                            ->info('How strictly the QR-bill entry points check a bill. "lenient" (the behaviour up to 8.5) is deprecated and removed in 9.0; switch to "strict".')
                            ->values(['lenient', 'strict'])
                            ->defaultValue('lenient')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array{qr_bill: array{mode: 'lenient'|'strict'}} $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import($this->getPath().'/config/services.php');

        $container->services()
            ->get(TCPDF::class)
            ->call('setQrBillMode', ['strict' === $config['qr_bill']['mode'] ? Mode::STRICT : Mode::LENIENT]);
    }
}
