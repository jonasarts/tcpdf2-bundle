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

use Closure;

/**
 * Collects the deprecations the bundle raises, and checks how it raises them: each one an
 * E_USER_DEPRECATED, silenced with `@` as Symfony does, so it reaches the deprecation log
 * and not the output.
 *
 * For test cases only: it asserts through the test case it is used in.
 */
trait CollectsDeprecations
{
    /**
     * @return list<string> the bundle's deprecation messages raised while $call ran; those of
     *                      its dependencies (e.g. the lenient mode of jonasarts/swiss-qr-bill)
     *                      are checked the same way, but left out
     */
    private function deprecations(Closure $call): array
    {
        // `@` leaves only the levels it cannot suppress; not error_reporting() &
        // E_USER_DEPRECATED, because PHPUnit lowers the level while a test runs
        $insuppressible = \E_ERROR | \E_PARSE | \E_CORE_ERROR | \E_COMPILE_ERROR | \E_USER_ERROR | \E_RECOVERABLE_ERROR;

        $raised = [];
        set_error_handler(static function (int $level, string $message) use (&$raised, $insuppressible): bool {
            $raised[] = [$level, 0 === (error_reporting() & ~$insuppressible), $message];

            return true;
        });

        try {
            $call();
        } finally {
            restore_error_handler();
        }

        $messages = [];
        foreach ($raised as [$level, $silenced, $message]) {
            $this->assertSame(\E_USER_DEPRECATED, $level, $message);
            $this->assertTrue($silenced, 'not silenced: '.$message);
            if (str_starts_with($message, 'Since jonasarts/tcpdf2-bundle ')) {
                $messages[] = $message;
            }
        }

        return $messages;
    }
}
