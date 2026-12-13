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

enum FontStyle: string
{
    case NORMAL = '';
    case BOLD = 'B';
    case ITALIC = 'I';
    case UNDERLINE = 'U';
    case STRIKETHROUGH = 'D';
    case OVERLINE = 'O';

    /* combined styles */

    case BOLD_ITALIC = 'BI';
    case BOLD_UNDERLINE = 'BU';
    case BOLD_ITALIC_UNDERLINE = 'BIU';
}
