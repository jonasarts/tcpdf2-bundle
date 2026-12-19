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

/*
 * Front controller for the QR-bill demo route: every variant of a QR-bill as one PDF.
 *
 * Usage:
 *   php -S 127.0.0.1:8000 tools/qr-bill-demo.php
 *   open http://127.0.0.1:8000/qr-bill-demo
 *
 * Boots QrBillDemoKernel (tests/Support/Demo), the test kernel plus the route; the variant
 * list and what is skipped are in QrBillDemoController's docblock.
 */

use jonasarts\Bundle\TCPDFBundle\Tests\Support\Demo\QrBillDemoKernel;
use Symfony\Component\HttpFoundation\Request;

$autoload = __DIR__.'/../vendor/autoload.php';

if (!is_file($autoload)) {
    fwrite(\STDERR, "Dependencies are missing - run \"composer install\" first.\n");

    exit(1);
}

require $autoload;

$kernel = new QrBillDemoKernel('dev', true);
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
