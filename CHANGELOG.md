# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [9.0.1] - 2026-12-19

### Changed

- Requires `jonasarts/swiss-qr-bill` `^2.0.2` (was `^2.0`), so every install gets the
  fixes of 2.0.1: a country code must be two ASCII letters on every platform (a byte
  such as "ê" was taken for a letter under some locales), the values that an exception
  of `jonasarts/swiss-qr-bill` quotes are cut to 40 characters and escaped (a line
  break in a value could forge a log entry), and the strict check of a long value runs
  in linear time. The messages of these exceptions, which pass through the bundle,
  change accordingly; their classes do not.

## [9.0.0] - 2026-12-14

The upgrade steps are in [UPGRADE-9.0.md](UPGRADE-9.0.md).

### Removed (BC break)

- The lenient QR-bill mode, deprecated since 8.6. Every bill is checked against the
  Implementation Guidelines and drawn as given. `tcpdf.qr_bill.mode` accepts only
  `strict` (the default); `lenient` fails the container build. `Mode::LENIENT` passed
  to `TCPDF::setQrBillMode()` or as `qrBillMode` throws
  `Exception\InvalidArgumentException`. With it, the address type K, an amount of 0
  (use `null` for an open amount), a payer without postal code or town, over-long
  values (no longer cut with "...") and country codes that are not assigned ISO 3166-1
  codes are rejected with `InvalidQrBillException`. Without a payer the debtor group of
  the QR code stays empty.
- The deprecated wrappers around `jonasarts/swiss-qr-bill`: `TCPDF\Enum\EsrMode`,
  `TCPDF\Enum\ReferenceType`, `TCPDF\Esr\EsrParty`, `TCPDF\Esr\EsrBill`,
  `TCPDF\Esr\QrPayload` and `TCPDF\Utils\BankingUtils`. `Dto\EsrPayment::$mode` is
  typed `AddressType`.

### Changed (BC break)

- `jonasarts/swiss-qr-bill` `^2.0` (was `^1.0`): its classes are in sub-namespaces
  (`Party\AddressType`, `Reference\QrReference`, `Validation\Violation`, ...), and
  `Exception\InvalidQrBill` is `Exception\InvalidQrBillException`.
- An extra allowed path (`TCPDF` constructor, `$extraAllowedPaths`) that is empty,
  blank or does not resolve throws `Exception\InvalidArgumentException` where the
  document is built.
- A QR-bill on a page narrower than its 210 mm (A5 portrait, A6) throws
  `Exception\InvalidArgumentException` before a page is started or anything is drawn,
  also when a footer would break to a new page of the document's format.
- `Types\Rect` is `final` (`@final` since 8.4).

### Added

- Own exceptions under one base interface,
  `jonasarts\Bundle\TCPDFBundle\Exception\TCPDFException`: every exception the
  bundle throws implements it, so one `catch` handles them all. Exceptions of
  `jonasarts/swiss-qr-bill` pass through unchanged (they implement its
  `SwissQrBillException`).
- `SECURITY.md`: the supported versions and how to report a vulnerability
  (privately, by e-mail). It ships in the dist.

### Changed

- PHP 8.3 or newer (was 8.2; PHP 8.2 reaches its end of life on 31 December
  2026). On PHP 8.2, Composer keeps installing 8.6. PHPUnit `^12.0 || ^13.0`.
- Symfony `^7.4 || ^8.0` (was `^7.0 || ^8.0`): Symfony 7.0-7.3 are out of
  support; 7.4 is the LTS line.
- The service is configured in `config/services.php` (was
  `src/Resources/config/services.yaml`), so `symfony/yaml` is no longer a
  dependency.
- `UPGRADE.md` is now `UPGRADE-8.0.md`.
- Tests: the test kernels moved to `tests/Support`.
- Every PHP file carries the same file header (kept by PHP-CS-Fixer's
  `header_comment`); docs headings are all ATX (`#`).
- CI: PHP 8.3-8.5, and a backward-compatibility job
  (`roave/backward-compatibility-check`) compares the public API with the
  latest release tag.
