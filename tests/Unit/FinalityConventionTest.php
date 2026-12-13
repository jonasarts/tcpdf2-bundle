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

namespace jonasarts\Bundle\TCPDFBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * Class finality convention (CLAUDE.md): every concrete class in src/ is final,
 * or marked @final (it becomes final in the next major), or a documented
 * exception.
 */
final class FinalityConventionTest extends TestCase
{
    /**
     * Concrete classes that stay extensible, with the reason.
     *
     * @var array<class-string, string>
     */
    private const array EXCEPTIONS = [
        'jonasarts\Bundle\TCPDFBundle\TCPDFBundle' => 'bundle class',
        'jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF' => 'documented extension point (docs/02-basic-usage.md, "Extending the service"): it extends the upstream engine, whose whole API is the service\'s API, and applications extend it in turn',
    ];

    public function testEveryConcreteClassIsFinalMarkedFinalOrAnException(): void
    {
        $src = __DIR__.'/../../src';
        $checked = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $relative = substr($file->getPathname(), \strlen($src) + 1, -4);
            $class = 'jonasarts\Bundle\TCPDFBundle\\'.str_replace('/', '\\', $relative);

            if (!class_exists($class)) {
                continue; // interface, trait or enum
            }

            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }

            $checked[] = $class;

            if (\array_key_exists($class, self::EXCEPTIONS)) {
                $this->assertFalse($reflection->isFinal(), $class.' is listed as an exception but is final');
                // an @final annotation would make DebugClassLoader report every subclass
                $this->assertDoesNotMatchRegularExpression('/^\s*\*\s*@final\b/m', (string) $reflection->getDocComment(), $class.' is listed as an exception but marked @final');

                continue;
            }

            $this->assertTrue(
                $reflection->isFinal() || 1 === preg_match('/^\s*\*\s*@final\b/m', (string) $reflection->getDocComment()),
                $class.' must be final or marked @final',
            );
        }

        // The sweep must actually have seen the classes, including every exception.
        $this->assertContains('jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address', $checked);
        foreach (array_keys(self::EXCEPTIONS) as $exception) {
            $this->assertContains($exception, $checked, $exception.' is listed as an exception but no longer exists');
        }
    }
}
