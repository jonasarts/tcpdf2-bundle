# Upgrading

## From `jonasarts/tcpdf-bundle` 8.x to `jonasarts/tcpdf2-bundle` 8.1.0

```diff
-    "jonasarts/tcpdf-bundle": "^8.0"
+    "jonasarts/tcpdf2-bundle": "^8.1"
```

The two packages share the PHP namespace `jonasarts\Bundle\TCPDFBundle\`, so they
**conflict**. Replace the requirement, do not add it. Nothing in your `use` statements,
bundle registration or service wiring changes — `TCPDF` is still fetched by class id and
is still `public`.

### What actually changed

The engine moved from the deprecated `tecnickcom/tcpdf` to `tecnickcom/tc-lib-pdf`, and
`TCPDF` now extends `Com\Tecnick\Pdf\Tcpdf` instead of `\TCPDF`.

**The legacy drawing API is gone, and with it the cursor.** TCPDF 6 kept a current
position that `Cell()` and friends advanced; the new engine has none. Every drawing call
takes absolute coordinates, in millimetres, measured from the top-left corner. That
origin is the same as before, so your existing coordinate arithmetic carries over
unchanged — you only stop *tracking* a position and start *passing* it.

### The good news

If you only use the Swiss QR-bill and the address boxes, **nothing changes**:

```php
$pdf->addQrCodeEsrFooter(...);   // unchanged
$pdf->addEsrPaymentPage(...);    // unchanged
$pdf->addAddressBoxC5(...);      // unchanged
$pdf->addAddressBoxC5Right4Pingen(...);
```

These were ported and their millimetre geometry was verified against the old rendering.
Only `$pdf->AddPage()` → `$pdf->addPage()` needs adjusting around them.

### Method mapping

| TCPDF 6 | tcpdf2-bundle |
| --- | --- |
| `AddPage()` | `addPage()` |
| `SetFont($f, $s, $size)` | `setFont($f, $s, $size)` |
| `AddFont(...)` | *(none)* — fonts resolve when selected |
| `SetXY($x, $y)` | *(none)* — pass the coordinates to the drawing call |
| `GetY()` / `SetY()` | *(none)* — there is no cursor |
| `Cell($w, $h, $txt, …)` | `drawText($txt, $x, $y, $w, $h, $align)` |
| `Text($x, $y, $txt)` | `drawText($txt, $x, $y)` |
| `MultiCell($w, $h, $txt, …, $x, $y)` | `drawMultiCell($txt, $x, $y, $w, $h, $halign, $valign)` |
| `writeHTMLCell($w, $h, $x, $y, $html)` | `addHTMLCell($html, $x, $y, $w, $h)` |
| `Line($x1, $y1, $x2, $y2, $style)` | `drawLine($x1, $y1, $x2, $y2, $width, $color)` |
| `Rect($x, $y, $w, $h)` | `drawRect($x, $y, $w, $h, $lineWidth, $color)` |
| `Image($file, $x, $y, $w, $h)` | `drawImage($file, $x, $y, $w, $h)` — omit `$h` to keep the ratio |
| `write2DBarcode($d, 'QRCODE,M', $x, $y, 46, 46, …)` | `drawQrCode($d, $x, $y, 46, 'M')` |
| `SetTextColor(0, 0, 0, 100)` | `setTextColor('cmyk(0,0,0,100)')`, or `'black'` / `'#333333'` |
| `getTextColor()` | *(none)* — the colour is write-only; `getFont()` reports the font |
| `setCellHeightRatio($f)` | the `$lineSpace` argument of `drawMultiCell()` (absolute, not a factor) |
| `setCellPadding($p)` | `setDefaultCellPadding($p)` |
| `SetAutoPageBreak($on, $m)` | `$pdf->page->enableAutoPageBreak($on)` |
| `setPrintHeader(false)` | *(none)* — headers are opt-in, see below |
| `Output($name, 'S')` | `getOutPDFString()` |
| `Output($name, 'I')` | `renderPDF()` |
| `Output($name, 'D')` | `downloadPDF()` |
| `Output($name, 'F')` | `savePDF()` |
| `SetTitle()` / `SetAuthor()` / … | `setTitle()` / `setAuthor()` / … (lower-case initial) |

`getPageWidth()` / `getPageHeight()` survive, but **always** return the document unit
(mm). The legacy `getPageWidth($pageNumber)` returned points — if you compensated for
that with `getScaleFactor()`, drop the compensation.

### Before / after

```php
// TCPDF 6
$pdf->AddPage();
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetXY(20, 30);
$pdf->Cell(80, 5, 'Invoice 4711');
$pdf->SetFont('helvetica', '', 9);
$pdf->MultiCell(80, 5, $address, 0, 'L', false, 1, 20, 40);
$data = $pdf->Output('invoice.pdf', 'S');
```

```php
// tcpdf2-bundle
$pdf->addPage();
$pdf->setFont('helvetica', 'B', 11);
$pdf->drawText('Invoice 4711', 20, 30, 80, 5);
$pdf->setFont('helvetica', '', 9);
$pdf->drawMultiCell($address, 20, 40, 80, 5);
$data = $pdf->getOutPDFString();
```

### Headers and footers

`Header()` and `Footer()` no longer exist to override. `registerHeader()` /
`registerFooter()` still take a closure, but it now runs from `defaultPageContent()`,
receives the page id, and may return a PDF content string:

```php
// TCPDF 6
$pdf->registerFooter(function (): void {
    $this->SetY(-15);
    $this->Cell(0, 10, 'Page '.$this->getAliasNumPage(), 0, 0, 'C');
});
```

```php
// tcpdf2-bundle
$pdf->registerFooter(function (int $pid): string {
    return $this->getTextCell('Page '.($pid + 1), $pid, 0, 285, $this->getPageWidth(), 5, halign: 'C');
});
```

The closure is invoked while the page is being built, so draw at absolute coordinates.
`$this` is the document, as before; a `static` closure is called unbound rather than
rejected.

### Fonts

If you printed in Helvetica, there is nothing to do. The bundle ships the four metrics and
points `K_PATH_FONTS` at them, so a plain `composer install` is enough — upstream would
otherwise require a `make fonts` build step.

`PDFHelper::FONT_BOLD` is still `'helveticaB'` and still works; `setFont('helvetica', 'B')`
is the direct form.

**If you printed in anything else, that font is gone.** TCPDF 6 shipped some sixty
definitions — the DejaVu family, FreeSans, the CID fonts. tc-lib-pdf ships none, and this
bundle carries only the four Helvetica faces it needs itself. A `setFont('dejavusans', …)`
that worked before now fails with `unable to read file: dejavusans.json`. Convert the TTF
once with the upstream importer and keep the result in your own repository:

```
php vendor/tecnickcom/tc-lib-pdf-font/util/convert.php \
    --outpath=/path/to/your/fonts/ --type=TrueTypeUnicode --flags=32 --encoding_id=1 \
    --fonts=/path/to/DejaVuSans.ttf,/path/to/DejaVuSans-Bold.ttf
