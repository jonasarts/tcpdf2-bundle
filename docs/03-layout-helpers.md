# Layout helpers & DTOs

The core value of this bundle is the set of helpers for building mm-precise PDF layouts by
hand on top of TCPDF. This page covers the paper factories, the address-box helpers, the
Swiss QR-bill (ESR) renderer, and the typed DTO API added in 8.0.

## Paper factories & conveniences

`TCPDF` (the service, `jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF`) extends `\TCPDF` and adds:

- `TCPDF::createA3()`, `createA4()`, `createA5()`, `createA6()` — return a portrait
  document in millimetres for the given ISO 216 format.
- `createA3('L')` etc. — pass `'L'` for landscape.
- `registerHeader(Closure $c)` / `registerFooter(Closure $c)` — the closure runs for every
  page, from `defaultPageContent()`. It receives the page id and is bound to the document,
  so `$this` is the PDF. It may draw directly and/or return a PDF content string, which is
  appended to the page. A `static` closure is called unbound instead of being rejected.
- `getFont(): array` — the selected `['family' => …, 'style' => …, 'size' => …]`.

```php
$pdf = TCPDF::createA4();
$pdf->registerFooter(function (int $pid): string {
    return $this->getTextCell('Page '.($pid + 1), $pid, 0, 285, $this->getPageWidth(), 5, halign: 'C');
});
$pdf->addPage();
```

> The closure is invoked while the page is being set up, so draw at absolute
> coordinates rather than relying on a cursor — there is none.

## Geometry: `Rect`

`TCPDF\Types\Rect` is a small mutable struct (`x`, `y`, `width`, `height`) with
`inset($margin)`, `offset($x, $y)`, `copy()`, the static `Rect::A4($portrait)`, and an
iterator that yields `x, y, width, height` in order. `inset`/`offset` mutate and return
`$this` for chaining.

## Address boxes

For window envelopes and Pingen layouts:

- `PDFHelper::addAddressBoxC5()` / `addAddressBoxC5Right()` — C5 window left / right.
- `PDFHelper::addAddressBoxC65()` — C6/5 document pocket, window right.
- `PDFHelper::addAddressBoxC5Left4Pingen()` / `addAddressBoxC5Right4Pingen()` — Pingen
  address area (22/60/85.5/25.5 mm and 118/60/85.5/25.5 mm).

The exact millimetre coordinates are locked by `tests/Unit/AddressBoxTest.php`.

`TCPDF\Layout\AddressBoxFormat` is the enum behind them — its case values are the format
strings `addAddressBox()` accepts, and `area()` returns the envelope window (or, for the
Pingen cases, the prescribed area) as a `Rect`. With `debug: true` that area is outlined,
which is what you hold against the envelope. `TCPDF\Layout\AddressBoxRenderer` does the
placing.

Typed variant:

```php
use jonasarts\Bundle\TCPDFBundle\TCPDF\PDFHelper;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\AddressBoxOptions;

PDFHelper::addAddressBox($pdf, 'C5', $address, new AddressBoxOptions(
    pp: 'P.P.',
    sender: 'CH-2501 Biel',
    debug: false,
));
```

`AddressBoxOptions` replaces the old `?array $pp` / `bool $debug` parameter pair; the
positional helpers remain available and unchanged.

## Swiss QR-bill (ESR)

The reference is the [Swiss Implementation Guidelines for the QR-bill](https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/ig-qr-bill-v2.3-en.pdf)
(SIX, version 2.3, in force since 21 November 2025). Field lengths, the permitted
character set, the reference types and the payload's element list all come from chapter
4.2.2 and Annex A there.

For anything the guidelines leave to the layout — spacing in particular — the
[Style Guide QR-Rechnung](https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/style-guide-qr-bill-de.pdf)
is the reference. Its mock-ups are drawn 1:1, so distances can be measured off them
directly. A label and its value are consecutive lines; the 5 mm of air belongs after a
block, not inside one.

> **The combined address type (K) is rejected.** Version 2.3 of the Implementation
> Guidelines removed the option for combined address fields; the structured address
> `"S"` is the only address type. A bill with `"K"` (`Address::combined()`, the
> `$…Address1` / `$…Address2` parameters of the positional API) throws
> `InvalidQrBillException` with the violation `address_type`. Use
> `Address::structured()` / `AddressType::STRUCTURED`.

