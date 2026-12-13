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

## Extending the service

`jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF` is a documented extension point: extend it
for a document type of your own — a letterhead, an invoice layout — and keep everything
the bundle adds, the QR-bill included. It stays non-final in future versions; its public
and protected API follows Semantic Versioning, its private members are not part of it.

```php
namespace App\Pdf;

use jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF;

final class InvoicePdf extends TCPDF
{
    public function __construct()
    {
        parent::__construct('P', 'mm', 'A4');

        $this->registerFooter(fn (int $pid): string => $this->getTextCell('Page '.($pid + 1), $pid, 0, 285, $this->getPageWidth(), 5, halign: 'C'));
    }

    public function addLetterhead(string $company): void
    {
        $this->setFont('helvetica', 'B', 14);
        $this->drawText($company, 20, 15, 170, 6);
        $this->setFont('helvetica', '', 10);
    }
}
```

```php
$pdf = new InvoicePdf();
$pdf->addPage();
$pdf->addLetterhead('Muster AG');
$pdf->addEsrPaymentFooter($payment, $recipient, $payer);
```

Things to know:

- **Call the parent constructor.** It registers the bundled fonts and the file sandbox
  the QR-bill images need; pass `$extraAllowedPaths` / `$subsetFonts` through if you
  use them.
- **Headers and footers are closures**, registered with `registerHeader()` /
  `registerFooter()` — there is no `Header()` / `Footer()` to override (see
  [UPGRADE.md](../UPGRADE.md)).
- **The factories build the base class.** `createA3()` … `createA6()` return a `TCPDF`,
  also when called on your subclass; instantiate your class with `new`.
- **Overriding a drawing method changes the bundle's output too.** The QR-bill and the
  address boxes draw through the public primitives — `setFont()`, `drawText()`,
  `drawLine()`, `drawRect()`, `drawCornerRect()`, `drawImage()`, `drawQrCode()`. An
  override applies to them as well, which is useful for instrumentation (the bundle's own
  tests record the QR-bill layout that way) and a risk for anything else: the bill's
  geometry is prescribed.
- **Your class is your service.** The bundle registers `TCPDF` itself; with Symfony's
  default `App\` resource loading your subclass is registered and autowired like any
  other class of yours.

`tests/Support/InvoicePdf.php` is this example, apart from its namespace;
`ExtensionPointTest` keeps it working.

## Exceptions

The bundle throws only its own exceptions. All of them implement
`jonasarts\Bundle\TCPDFBundle\Exception\TCPDFException`, so one `catch` handles any
error of the bundle:

| Exception (`jonasarts\Bundle\TCPDFBundle\Exception\…`) | Extends | Thrown when |
|---|---|---|
| `InvalidArgumentException` | `\InvalidArgumentException` | an unknown page format or orientation, an image `drawImage()` cannot measure, a QR-bill outer border outside 5-7 mm, an address type other than "S"/"K", a country code of the positional QR-bill API that is not two characters long, a QR-bill asset that is missing or that the document cannot draw (outside its allowed paths, or not an image the engine can import), an unknown address-box format, or (deprecated `BankingUtils`) a reference input that is not digits or has the wrong length |

The class extends the SPL exception the bundle threw before 8.7 (same message), so
existing `catch` blocks for it keep working.

The QR-bill rules live in `jonasarts/swiss-qr-bill`, and its exceptions pass through
unchanged; they implement `jonasarts\SwissQrBill\Exception\SwissQrBillException`, not
`TCPDFException`:

| Exception (`jonasarts\SwissQrBill\Exception\…`) | Extends | Thrown when |
|---|---|---|
| `InvalidArgumentException` | `\InvalidArgumentException` | an amount below 0 or above 999 999 999.99, a country code of `Address` that is not two letters, or (deprecated `BankingUtils::modulo10()`) a non-digit |
| `InvalidQrBill` | `\InvalidArgumentException` | the strict QR-bill mode rejects the bill ([Layout helpers & DTOs](03-layout-helpers.md)) |

Every one of them extends `\InvalidArgumentException`, so catching that still handles
all of them:

```php
use jonasarts\Bundle\TCPDFBundle\Exception\TCPDFException;
use jonasarts\SwissQrBill\Exception\SwissQrBillException;

try {
    $pdf->addEsrPaymentFooter($payment, $recipient, $sender);
} catch (TCPDFException $e) {
    // the bundle: e.g. a missing asset
} catch (SwissQrBillException $e) {
    // the QR-bill library: e.g. a rule of the strict mode
}
```

### How errors reach your application

- **Nothing is swallowed or converted.** The bundle catches no exception, logs nothing
  and maps nothing to HTTP; an exception reaches your code as thrown. Which status code
  a rejected bill gets is your controller's decision.
- **Checked before anything is drawn.** The QR-bill entry points check the whole bill -
  address type, country codes, amount, and that the document can draw both assets
  (the engine reads them through its allowed paths and imports them, as `drawImage()`
  will) - before they start a page or draw anything, so a rejected bill leaves the
  document as it was. An asset the engine refuses arrives as the bundle's
  `InvalidArgumentException`, with the engine's exception as its previous one. The same holds for the strict mode's `InvalidQrBill`.
- **Engine exceptions pass through.** `TCPDF` extends `Com\Tecnick\Pdf\Tcpdf`, so the
  whole engine API is the service's API, and the engine's exceptions reach you
  unchanged: tc-lib-pdf has one `Exception` class per component
  (`Com\Tecnick\Pdf\Font\Exception`, `Com\Tecnick\Pdf\Image\Exception`,
  `Com\Tecnick\File\Exception`, ...), each extending `\Exception` directly, with no
  common base. They mean the engine could not do its part (a font or file it cannot
  read, a broken image), not that the bundle rejected an argument.
- **Deprecations, not errors, for what will throw in 9.0.** An extra allowed path that
  does not resolve, and the lenient QR-bill mode, raise a silenced `E_USER_DEPRECATED`
  (as Symfony does): it shows up in the profiler and the deprecation log, and nothing
  else changes.
- **Configuration errors fail at container build.** An unknown `tcpdf.qr_bill.mode`
  raises Symfony's `InvalidConfigurationException` on `cache:clear`, not at the first
  request.

[Return to the index.](index.md)
