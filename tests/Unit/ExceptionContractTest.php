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

use jonasarts\Bundle\TCPDFBundle\Exception\TCPDFException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Throwable;

/**
 * Exception convention (CLAUDE.md): the bundle throws only its own exceptions,
 * all under one base interface, each extending the SPL exception it replaces.
 *
 * Exceptions of jonasarts/swiss-qr-bill pass through unchanged; they are thrown
 * there, not by a `throw new` in src/, so this sweep does not see them.
 */
final class ExceptionContractTest extends TestCase
{
    private const string SRC = __DIR__.'/../../src';

    /**
     * Swept over every class in src/: each exception is final, implements the base
     * interface and extends the SPL exception of the same short name, so a `catch`
     * for the SPL exception the bundle threw before keeps working.
     */
    public function testEveryOwnExceptionIsFinalAndExtendsItsSplException(): void
    {
        $classes = 0;

        foreach ($this->sourceFiles() as $file) {
            // PSR-4: jonasarts\Bundle\TCPDFBundle\ => src/
            $class = 'jonasarts\Bundle\TCPDFBundle\\'.str_replace('/', '\\', substr($file->getPathname(), \strlen(self::SRC) + 1, -4));
            if (!class_exists($class) || !is_subclass_of($class, Throwable::class)) {
                continue; // not a class, or not an exception
            }

            $reflection = new ReflectionClass($class);
            $this->assertTrue($reflection->isFinal(), $class.' is not final');
            $this->assertTrue($reflection->implementsInterface(TCPDFException::class), $class.' does not implement '.TCPDFException::class);
            $this->assertSame($reflection->getShortName(), get_parent_class($class), $class.' does not extend the SPL exception of the same name');
            ++$classes;
        }

        // the sweep has to see the exceptions, or it proves nothing
        $this->assertGreaterThanOrEqual(1, $classes);
    }

    /**
     * Swept over every PHP file in src/: each `throw` creates its exception in place
     * (`throw new`), and the class it creates resolves, through the file's imports, to
     * a class that implements the base interface. A thrown SPL exception, or
     * \Exception itself, fails here.
     *
     * In place, because the class of a thrown variable or of a factory's result cannot
     * be read from the code; so that case is ruled out rather than left unchecked.
     */
    public function testEveryThrownExceptionImplementsTheBaseInterface(): void
    {
        $throws = 0;

        foreach ($this->sourceFiles() as $file) {
            $code = (string) file_get_contents($file->getPathname());
            $this->assertEveryThrowCreatesItsException($code, $file->getFilename());

            preg_match('/^namespace\s+([^;]+);/m', $code, $namespace);
            preg_match_all('/^use\s+([^;\s]+)(?:\s+as\s+(\w+))?;/m', $code, $uses, \PREG_SET_ORDER);
            preg_match_all('/\bthrow\s+new\s+(\\\\?[\w\\\\]+)/', $code, $thrown);

            $imports = [];
            foreach ($uses as $use) {
                $imports[$use[2] ?? substr(strrchr('\\'.$use[1], '\\') ?: '', 1)] = $use[1];
            }

            foreach ($thrown[1] as $class) {
                $resolved = match (true) {
                    str_starts_with($class, '\\') => substr($class, 1),
                    isset($imports[$class]) => $imports[$class],
                    default => ($namespace[1] ?? '').'\\'.$class,
                };

                $this->assertTrue(
                    is_subclass_of($resolved, TCPDFException::class),
                    sprintf('%s throws %s, which does not implement %s', $file->getFilename(), $resolved, TCPDFException::class),
                );
                ++$throws;
            }
        }

        // the sweep has to see the throw sites, or it proves nothing
        $this->assertGreaterThanOrEqual(12, $throws);
    }

    private function assertEveryThrowCreatesItsException(string $code, string $filename): void
    {
        $tokens = array_values(array_filter(
            token_get_all($code),
            static fn (array|string $token): bool => !\is_array($token) || !\in_array($token[0], [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT], true),
        ));

        foreach ($tokens as $i => $token) {
            if (\is_array($token) && \T_THROW === $token[0]) {
                $next = $tokens[$i + 1] ?? null;
                $this->assertTrue(\is_array($next) && \T_NEW === $next[0], sprintf('%s:%d throws an exception it does not create in place', $filename, $token[2]));
            }
        }
    }

    /**
     * @return list<SplFileInfo>
     */
    private function sourceFiles(): array
    {
        $files = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::SRC, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ('php' === $file->getExtension()) {
                $files[] = $file;
            }
        }

        return $files;
    }
}
