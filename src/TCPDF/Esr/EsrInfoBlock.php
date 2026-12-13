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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Esr;

/**
 * One labelled group in the information section of a QR-bill: a bold heading and the
 * lines belonging to it.
 *
 * Plain text, not markup - the renderer places each line itself, which is what allows the
 * millimetre spacing the Style Guide prescribes and lets headings be set in bold.
 */
final readonly class EsrInfoBlock
{
    /**
     * @param list<string> $lines    may be empty: "Zahlbar durch" keeps its heading on a bill
     *                               without a payer, and the area below it is filled in by hand
     * @param int|null     $nameLine index of the party's name among $lines - the one line
     *                               allowed two printed lines when the blocks must be shortened
     * @param bool         $message  the "Zusätzliche Informationen" block, which gives up its
     *                               lines first and is then marked with "..."
     */
    public function __construct(
        public string $heading,
        public array $lines = [],
        public ?int $nameLine = null,
        public bool $message = false,
    ) {
    }
}