The QR-bill rules come from the engine-free library
[`jonasarts/swiss-qr-bill`](https://github.com/jonasarts/swiss-qr-bill): it builds the
payload, chooses the account, checks the bill and supplies the print forms. The bundle
draws. `TCPDF\Esr\EsrBillRenderer` is the rendering core. Both entry points reach it
the same way: they build the library's `QrBill` and hand it over.

The positional API is `PDFHelper::addQrCodeEsr()`, and the service-level
`TCPDF::addQrCodeEsrFooter()` / `addQrCodeEsrPage()` with their page-break handling.

Every entry point builds and checks the whole bill - every rule of the standard, the page
width and the two image assets (they exist, and the document's engine can read them
through its allowed paths and import them) - before it starts a page or draws anything. A
rejected bill throws `InvalidQrBillException` of `jonasarts/swiss-qr-bill` with every
violation, or an `InvalidArgumentException` - the bundle's own (address type letter, page
width, asset) or the library's (`EsrPayment` amount, `Address` country code), see
[Exceptions](02-basic-usage.md#exceptions) - and leaves the document exactly as it was:
the page variants add no page, the footers do not break to one.

A page narrower than the bill's 210 mm (A5 portrait, A6) would cut it off and is
rejected. A footer whose current page is too low for the bill's 105 mm breaks to a new
page in the document's format, and that page has to be wide enough.

Typed DTO API, the direct path — `Address` validates the country code, so nothing is
re-checked downstream:

```php
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\SwissQrBill\Party\AddressType;

$recipient = Address::structured('Robert Schneider AG', 'Rue du Lac', '1268', '2501', 'Biel', 'CH');
$sender    = Address::structured('Pia Rutschmann', 'Grosse Marktgasse', '28', '9400', 'Rorschach', 'CH');

$payment = new EsrPayment(
    mode: AddressType::STRUCTURED,
    qrIban: 'CH4431999123000889012',
    iban: 'CH5800791123000889012',
    amount: 199700,            // centimes -> printed "1 997.00", encoded "1997.00"
    reference: '210000000003139471430009017',
    subject: 'Invoice 2026-0001',
);

$pdf->addEsrPaymentPage($payment, $recipient, $sender);
```

Use `Address::structured(...)` for the structured address (street/building/postal/city).
The country code is validated (ISO-3166 alpha-2) by the `Address` constructor.

### Reference types

The reference type is not selected by the caller — it follows from the reference itself,
and with it the account the bill is settled through:

| `EsrPayment::$reference` | Type | Account used | Printed as |
|---|---|---|---|
| 27 digits | `QRR` | `$qrIban` | blocks of 5, grouped from the right |
| starts with `RF` | `SCOR` | `$iban` | blocks of 4, grouped from the left |
| empty or `null` | `NON` | `$iban` | no reference block |

`SCOR` is the Creditor Reference per ISO 11649 — 5 to 25 alphanumeric characters, `RF`
followed by two check digits computed modulo 97-10. The standard forbids combining it
with a QR-IBAN, which is why the plain IBAN is selected automatically:

```php
$payment = new EsrPayment(
    mode: AddressType::STRUCTURED,
    qrIban: 'CH4431999123000889012',
    iban: 'CH5800791123000889012',
    amount: 199700,
    reference: 'RF18539007547034',   // -> SCOR, settled through $iban
);
```

`jonasarts\SwissQrBill\Reference\ReferenceType` exposes the same logic (`detect()`,
`usesQrIban()`, `printBlockSize()`) if you need it outside the renderer.

A payer whose name, address and town are all empty is no payer: the amount and address
areas become corner-marked fields to be filled in by hand, and the debtor group of the
QR code stays empty. A payer with a name needs a postal code and a town; a name of blanks
only is reported as `required`.

Amounts are in centimes. `null` means no amount: the bill is printed with the
corner-marked amount field. `0` is rejected (`amount`): an open bill has no amount, not
an amount of zero. A printed amount carries a blank as the thousands separator
("1 590.00", as the Implementation Guidelines prescribe); the QR code carries it without
("1590.00"). An amount below zero or above 999 999 999.99 CHF
(`Payload::MAX_AMOUNT`, 99 999 999 999 centimes) is rejected by every entry point,
before anything is drawn or a page is started - the QR-bill carries nothing outside
that range. Bills are in CHF.

### Strict mode

Every bill is checked against the Implementation Guidelines - character set, field
lengths, required fields, address type, country, amount, reference and the account for
the reference type - and no value is changed. A bill that breaks a rule throws
`jonasarts\SwissQrBill\Exception\InvalidQrBillException` (an `InvalidArgumentException`)
with every violation, before a page is started or anything is drawn:

```php
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;

try {
    $pdf->addEsrPaymentFooter($payment, $recipient, $sender);
} catch (InvalidQrBillException $e) {
    foreach ($e->violations as $violation) {
        // e.g. "creditor.city" "too_long" "The city is 36 characters long, at most 35 are permitted."
        echo $violation->field, ' ', $violation->code, ' ', $violation->detail, "\n";
    }
}
```

The lenient mode of 8.x, which cut over-long values with "..." and checked little, was
removed in 9.0. `tcpdf.qr_bill.mode` accepts only `strict`, and `Mode::LENIENT` passed to
`setQrBillMode()` or to the `qrBillMode` argument throws an `InvalidArgumentException`.
[UPGRADE-9.0.md](../UPGRADE-9.0.md) lists what changes for a bill that 8.x drew in the
lenient mode.

### Data handling

The value objects behind the renderer belong to `jonasarts/swiss-qr-bill`. `Party` holds
one party — creditor or debtor — and resolves the address lines for the address type.
`QrBill` brings the bill once into the form it is printed and encoded in: which account
is used (QR-IBAN for a QR reference, plain IBAN otherwise), the IBAN in groups of four,
the reference in groups, the amount and the message. `Payload` writes the 34-line SPC
payload.

`EsrInfoBlocks::receipt()` / `payment()` turn a bill into the labelled blocks of the
information section. `EsrBillRenderer` places them line by line, breaking anything too
wide for its column — that is what allows bold headings and the exact line advances the
Style Guide prescribes, neither of which the HTML renderer could produce.

You do not need any of them to render a bill — `addQrCodeEsr()` and the DTO API build them
for you — but `QrBill::create(...)->qrPayload()` is useful to obtain the payload without
drawing anything.

### Outer print border

The Style Guide's dimensioned drawing states the receipt as `5 | 52 | 5` and the payment
part's information column as `87` with a 5 mm margin, in red and therefore mandatory. That
is the default.

Printers differ, though: where the non-printable edge is wider than 5 mm the receipt comes
out cut off. Widen the border per document, and the text moves inwards while the columns
lose the same millimetres:

```php
$pdf = TCPDF::createA4();
$pdf->setEsrOuterBorder(7.0);   // 5.0 to 7.0 mm, default 5.0
```

The prescribed fill-in fields — 52 × 20 and 30 × 10 mm on the receipt, 65 × 25 and
40 × 15 mm on the payment part — keep their position and size regardless, since those are
fixed by the standard.

The border is capped at 7 mm. The standard prescribes 5 mm and does not allow a wider one,
and the labels limit how far it can go: on a bill without an amount, the receipt's
"Betrag" label stays where the Style Guide puts it, and from 8.13 mm "Währung" runs into
it. 7 mm leaves a millimetre between them and still covers the common quarter-inch
(6.35 mm) non-printable edge.

### Type sizes

Chapter 3.4 prescribes the receipt exactly — 6 pt bold headings, 8 pt values — and gives
the payment part as a range of 6 to 10 pt with headings 2 pt below their values, 10/8 pt
recommended. Both titles are 11 pt bold. The two parts are therefore deliberately set at
different sizes.

The payment part uses the recommended 10/8 pt. That was only reachable once the
information blocks stopped being set as HTML: the extra space the HTML renderer put
between a heading and its values pushed a fully populated bill to 77.71 mm against the
76 mm reserved. `EsrRenderingTest` asserts that the blocks still fit and that their line
advances are the calibrated ones.

### Geometry

Every coordinate the renderer places is tabulated in
[QR-bill geometry](04-qr-bill-geometry.md), with the Style Guide page each one comes from.
Argue about a position there before changing a constant.


`TCPDF\Esr\EsrLayout` holds the prescribed millimetre geometry and type sizes as named
constants — page and part dimensions (`A4_WIDTH`, `PART_HEIGHT`, `RECEIPT_WIDTH`,
`PAYMENT_WIDTH`, `TOP`), the QR code and Swiss cross (`QR_SIZE`, `CROSS_SIZE`), the
content columns (`RECEIPT_CONTENT_WIDTH`, `PAYMENT_INFO_X`, `PAYMENT_INFO_WIDTH`) and the
corner-marked fill-in fields. These follow the QR-bill implementation guidelines and are
not tuning knobs; a bank may reject a bill that deviates. Read them if you place your own
content around the bill.

### Assets

`addQrCodeEsr()` renders two images — the scissors glyph and the Swiss cross — resolved by
default from `src/Resources/assets/images/` (`schere.png`, `ch-kreuz.png`). See the README
in that directory. Override per call with the `$asset_schere` / `$asset_kreuz` parameters
(or `EsrPayment::$assetSchere` / `$assetKreuz`).

## Reference numbers

`TCPDF\Utils\BankingUtils` was removed in 9.0. Use `jonasarts/swiss-qr-bill`:
`Reference\QrReference::generate()` builds a QR reference with its check digit,
`QrReference::checkDigit()` computes the check digit alone, `QrReference::isValid()`
checks one, and `Format::blocks()` groups a value for printing. See
[UPGRADE-9.0.md](../UPGRADE-9.0.md).
