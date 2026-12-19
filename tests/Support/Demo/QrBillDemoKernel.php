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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Support\Demo;

use jonasarts\Bundle\TCPDFBundle\Tests\Support\TestKernel;
use Override;
use Symfony\Bundle\FrameworkBundle\Controller\RedirectController;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The test kernel plus the route GET /qr-bill-demo ({@see QrBillDemoController}), to which
 * GET / redirects.
 *
 * Served locally by `tools/qr-bill-demo.php` and called by the functional test; it lives
 * under tests/, so it never reaches the dist.
 */
final class QrBillDemoKernel extends TestKernel
{
    public const string PATH = '/qr-bill-demo';

    #[Override]
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        parent::registerContainerConfiguration($loader);

        $loader->load(static function (ContainerBuilder $container): void {
            $container->register(QrBillDemoController::class, QrBillDemoController::class)
                ->setPublic(true)
                ->addTag('controller.service_arguments');
        });
    }

    #[Override]
    public function loadRoutes(LoaderInterface $loader): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add('qr_bill_demo', new Route(self::PATH, ['_controller' => QrBillDemoController::class], methods: ['GET']));
        // the server's root shows the demo instead of Symfony's welcome page
        $routes->add('qr_bill_demo_root', new Route('/', [
            '_controller' => RedirectController::class.'::urlRedirectAction',
            'path' => self::PATH,
        ], methods: ['GET']));

        return $routes;
    }

    /**
     * A cache dir of its own: the router caches its routes there, and the plain test
     * kernel has none.
     */
    #[Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir().'-qr-bill-demo';
    }
}
