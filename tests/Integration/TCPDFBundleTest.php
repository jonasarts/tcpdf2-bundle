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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Integration;

use Com\Tecnick\Pdf\Tcpdf as BaseTcpdf;
use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;
use jonasarts\Bundle\TCPDFBundle\Tests\Support\TestKernel;
use Override;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration test: boots the TestKernel to prove the SF8 AbstractBundle wiring
 * registers the TCPDF service and keeps it publicly fetchable from the container.
 */
class TCPDFBundleTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * Instantiating the TCPDF service runs the \TCPDF constructor, which
     * registers a global exception handler it never restores. Drop it here so
     * PHPUnit doesn't flag the test as risky for leaking a handler.
     */
    #[Override]
    protected function tearDown(): void
    {
        restore_exception_handler();

        parent::tearDown();
    }

    public function testBundleBoots(): void
    {
        self::bootKernel();

        $this->assertTrue(self::getContainer()->has(TCPDF::class));
    }

    public function testServiceIsInjectable(): void
    {
        self::bootKernel();

        $pdf = self::getContainer()->get(TCPDF::class);

        $this->assertInstanceOf(TCPDF::class, $pdf);
        $this->assertInstanceOf(BaseTcpdf::class, $pdf);
    }

    /**
     * The service is promised public (fetchable by id), so check the real container:
     * self::getContainer() is the test container, which also exposes private services.
     */
    public function testServiceIsPublic(): void
    {
        self::bootKernel();

        $container = self::$kernel?->getContainer();

        $this->assertNotNull($container);
        $this->assertTrue($container->has(TCPDF::class));
        $this->assertInstanceOf(TCPDF::class, $container->get(TCPDF::class));
    }

    /**
     * The kernel keeps its files in a temp dir of its own per checkout, PHP version and
     * installed dependency set: the compiled container is not invalidated when vendor/
     * changes, so a shared dir lets one checkout load a container compiled by another and
     * fail with missing classes.
     */
    public function testKernelFilesLiveInATempDirPerCheckoutPhpAndDependencies(): void
    {
        $root = \dirname(__DIR__, 2);
        $installed = $root.'/vendor/composer/installed.json';
        $this->assertFileExists($installed);

        $dir = sys_get_temp_dir().'/tcpdf2-bundle/'.hash('xxh128', $root.'|'.\PHP_VERSION.'|'.filemtime($installed));
        $kernel = new TestKernel('test', true);

        $this->assertSame($dir, $kernel->getProjectDir());
        $this->assertSame($dir.'/cache/test', $kernel->getCacheDir());
        $this->assertSame($dir.'/logs', $kernel->getLogDir());
    }
}
