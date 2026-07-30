Using the bundle
================

The service is just a wrapper to the TCPDF class. You can call on it any method provided by the TCPDF class.

In the php code examples, ``$this`` referes to a controller.

Retrieve the service like any other public symfony service via DI:

```php
   // TCPDF $tcpdf
```

For dependency injection use `jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF` class.

```php
    /**
     * This is a regular Controller action.
     *
     * @Route("/pdf")
     */
    public function pdfAction(Request $request, \jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF $pdf)
    {
        // use $pdf like example below

        $pdf->SetCreator(PDF_CREATOR);

        [...]
    }
```

A basic example:

```php
    // TCPDF $pdf;

    // set document information
    $pdf->setCreator('My Application');
    $pdf->setAuthor('Jane Doe');
    $pdf->setTitle('TCPDF Example');
    $pdf->setSubject('TCPDF Example');
    $pdf->setKeywords('TCPDF, example');

    // select a font (family, style, size in pt)
    $pdf->setFont('helvetica', '', 12);

    $pdf->addPage();

    // draw a single line of text at an absolute position (mm from the top-left)
    $pdf->drawText('TCPDF Example 002', 20, 20, 170, 6);

    // multi-line text: newlines are honoured, long lines wrap at the given width
    $txt = "Header and footer are opt-in - register a closure for them.\n"
         . 'Coordinates are millimetres, measured from the top-left corner.';
    $pdf->drawMultiCell($txt, 20, 30, 170, 20);

    // or let the HTML/CSS renderer lay text out
    $pdf->addHTMLCell('<p><b>Bold</b> and <i>italic</i> work too.</p>', 20, 55, 170, 10);

    // the raw PDF as a string; savePDF()/downloadPDF()/renderPDF() are also available
    $data = $pdf->getOutPDFString();
```

## Where the API lives

The service extends `Com\Tecnick\Pdf\Tcpdf` from
[`tecnickcom/tc-lib-pdf`](https://github.com/tecnickcom/tc-lib-pdf), so its whole API is
available on `$pdf` — `addPage()`, `addTextCell()`, `addHTMLCell()`, `setTitle()`,
`getOutPDFString()` and so on. This bundle adds page-format factories, font handling with
bundled metrics, header/footer closures, the Swiss QR-bill and the address boxes, plus a
few convenience primitives:

| Method | Purpose |
| --- | --- |
| `setFont($family, $style, $size)` | select a font; bundled Helvetica resolves automatically |
| `drawText($text, $x, $y, $w, $h, $align)` | one line of text, no cell box |
| `drawMultiCell($text, $x, $y, $w, $h, ...)` | wrapped multi-line text |
| `drawLine($x1, $y1, $x2, $y2, $width)` | a straight line |
| `drawRect($x, $y, $w, $h, $lineWidth)` | a rectangle outline |
| `drawImage($file, $x, $y, $w, $h)` | an image; omit `$h` to keep the aspect ratio |
| `drawQrCode($data, $x, $y, $size)` | a QR code |
| `setTextColor($color)` | `'black'`, `'#333333'`, `'cmyk(0,0,0,80)'`, … |
| `measureHtmlHeight($html, $width)` | height the HTML would occupy, in mm |
| `getPageWidth()` / `getPageHeight()` | page size in the document unit |
| `getNumPages()` | number of pages added |

Read the upstream documentation at [tcpdf.org](https://tcpdf.org) and in the
[tc-lib-pdf repository](https://github.com/tecnickcom/tc-lib-pdf).

[Return to the index.](index.md)
