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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Support;

use Override;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The test kernel with `tcpdf.qr_bill.mode` set to the environment's name: "strict", or
 * anything else ("lenient", the 8.x default, included) to see it rejected. The environment
 * "test" leaves the option out.
 *
 * Using the environment keeps each configuration's container in a cache dir of its own
 * ({@see TestKernel::getCacheDir()}).
 */
final class QrBillModeTestKernel extends TestKernel
{
    #[Override]
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        parent::registerContainerConfiguration($loader);

        $loader->load(function (ContainerBuilder $container): void {
            if ('test' !== $this->environment) {
                $container->loadFromExtension('tcpdf', ['qr_bill' => ['mode' => $this->environment]]);
            }
        });
    }
}
