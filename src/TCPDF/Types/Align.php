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

namespace jonasarts\Bundle\TCPDFBundle\TCPDF\Types;

enum Align: string
{
    case LEFT = 'L';
    case CENTER = 'C';
    case RIGHT = 'R';
    case JUSTIFY = 'J';
}
