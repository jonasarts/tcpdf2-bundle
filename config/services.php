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

use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    // Keep the TCPDF service public so it stays fetchable by id / injectable,
    // exactly as before the SF8 migration (BC for existing products).
    $container->services()
        ->set(TCPDF::class)
            ->public();
};
