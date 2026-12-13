# Upgrading from 8.x to 9.0

9.0 removes everything 8.x deprecated: the lenient QR-bill mode, the QR-bill wrappers
around `jonasarts/swiss-qr-bill`, and the two silenced deprecations of 8.7, which now
throw. It requires `jonasarts/swiss-qr-bill` 2.0, whose classes moved into
sub-namespaces. Coming from `tcpdf-bundle`, or from 8.5 or older, read
[UPGRADE-8.0.md](UPGRADE-8.0.md) first.

Run your application on the latest 8.x with the deprecation log on before you upgrade:
every deprecation it reports is a change listed here.

## PHP 8.3, Symfony 7.4

The bundle needs PHP 8.3 or newer and Symfony `^7.4 || ^8.0`. 8.x up to 8.6 ran on
PHP 8.2 and Symfony 7.0.

## `jonasarts/swiss-qr-bill` 2.0

Composer installs `jonasarts/swiss-qr-bill` `^2.0`. Its classes are grouped in
sub-namespaces; names, methods and arguments are unchanged, with one exception renamed.
Replace the `use` statements of the classes you use directly:

| 1.x (tcpdf2-bundle 8.6-8.x) | 2.0 (tcpdf2-bundle 9.0) |
|---|---|
| `jonasarts\SwissQrBill\AddressType` | `jonasarts\SwissQrBill\Party\AddressType` |
| `jonasarts\SwissQrBill\Party` | `jonasarts\SwissQrBill\Party\Party` |
| `jonasarts\SwissQrBill\CountryCode` | `jonasarts\SwissQrBill\Party\CountryCode` |
| `jonasarts\SwissQrBill\QrReference` | `jonasarts\SwissQrBill\Reference\QrReference` |
| `jonasarts\SwissQrBill\CreditorReference` | `jonasarts\SwissQrBill\Reference\CreditorReference` |
| `jonasarts\SwissQrBill\ReferenceType` | `jonasarts\SwissQrBill\Reference\ReferenceType` |
| `jonasarts\SwissQrBill\Iban` | `jonasarts\SwissQrBill\Account\Iban` |
| `jonasarts\SwissQrBill\Violation` | `jonasarts\SwissQrBill\Validation\Violation` |
| `jonasarts\SwissQrBill\Exception\InvalidQrBill` | `jonasarts\SwissQrBill\Exception\InvalidQrBillException` |

`QrBill`, `Mode`, `Payload` and `Format` stay where they were. The full list is in the
library's [UPGRADE-2.0.md](https://github.com/jonasarts/swiss-qr-bill/blob/main/UPGRADE-2.0.md).

## The lenient QR-bill mode is removed

Every bill is checked against the Swiss Implementation Guidelines QR-bill and drawn as
given; nothing is cut with "..." any more. A bill that breaks a rule throws
`jonasarts\SwissQrBill\Exception\InvalidQrBillException` with every violation, before a
page is started or anything is drawn.

- `tcpdf.qr_bill.mode` accepts only `strict`, the default. `lenient` fails the
  container build with Symfony's `InvalidConfigurationException`. Drop the option or
  set it to `strict`.
- `Mode::LENIENT`, passed to `TCPDF::setQrBillMode()` or as the `qrBillMode` argument of
  a QR-bill entry point, throws `Exception\InvalidArgumentException` ("The lenient
  QR-bill mode was removed in 9.0; use Mode::STRICT."). Remove the argument or pass
  `Mode::STRICT`.

If you already ran 8.x in the strict mode, nothing changes for your bills. Otherwise,
these bills that 8.x drew in its lenient default now throw:

| Bill | 8.x (lenient) | 9.0 | Fix |
|---|---|---|---|
| Address type `"K"` (`Address::combined()`, the `$…Address1` / `$…Address2` parameters) | drawn, deprecated | violation `address_type` | `Address::structured()` / `AddressType::STRUCTURED` (the standard permits K no longer since 21 November 2025) |
| Amount `0` | an open bill | violation `amount` | `null` for an open amount |
| A payer with a name but without postal code or town | drawn | violation `required` | give both, or leave the payer out entirely |
| A value too long for its field | cut with "..." | violation `too_long` | shorten it |
| A character outside the permitted set | drawn | violation `charset` | replace it |
| A country code that is not an assigned ISO 3166-1 alpha-2 code (`XX`, `12`) | drawn if two characters long | violation `country` | an assigned code |

A bill without a payer leaves the debtor group of the QR code empty, as the standard
requires; the lenient mode wrote the address type `S` and the country there. The printed
bill does not change.

## The QR-bill wrappers are removed

The classes 8.6 turned into deprecated wrappers around `jonasarts/swiss-qr-bill` are
gone. Use the library's classes:

| Removed | Use |
|---|---|
| `TCPDF\Enum\EsrMode` | `jonasarts\SwissQrBill\Party\AddressType` (`MODE_S` is `STRUCTURED`; `MODE_K` is rejected, see above) |
| `TCPDF\Enum\ReferenceType` | `jonasarts\SwissQrBill\Reference\ReferenceType` |
| `TCPDF\Esr\EsrParty` | `jonasarts\SwissQrBill\Party\Party` |
| `TCPDF\Esr\EsrBill` | `jonasarts\SwissQrBill\QrBill` |
| `TCPDF\Esr\QrPayload` | `jonasarts\SwissQrBill\Payload` (`QrBill::create(...)->qrPayload()` for a whole bill) |
| `TCPDF\Utils\BankingUtils::generateESRReferenceNumber()` | `jonasarts\SwissQrBill\Reference\QrReference::generate()` |
| `TCPDF\Utils\BankingUtils::modulo10()` | `jonasarts\SwissQrBill\Reference\QrReference::checkDigit()`, or `::isValid()` to check a reference |
| `TCPDF\Utils\BankingUtils::breakStringIntoBlocks()` | `jonasarts\SwissQrBill\Format::blocks()` |

`Dto\EsrPayment::$mode` is typed `AddressType` (was `EsrMode|AddressType`). The
positional API still takes the address type as `"S"` or as an `AddressType`.

## The deprecations of 8.7 throw

Both throw `jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException`, which
extends `\InvalidArgumentException`.

- **An extra allowed path that does not resolve.** An entry of the `TCPDF`
  constructor's `$extraAllowedPaths` that is empty, blank or not an existing path throws
  where the document is built ('The allowed path "…" cannot be resolved.'). 8.7 ignored
  it with a deprecation.
- **A QR-bill on a page narrower than 210 mm.** A5 portrait and A6 cut the bill off.
  Every QR-bill entry point throws before it starts a page or draws anything ("A
  QR-bill needs a page 210 mm wide; …"). A footer whose current page is too low breaks
  to a new page in the document's format; that format has to be wide enough too. 8.7
  drew the bill with a deprecation.

## `Types\Rect` is final

`Types\Rect` was `@final` since 8.4 and is `final` now. Wrap it instead of extending it.
`TCPDF\TCPDF` stays open for extension (see
[Extending the service](docs/02-basic-usage.md#extending-the-service)).