- PHPStan checks the documented error surface: every method declares, with
  `@throws`, the bundle's own exceptions and those of `jonasarts/swiss-qr-bill` it
  passes through. The docs of `Address::combined()` / `structured()`,
  `TCPDF::createA3()`-`createA6()`, `PDFHelper::addEsrPayment()` and
  `TCPDF::addEsrPaymentFooter()` / `addEsrPaymentPage()` name exceptions that
  were missing; "Using the bundle" describes how errors reach the application.
- `TCPDF` (page format/orientation, `drawImage()`, `setEsrOuterBorder()`),
  `PDFHelper` (address type, asset, address-box format) and `Dto\EsrPayment`
  (no account) throw
  `Exception\InvalidArgumentException` instead of the SPL
  `\InvalidArgumentException`. It extends that class (same message), so
  existing `catch` blocks keep working; only code that compares the exact class
  (`$e::class === \InvalidArgumentException::class`) notices the change.
- PHPStan analyses `src` and `tests` on level `max` (was: `src` on level 8).
  The test code is typed accordingly; the positional QR-bill arguments the
  tests spread into the entry points have a shared array shape
  (`tests/Support/EsrArgumentTypes.php`).
- CI: every `actions/checkout` step sets `persist-credentials: false`, so the
  third-party plugin code that `composer update` runs cannot read the
  `GITHUB_TOKEN` from `.git/config`; Composer is pinned to an exact version
  (`composer:2.11.4`, was `composer:v2`). Renovate keeps the exact versions of
  Composer, composer-require-checker and composer-unused in the CI current.

### Fixed

- The QR-bill sits at the bottom edge of the page it is drawn on, left-aligned,
  on every page that holds it. It used to be drawn at the coordinates of A4
  portrait on any page (fold line at 192 mm): in the middle of an A3 page,
  partly or wholly below the edge of A4 landscape and A5 landscape. On A4
  portrait nothing changes.
- A QR-bill asset (`asset_schere` / `asset_kreuz`, `EsrPayment::$assetSchere` /
  `$assetKreuz`) that exists but that the document cannot draw - not an image,
  outside the document's allowed paths, or an image the engine cannot import -
  is rejected before the bill starts a page or draws anything, with
  `Exception\InvalidArgumentException` ("TCPDF asset cannot be drawn"; the
  engine's exception is its previous one). The check is the engine's own import,
  run on a copy of the document's image store. The page variants used to start
  their page and the footers to draw the separators first; the scissors then
  failed with the bundle's exception or the engine's, the cross with the
  engine's `Com\Tecnick\Pdf\Image\Exception`.
- An empty extra allowed path (`''`, or blank) no longer opens the working
  directory to the engine's file sandbox (`realpath('')` is the working
  directory); it is rejected like a path that does not resolve.
- Test double `TracingTCPDF::setFont()` named the parent's private
  `DEFAULT_FONT_*` constants as defaults, which fails as soon as a default is
  used; it repeats the values now.

## [8.6.0] - 2026-12-13

### Changed