```

Then name that directory **twice** — as the constant, so the lookup finds the definitions,
and as an extra allowed path, so the file sandbox permits reading them:

```php
define('K_PATH_FONTS', '/path/to/your/fonts/');            // before the first PDF is built

$pdf = new TCPDF('P', 'mm', 'A4', ['/path/to/your/fonts'], subsetFonts: true);
```

Setting only the constant is the easy mistake: the lookup then points at a directory the
sandbox refuses to read, and the failure names the font file rather than the permission.

`subsetFonts` matters here because your font is *embedded*, and unlike TCPDF 6 this engine
embeds it whole by default. For DejaVu Sans Condensed that is 722 kB per document against
74 kB subsetted. It has no effect on Helvetica, which is never embedded at all.

### Local images and other resources

The engine reads local files only from an allowlist. The bundle's own assets, the system
temp directory and `vendor/tecnickcom/` are trusted. Loading an image from anywhere else
now throws `Unable to read image file` unless you declare the directory:

```php
$pdf = new TCPDF('P', 'mm', 'A4', ['/var/www/shared/assets']);
```

Remote (HTTP) loading is off by default — deliberately, as SSRF protection when rendering
untrusted markup.

### Two things worth testing rather than assuming

- **Output is structurally equivalent, not byte-identical.** Line breaking and font
  metrics differ slightly, so long flowing documents can paginate differently. Compare a
  representative document before and after.
- **A font selected mid-page used to be silently ignored** by an early version of this
  port. It is fixed, but if you generate PDFs with many font switches, check that bold and
  size changes land where you expect.

### If you would rather not migrate yet

`jonasarts/tcpdf-bundle` stays on `tecnickcom/tcpdf` 6.x and receives fixes. It is marked
abandoned to point at this package, which is advisory only — it keeps working.
