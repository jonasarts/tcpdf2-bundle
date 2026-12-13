# Upgrading within 8.x and from tcpdf-bundle

## From 8.5 to 8.6: QR-bill core moved to `jonasarts/swiss-qr-bill`; lenient mode deprecated, switch to strict before 9.0

The QR-bill rules - the payload, the QR and Creditor References, the account choice,
the field limits and the print forms - moved into the engine-free library
[`jonasarts/swiss-qr-bill`](https://github.com/jonasarts/swiss-qr-bill) (`^1.0`), which
Composer now installs with the bundle. The bundle keeps the layout and the drawing.

**Nothing breaks.** The public API and the output are those of 8.5.1: the same
methods and arguments, the same payload bytes, the same printed bill, the same
exceptions. The bundle's whole 8.5.1 test suite runs unchanged against the library.

### The lenient mode is deprecated

Up to 8.5 the bundle cut over-long values with "..." and checked little but the amount
range. That behaviour is now the library's **lenient mode**. It stays the default
until 9.0, but it is **deprecated**: every bill rendered in it raises the library's
silenced `E_USER_DEPRECATED` ("Since jonasarts/swiss-qr-bill 1.0: Mode::LENIENT is
deprecated ..."), which Symfony's deprecation log and PHPUnit report and which changes
nothing else. 9.0 removes the lenient mode; switch to the strict mode before.

The **strict mode** checks the bill against the Swiss Implementation Guidelines
QR-bill and changes no value. A bill that breaks a rule throws
`jonasarts\SwissQrBill\Exception\InvalidQrBill` with the list of every violation
(`->violations`, each with `field`, `code`, `detail`), before a page is started or
anything is drawn. `InvalidQrBill` extends `\InvalidArgumentException`, so existing
`catch` blocks still catch it.

Switch on the strict mode for the whole application:

```yaml
# config/packages/tcpdf.yaml
tcpdf:
    qr_bill:
        mode: strict    # default: lenient (deprecated)
```

for one document, or for one bill:

```php
use jonasarts\SwissQrBill\Mode;

$pdf->setQrBillMode(Mode::STRICT);                                  // every bill of $pdf
$pdf->addEsrPaymentFooter($payment, $recipient, $payer, qrBillMode: Mode::STRICT); // this bill
```

`addQrCodeEsrFooter()`, `addQrCodeEsrPage()`, `addEsrPaymentFooter()`,
`addEsrPaymentPage()`, `PDFHelper::addQrCodeEsr()` and `PDFHelper::addEsrPayment()` take
the optional `qrBillMode` argument (named so, because `mode` is the address type). A
mode passed to the call wins over the document's, the document's over the
configuration.

What the strict mode rejects or does differently, for the bill as you pass it:

| Input | Lenient (8.5 behaviour) | Strict |
|---|---|---|
| a field over its length (name 70, street 70, building number 16, postal code 16, town 35, message 140 characters) | cut with "..." | `too_long` |
| a character outside the QR-bill character set; a line break or tab | encoded as given | `charset`, `line_break` |
| creditor without name, postal code or town; a debtor with any field filled in but without them | encoded as given | `required` |
| address type K (`EsrMode::MODE_K`, `Address::combined()`) | encoded | `address_type` |
| a country code that is not an assigned ISO 3166-1 code (also one of the wrong length) | length checked only | `country` |
| amount `0` | open amount | `amount` - use `null` for an open amount |
| a QR reference or Creditor Reference with a wrong check digit | encoded as given | `reference` |
| a QR reference with a plain IBAN as `qr_iban`, a Creditor Reference or none with a QR-IBAN as `iban`, an invalid IBAN | encoded as given | `account` |
| names with surrounding blanks | trimmed | taken as given |
| no debtor | the debtor group carries `S` and `CH` | the debtor group is empty (IG 2.3, 4.1.5) |
| IBAN with blanks or in lower case | encoded as given | encoded without blanks, upper-cased |

Clean the data where it is entered: `jonasarts\SwissQrBill\Text::normalize()` and
`Validator::field()` check one field at a time, see the library's README. The bundle
bills in CHF only, as before; the `currency` violation therefore does not occur.

### Deprecated classes

The bundle's QR-bill classes are thin wrappers around the library now, marked
`@deprecated since 8.6` and removed in 9.0:

| tcpdf2-bundle | jonasarts/swiss-qr-bill |
|---|---|
| `TCPDF\Enum\EsrMode::MODE_S` / `MODE_K` | `AddressType::STRUCTURED` / `AddressType::COMBINED` (K deprecated) |
| `TCPDF\Enum\ReferenceType` | `ReferenceType` (same cases and methods) |
| `TCPDF\Esr\EsrParty` | `Party` |
| `TCPDF\Esr\EsrBill` | `QrBill` (`$mode` becomes `$addressType`) |
| `TCPDF\Esr\QrPayload` | `Payload` |
| `TCPDF\Utils\BankingUtils::breakStringIntoBlocks()` | `Format::blocks()` |
| `TCPDF\Utils\BankingUtils::generateESRReferenceNumber($bic, $ref)` | `QrReference::generate($payload, $prefix)` - no six-digit rule, and zeros only are rejected; see the library's UPGRADE-1.0.md |
| `TCPDF\Utils\BankingUtils::modulo10()` | `QrReference::generate()` / `QrReference::isValid()` |

Every entry point that takes an `EsrMode` - the positional `$mode` argument and
`EsrPayment::$mode` - also takes the library's `AddressType`:

```diff
-use jonasarts\Bundle\TCPDFBundle\TCPDF\Enum\EsrMode;
+use jonasarts\SwissQrBill\AddressType;

-new EsrPayment(EsrMode::MODE_S, $qrIban, $iban, 199700, $reference);
+new EsrPayment(AddressType::STRUCTURED, $qrIban, $iban, 199700, $reference);
```

`EsrBillRenderer::render()` and `EsrInfoBlocks::receipt()` / `payment()` take the
library's `QrBill` as well as the deprecated `EsrBill`.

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