- The QR-bill core moved to the engine-free library
  [`jonasarts/swiss-qr-bill`](https://github.com/jonasarts/swiss-qr-bill) `^1.0`, a new
  runtime requirement: payload, references, account choice, field limits and print
  forms are built there, in its lenient mode, which is the behaviour of 8.5.1 bit for
  bit. The bundle keeps layout and drawing. The public API and the output are
  unchanged; the 8.5.1 test suite passes unchanged.
- `EsrBillRenderer` and `EsrInfoBlocks` draw the library's `QrBill` and take its print
  forms (IBAN and reference in groups, the amount, the currency); they still accept the
  deprecated `EsrBill`. `Address` checks its country code with the library's
  `CountryCode` (same rule, same message).
- The positional `$mode` argument and `EsrPayment::$mode` also take the library's
  `AddressType`, besides `EsrMode` and the letter.

### Added

- Strict QR-bill mode as an opt-in: the bundle option `tcpdf.qr_bill.mode: strict`
  (default `lenient`), `TCPDF::setQrBillMode()` / `getQrBillMode()`, and an optional
  `qrBillMode` argument on `addQrCodeEsrFooter()`, `addQrCodeEsrPage()`,
  `addEsrPaymentFooter()`, `addEsrPaymentPage()`, `PDFHelper::addQrCodeEsr()` and
  `PDFHelper::addEsrPayment()`. In strict mode a bill that breaks a rule of the
  Implementation Guidelines throws the library's `InvalidQrBill` with every violation,
  before a page is started or anything is drawn; no value is cut or trimmed.

### Deprecated

- The lenient QR-bill mode, still the default: every bill rendered in it raises the
  library's silenced `E_USER_DEPRECATED`. It is removed in 9.0; switch to strict
  before, see UPGRADE.md.
- `Esr\QrPayload`, `Esr\EsrParty`, `Esr\EsrBill`, `Enum\EsrMode`, `Enum\ReferenceType`
  and `Utils\BankingUtils`: thin wrappers around the library now, removed in 9.0. Use
  `Payload`, `Party`, `QrBill`, `AddressType`, `ReferenceType`, `QrReference` and
  `Format` of `jonasarts/swiss-qr-bill`. `BankingUtils::generateESRReferenceNumber()`
  keeps its six-digit rule and returns 27 zeros for an empty reference, as before.

## [8.5.1] - 2026-11-29

### Changed

- CI (development only): the unit and integration jobs fail when a QR-bill asset
  (`schere.png`, `ch-kreuz.png`) is missing, empty or not committed, instead of
  creating an empty placeholder that hid it.

### Fixed

- QR-bill: the printed amount carries a blank as the thousands separator - "1 997.00",
  not "1997.00" - as the Implementation Guidelines 2.3 (3.5.3) prescribe, in the receipt
  and the payment part. The QR code is unchanged ("1997.00"). It is computed in whole
  centimes, so even 999 999 999.99 prints exactly.
- QR-bill: "0" as the payer's name, the additional information or an address line
  (mode K) was encoded into the QR code but treated as empty when printing - a payer
  named "0" got the blank "Zahlbar durch (Name/Adresse)" field. Only an empty value
  counts as absent now, so the printed bill matches its code. A reference of "0" still
  means no reference; it is neither printed nor encoded.

- A QR-bill rejected by `TCPDF::addQrCodeEsrPage()` / `addEsrPaymentPage()` left an empty
  page behind, and one rejected by `addQrCodeEsrFooter()` / `addEsrPaymentFooter()` on a
  page it did not fit left the page break behind: the page was started before the bill was
  checked. This affected an invalid mode, a country code of the wrong length and a missing
  image asset (`asset_schere` / `asset_kreuz`). The four methods now build and check the
  whole bill first; a rejected one leaves the document exactly as it was.

## [8.5.0] - 2026-11-29

### Added

- `QrPayload::MAX_AMOUNT`: the largest amount a QR-bill carries, in centimes.

### Changed

- **An amount below zero or above 999 999 999.99 is rejected** with an
  `InvalidArgumentException` by every QR-bill entry point that takes one:
  `PDFHelper::addQrCodeEsr()`, `TCPDF::addQrCodeEsrFooter()` and `addQrCodeEsrPage()`,
  `PDFHelper::getQrDataS()`, `QrPayload::build()`, `EsrBill::create()` and `EsrPayment`
  - before anything is drawn or a page is started. The QR-bill only allows 0.01 to
  999 999 999.99 (Implementation Guidelines 2.3, 4.2.2, `Amt`). A negative amount used
  to be encoded into the QR code as "-1.00" while the payment part showed an empty
  amount field (`EsrPayment` already rejected it); a too large one was encoded and
  printed as it was. `null` and `0` still mean "no amount". All entry points, `EsrPayment`
  included, now report it with the same message ("The QR-bill amount must not be
  negative, got … centimes." / "… must not exceed 999999999.99, got … centimes.");
  `EsrPayment` used to say "EsrPayment amount must not be negative".
- **`BankingUtils::generateESRReferenceNumber()` and `modulo10()` accept digits only**
  and throw an `InvalidArgumentException` for any other character, in either the
  reference number or the banking customer identification. A QR reference is digits
  only (Implementation Guidelines 2.3, 4.2.2, `Ref`); a non-digit used to be read as 0,
  so `generateESRReferenceNumber(null, 'ABC')` returned the invalid reference
  `00000000000000000000000ABC0` and `modulo10('12a4')` a check digit. The empty
  reference number is still padded with zeros. This applies to these two utilities
  only: a finished reference handed to the QR-bill entry points
  (`PDFHelper::addQrCodeEsr()`, `TCPDF::addQrCodeEsr*()`, `EsrPayment`) is still not
  validated - one that does not start with "RF" is taken for a QR reference as it is.

## [8.4.0] - 2026-11-29

### Added

- `EsrLayout::FONT_SIZE_PAYMENT_MIN`, `FONT_SIZE_PAYMENT_STEP` and
  `paymentFontSizes()`: the sizes the payment part may be set in. `EsrInfoBlock` takes
  the optional `nameLine` and `message` arguments that tell the renderer what it may
  shorten.
- `ReferenceType::normalize()`: a payment reference with all whitespace removed, the
  form in which it is encoded.
- Local cleanup workflow: `composer fix` (Rector, then PHP-CS-Fixer),
  `composer check` (all gates, report only), and a versioned pre-commit hook
  (`.githooks/pre-commit`: cs-check, rector-check, phpstan; activate with
  `composer hooks`).

### Changed

- `TCPDF\TCPDF` is a documented extension point: extend it for document types of your
  own (docs/02-basic-usage.md, "Extending the service"). It stays non-final; its public
  and protected API follows SemVer.
- **`TCPDF::setEsrOuterBorder()` accepts at most 7 mm instead of 15 mm** and throws the
  existing `InvalidArgumentException` above that. From 8.13 mm the receipt's "Währung"
  label ran into "Betrag" on a bill without an amount, whose position the Style Guide
  fixes; 7 mm keeps a millimetre between them and still covers a quarter-inch (6.35 mm)
  non-printable edge. The standard itself prescribes 5 mm, the default.
- Development tooling (not part of the dist):
  - Test kernel uses a temporary project dir (no artifacts in the bundle root),
    unique per checkout, PHP version and installed dependency set, so no checkout
    loads a container compiled by another.
  - `phpunit.dist.xml` fails on warnings, deprecations and risky tests.
  - CI: GitHub Actions pinned to commit SHAs, `composer-require-checker` 4.24.0 and
    `composer-unused` 0.9.6 pinned; Renovate pins action digests and waits 3 days
    before auto-merging. The integration suite runs on PHP 8.2-8.5 (was 8.4 only)
    with highest and, on 8.2/8.3, lowest dependencies; on 8.4/8.5 Symfony 7.0
    raises deprecations inside `vendor/` only.
  - The public `TCPDF` service is tested against the real container, and a test
    sweeps `src/` for the class finality convention.

### Deprecated

- Extending `TCPDF\Types\Rect` is deprecated (`@final since 8.4.0`); it will be
  `final` in 9.0. Hold a `Rect` in your own type instead. Symfony's DebugClassLoader
  reports such subclasses.

### Fixed

- QR-bill: the payment part printed its "Währung" label broken in two ("Währu" / "ng",
  the second half over "CHF"). The bold label is 12.23 mm wide at 8 pt but was drawn into
  a 10 mm box, and the engine breaks a word that overflows its box. The currency texts
  now span up to the amount column in both parts; positions are unchanged.
- QR-bill: long values no longer run out of the information section. The blocks were
  broken to their column but never checked against the height reserved for them, so a
  bill with a long creditor name and message overflowed the payment part's 63 mm, and
  values at their permitted maximum ran off the page. The renderer now applies the
  measures of the Implementation Guidelines in order: the payment part is set smaller,
  in 0.5 pt steps down to 8/6 pt (chapter 3.4; the amount section follows, as the
  "Amount" and "Details" headings must match); then the additional information is
  shortened and marked "..." (3.5.4); then names are held to two lines and other values
  to one, likewise marked. The receipt keeps its fixed 8/6 pt and is only shortened. A
  bill that fits at 10/8 pt is drawn exactly as before, and the QR code always carries
  the complete values. See "Long values" in docs/04-qr-bill-geometry.md.
- `PDFHelper::FONT_BOLD` (`'helveticaB'`) now selects Helvetica Bold. The family name
  went to the engine as given, so the PDF referenced a font named `helveticab` - not one
  of the standard 14, which leaves the face to the viewer's substitution. This affected
  the bold line of the address boxes as well. `getFont()` still reports the family as
  passed.
- A payment reference containing whitespace - typically one copied from a printed bill,
  in groups - was encoded into the QR code with the spaces and printed regrouped around
  them ("21  0000 0 000 03 …"); a Creditor Reference with a space after the "R" was
  even taken for a QR reference and paid to the QR-IBAN. Whitespace is now dropped
  before the type is detected.
- `TCPDF::setEsrOuterBorder()` let `NAN` through its range check.
- CI: Rector 2.8's `DirnameDirConcatStringToDirectStringPathRector` is skipped; its
  rewrite to `__DIR__.'/../…'` would put `..` into the asset paths, which the
  engine's file sandbox rejects.

## [8.3.0] - 2026-07-31

### Added

- `TCPDF::__construct()` takes `$subsetFonts`, embedding only the glyphs a document uses.
  It defaults to `false`, which is what the bundle did before. The flag has to be passed
  here rather than set afterwards: the parent constructor builds the font stack from it,
  so a later assignment to the inherited property is a silent no-op.

  It changes nothing for the bundled Helvetica faces — subsetting applies to
  `TrueTypeUnicode` only, and a Core font embeds no program to subset. It matters for an
  application that brings its own Unicode TTF, where the whole font travels with every
  document: a two-line A4 sheet set in DejaVu Sans Condensed measures 722 kB unsubsetted
  and 74 kB subsetted.

### Fixed

- The documentation said a custom font set needs nothing but `K_PATH_FONTS`. Definitions
  are read through the same file sandbox as images, so the directory has to be passed to
  the constructor as an extra allowed path as well — otherwise the first `setFont()` for
  such a family fails with `unable to read file: …json`, an error that names the font and
  not the permission. Corrected in `docs/01-install.md`, `UPGRADE.md`, the bundled fonts
  README and the `TCPDF` docblocks.
- `UPGRADE.md` did not say that the legacy engine's font library does not come along.
  TCPDF 6 shipped some sixty definitions; tc-lib-pdf ships none and this bundle carries
  only Helvetica, so any other family has to be converted and kept by the application. The
  Fonts section now walks through that, including the subsetting the legacy engine did by
  default and this one does not.

## [8.2.1] - 2026-07-31

Republishes 8.2.0 under a version Packagist can pick up. The 8.2.0 tag was moved
after it had already been published, and Packagist kept the reference it first saw,
so the listed 8.2.0 points at a commit one behind the tag. The installed package is
byte-identical either way — the only difference is `rector.php`, which is
`export-ignore`d and never ships. Nothing in the library changed.

## [8.2.0] - 2026-07-31

The QR-bill rendering is restructured and corrected against the
[Implementation Guidelines 2.3](https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/ig-qr-bill-v2.3-en.pdf)
and the [Style Guide](https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/style-guide-qr-bill-de.pdf).
The public API is unchanged, but a rendered bill looks different — check one against your
templates before deploying. The release also lowers the PHP requirement to 8.2.

### Added

- `SCOR`, the Creditor Reference (ISO 11649): a reference starting with `RF` is settled
  through the plain IBAN and printed in blocks of four.
- `TCPDF\Enum\ReferenceType` — the reference type follows from the reference itself.
- `TCPDF\Esr\EsrBillRenderer` is the rendering core; `addQrCodeEsr()` is a shim over it.
- `TCPDF\Esr\EsrParty`, `EsrBill`, `QrPayload`, `EsrInfoBlocks`, `EsrInfoBlock` and
  `EsrLayout` carry the bill's data, payload, printed blocks and geometry.
- `TCPDF\Layout\AddressBoxFormat` and `AddressBoxRenderer` behind the address-box helpers.
- `TCPDF::drawCornerRect()` and `TCPDF::measureTextWidth()` as drawing primitives.
- `AddressBoxOptions::fromLegacyArray()` for the legacy `?array $pp` / `bool $debug` pair.
- `TCPDF::setEsrOuterBorder()` widens the QR-bill's print border for printers whose
  non-printable edge would cut the receipt off (5–15 mm, default 5).
- `docs/04-qr-bill-geometry.md` tabulates every coordinate the renderer places, with the
  Style Guide page each one comes from.

### Deprecated

- The combined address type (`EsrMode::MODE_K`, `Address::combined()`): the standard
  removed it on 21 November 2025. Use `MODE_S` with `Address::structured()`.

### Changed

- The package installs from PHP 8.2 instead of 8.4. Typed class constants (8.3) and
  `new Foo()->bar()` (8.4) are parse errors there and have been removed; Rector now
  targets 8.2 so it stops reintroducing them, and PHPStan checks against the whole
  supported range.
- `phpunit/phpunit` accepts `^11.0` as well, which is the newest line that still runs on
  PHP 8.2. CI covers 8.2 through 8.5.
- The DTO API is the direct path now, not an adapter over the positional one.
- The payment part uses the recommended 10/8 pt instead of 9/7 pt.
- The outer print border is the prescribed 5 mm, not 7 mm, so the content columns are the
  52 mm and 87 mm the dimensioned drawing states. Use `setEsrOuterBorder()` to widen it.
- Both party names are trimmed; only the payer's was before.

### Fixed

- The information blocks are drawn line by line instead of as an HTML cell, which removes
  about 14 mm of spacing and makes the headings bold as the standard requires.
- The amount sat 5.08 mm below its label, where the reference has them one line apart.
- The amount values and the “Zahlbar durch” fill-in fields were set with the tighter
  advance an information block uses, leaving them 0.6–2.3 mm too close to their labels.
- The reference element is left empty when the reference type is `NON`.
- Over-long fields are cut to the permitted 70/16/35 characters, not three fewer.
- `measureHtmlHeight()` appended a blank page on every call, so an open bill came out as
  three pages instead of one.
- The receipt measured the payment block when placing its fill-in box, putting it up to
  15 mm too low.
- `addAddressBoxC65()` outlined the padded inner box in debug mode instead of the window.
- The corner marks of the fill-in fields were 3 × 2 mm at 0.27 mm; the Style Guide states
  3 × 3 mm at 0.75 pt.
- The payment part's “Betrag” label and amount sat 4–6 mm left of their column; both are
  now at the 89 mm the Style Guide's mock-ups show.
- Without an amount, the “Betrag” label moves next to “Währung” (17.3 / 81.7 mm) instead
  of heading an empty column, as the Style Guide's amountless example shows.
- The corner-marked amount fields sat 4 mm below the label row in both parts; the receipt's
  starts level with that row and the payment part's a line lower, beside “CHF”.
- The title area is the prescribed 7 mm, not 5, so the information columns, the QR code and
  the amount row sit on the grid the dimensioned drawing gives them instead of 2 mm high.
- The amount sections are the prescribed 14 mm (receipt) and 22 mm (payment part) instead
  of a single 19 mm that matched neither.
- Without a payer, the heading now reads “Zahlbar durch (Name/Adresse)” as the Style Guide
  requires, not “Zahlbar durch”.

### Removed

- The private `PDFHelper::getQrDataK()` and the unreachable sender-line branch in
  `fillRectWithAddressBox()`. `getQrDataS()` is unchanged.

## [8.1.0] - 2026-07-31

First release of `jonasarts/tcpdf2-bundle`. The rendering engine moves from the
deprecated `tecnickcom/tcpdf` to its modern successor `tecnickcom/tc-lib-pdf`.

### Changed

- **The engine is now `tecnickcom/tc-lib-pdf` `^8.67`.** `TCPDF` extends
  `Com\Tecnick\Pdf\Tcpdf` instead of `\TCPDF`; `tecnickcom/tcpdf` is gone.
- **The legacy drawing API is gone.** `Cell()`, `MultiCell()`, `SetFont()`, `SetXY()`,
  `Write()`, `Output()`, `writeHTMLCell()`, `write2DBarcode()` and the rest of the
  TCPDF 6 surface no longer exist — there is no cursor, everything is positioned
  absolutely. See `docs/02-basic-usage.md` for the replacements.
- `registerHeader()` / `registerFooter()` closures now run from `defaultPageContent()`.
  They receive the page id, may return a PDF content string, and a `static` closure is
  invoked unbound instead of failing.
- `getPageWidth()` / `getPageHeight()` return the document unit (mm) in every form; the
  legacy `getPageWidth($page)` returned points.
- `getTextColor()` was replaced by `setTextColor(string $color)`, which takes any
  `tc-lib-color` notation. `getFont()` reports the selected font.
- `PDFHelper::addDefaultFonts()` selects the faces rather than calling `AddFont()`, which
  has no counterpart — fonts are resolved when selected.

### Added

- Drawing primitives on `TCPDF`: `drawText()`, `drawMultiCell()`, `drawLine()`,
  `drawRect()`, `drawImage()`, `drawQrCode()`, `measureHtmlHeight()`, `getNumPages()`,
  and `assetsPath()` / `fontsPath()` / `imagesPath()`.
- The four Helvetica metrics (~48 KB) ship in `src/Resources/assets/fonts/` and
  `K_PATH_FONTS` is pointed at them. Upstream generates fonts through a `make fonts` build
  step that `composer install` never runs, which would leave the bundle broken out of the
  box. Defining the constant beforehand still wins.
- The constructor takes extra trusted directories for the engine's file sandbox, which
  otherwise rejects local images outside its own tree — including this bundle's.
- The constructor validates the page format and orientation.
- Landscape coverage, font-across-page-break and header/footer-per-page tests; the unit
  suite grew from 60 to 73 tests.

### Fixed

- Selecting a font mid-page had no effect: the engine only writes the `Tf` operator when
  a page starts, so text silently kept the previously selected font.
- The QR-bill receipt no longer calls `setHtmlVSpace()`. Its values were tuned for the
  legacy engine; tc-lib-pdf reads them differently and they *added* ~6 mm, pushing the
  address block into the amount row. The engine defaults restore the original spacing.

## [8.0.1-legacy]

The entries below document `jonasarts/tcpdf-bundle`, from which this package was forked.
They are kept for provenance; those versions were never released under this name.

### Changed

- Renamed the package from `jonasarts/tcpdf-bundle` to `jonasarts/tcpdf2-bundle`.
  Following the house convention (`registry2-bundle`, `pagination2-bundle`), only
  the package name carries the `2`; the PHP namespace remains
  `jonasarts\Bundle\TCPDFBundle\` and the bundle class remains `TCPDFBundle`.
  The two packages conflict and cannot be installed side by side.

### Notes

- This package is the migration target for
  [`tecnickcom/tc-lib-pdf`](https://github.com/tecnickcom/tc-lib-pdf) `^8`, the
  modern successor of TCPDF (`tecnickcom/tcpdf` is deprecated upstream:
  *"Deprecated legacy PDF engine for PHP. Use instead tecnickcom/tc-lib-pdf."*).
  `jonasarts/tcpdf-bundle` stays on the legacy `tecnickcom/tcpdf` 6.x engine.
- The migration has **not** been performed yet; `require` still points at
  `tecnickcom/tcpdf`. `tc-lib-pdf` is not a drop-in replacement, so it will land
  as one deliberate major release.

## [8.0.1] - 2026-06-28

### Fixed

- CI: the `composer normalize` gate now uses a project-local
  `ergebnis/composer-normalize`; the php-cs-fixer and Rector configs point at the
  lowercase `tests/` directory (case-sensitive on Linux).

## [8.0.0] - 2026-06-28

Modernization for Symfony 8.1 / PHP 8.4.

### Added

- Typed DTO API (additive, backward compatible): `TCPDF\Dto\Address`,
  `TCPDF\Dto\EsrPayment`, `TCPDF\Dto\AddressBoxOptions` value objects.
- `PDFHelper::addEsrPayment()` and `PDFHelper::addAddressBox()`;
  `TCPDF::addEsrPaymentFooter()` and `TCPDF::addEsrPaymentPage()`. These are thin
  adapters over the existing positional methods, which are unchanged.
- Full unit + integration test suite (PHPUnit 12/13, attributes). PHPStan, Rector
  and PHP-CS-Fixer configs + composer scripts; GitHub Actions CI.

### Changed

- Requires PHP 8.4 and Symfony `^7.0 || ^8.0` (`symfony/config`,
  `symfony/dependency-injection`, `symfony/http-kernel`, `symfony/yaml`).
- Bundle migrated to a single-class `AbstractBundle`; the `DependencyInjection/`
  `TCPDFExtension` and empty `Configuration` classes were removed. The config
  alias stays `tcpdf`. The `TCPDF` service remains public/injectable.
- **Exception types:** invalid input (bad ESR mode, non-ISO-3166 country code,
  wrong reference/customer-id sizes) now throws `InvalidArgumentException` instead
  of `RuntimeException`, in `PDFHelper::addQrCodeEsr*` and
  `BankingUtils::generateESRReferenceNumber()`. Update any
  `catch (RuntimeException)`.
- **`getQrDataS` trailing space:** the S-mode payload previously appended a stray
  space after the `subject` line; this was normalized away to match the K-mode
  output and the QR-bill spec (free-text field, no semantic effect).

### Removed

- `dump()` and dead debug code from `PDFHelper::addQrCodeEsr()`; the clone-based
  HTML height measurement is encapsulated in a side-effect-free helper.
- **Stray debug rectangles:** the empty-sender path previously drew two extra
  rectangles into the output unconditionally; these are gone. The intended corner
  marks (`drawCornerRect`) remain.

### Fixed

- QR-bill image assets (`schere.png`, `ch-kreuz.png`) now resolve from inside the
  bundle (`src/Resources/assets/images/`) instead of a fragile `../../../../../`
  path; the resolver throws if an asset is missing. The `$asset_schere` /
  `$asset_kreuz` caller overrides still work.

### Security

- Dynamic values printed into the QR-bill (names, addresses, reference, subject)
  are now HTML-escaped before `writeHTMLCell()`. The SPC QR payload itself is
  unchanged (never HTML-escaped).

## [7.0.2]

- Updates for PHP 8.3 compatibility.
- Code quality improvements in `TCPDF` and `PDFHelper`.

## [7.0.0]

- Requires PHP 8.2.
- Updated for the Symfony 7 branch.

## [6.4.10]

- Added `PDFHelper` methods.
- Renamed `fillWithAddressBox()` to `fillRectWithAddressBox()`.

## [6.4.0]

- Updated to TCPDF 6.7.*.
- Updated for the Symfony 6.4 branch; prepared for future Symfony 7.
- Added some minor tests.

## [6.3.0]

- Requires PHP 8.1.
- Updated for the Symfony 6.3 branch.

## [6.0.4]

- Renamed files from `.yml` to `.yaml`.

## [6.0.0]

- Updated to TCPDF 6.4.*.
- Update for PHP 8.* compatibility.
- Update for Symfony 5.* compatibility.
- Test release for Symfony 6.x (not ready for production).

## [4.0.4]

- Maintenance release, no changes.

## [4.0.1]

- Updated to TCPDF 6.2.17.

## [4.0.0]

- Release for Symfony 4.x.

## [3.0.0]

- Release for PHP 7.0 — same code base as 4.0.4.

## [1.1.0]

- Release for Symfony 3.x.

## [1.0.2]

- Updated to TCPDF 6.2.11.

## [1.0.1]

- Updated to TCPDF 6.0.062.
