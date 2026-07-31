# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- **`SCOR` — the Creditor Reference (ISO 11649) — is now supported.** A reference starting
  with `RF` is recognised as one, encoded with the `SCOR` code, settled through the plain
  IBAN (the standard forbids a QR-IBAN here) and printed in blocks of four rather than the
  QR reference's blocks of five. `TCPDF\Enum\ReferenceType` carries the rules; no caller
  has to select the type, it follows from the reference.
- `TCPDF\Layout\AddressBoxFormat` and `AddressBoxRenderer`. The enum carries each
  format's millimetre area and whether it is an envelope window the bundle lays out or an
  area prescribed by a print service; the renderer does the placing. The five positional
  helpers are shims over it, and `AddressBoxOptions::fromLegacyArray()` converts their
  `?array $pp` / `bool $debug` pair.
- `TCPDF\Esr\EsrBillRenderer` is the rendering core, split into the receipt and the
  payment part. `PDFHelper::addQrCodeEsr()` is now a shim over it: it resolves the mode,
  applies its own country-code check and builds the value objects.
- `TCPDF::drawCornerRect()` — the corner marks framing a fill-in area, as a drawing
  primitive next to `drawRect()`. `PDFHelper::drawCornerRect()` forwards to it and stays.
- `TCPDF\Esr\EsrInfoBlocks` and `EsrInfoBlock` describe the information section as the
  labelled blocks it consists of. The receipt and the payment part showed the same content
  through ~85 lines of copy-paste; one definition now serves both.
- `TCPDF::measureTextWidth()` exposes the engine's text measurement, which is what lets
  the renderer break lines to an exact column width.
- `TCPDF\Esr\EsrParty`, `EsrBill` and `QrPayload` carry the QR-bill's data handling.
  `EsrParty` holds one party with its fields cut to the permitted lengths and resolves the
  address lines per mode; `EsrBill` normalises account, reference, amount and subject once;
  `QrPayload` builds the 34-line SPC payload for both address types from a single
  definition. `addQrCodeEsr()` no longer carries two dozen intermediate variables, and the
  mode S/K branching went from five places to one. The payload is byte-identical.
- `TCPDF\Esr\EsrLayout` collects the QR-bill's prescribed millimetre geometry and type
  sizes (page and part dimensions, the QR code and Swiss cross, the corner-marked fill-in
  fields, the column widths) as named constants. `addQrCodeEsr()` now reads as layout
  instead of as arithmetic such as `46 + 5 + 5` or `$r_w - $p - $leftBorder`. Purely a
  renaming of existing values — the rendered output is byte-identical.

### Deprecated

- **The combined address type (mode K).** The Swiss Implementation Guidelines 2.3, in
  force since 21 November 2025, removed the option for combined address fields; the
  structured address is now the only address type the standard defines. `EsrMode::MODE_K`,
  `Address::combined()` and the `$recipientAddress1/2` / `$senderAddress1/2` parameters
  still work and remain tested, but a bill rendered that way no longer conforms. Use
  `EsrMode::MODE_S` with `Address::structured()`. Removal is planned for the next major.
  Nothing emits a runtime deprecation — this sits on the rendering path of every bill.

### Changed

- **The DTO API is now the direct path, not an adapter.** `PDFHelper::addEsrPayment()` and
  `TCPDF::addEsrPaymentFooter()` / `addEsrPaymentPage()` build the value objects and call
  the renderer; they no longer unpack `Address` / `EsrPayment` into two dozen positional
  arguments only to have the country codes validated a second time. The positional API is
  unchanged, including its own weaker country-code check, which still accepts any
  two-character code where `Address` requires two letters. Both paths are asserted to
  draw identically.
- Both party names are now trimmed before use. Only the payer's name was trimmed before,
  so a creditor name with surrounding whitespace kept it — and lost that many characters
  to the field limit. A whitespace-only payer name now correctly counts as absent and
  yields the fill-in field.

### Fixed

- **The information blocks are drawn line by line instead of as an HTML cell.** The HTML
  renderer put about 19.6 pt between a heading and the values it labels, where the Style
  Guide's reference layout has them one line apart — the air belongs between blocks. The
  cost was roughly 14 mm per part, and it could not be styled away: a paragraph boundary
  costs that space regardless of the tag or of any margin declaration. The headings are
  also bold now, as chapter 3.4 requires; `<b>` and `font-weight` had no effect through
  the HTML path. Lines too wide for their column are broken to width.
- **The payment part now uses the 10/8 pt chapter 3.4 recommends** instead of 9/7 pt.
  Those sizes did not fit while the blocks were set as HTML; with the excess spacing gone
  a fully populated bill leaves room to spare. The receipt keeps the 8/6 pt the chapter
  prescribes outright.
- **The amount section set its value too far below its label.** "CHF" and the amount sat
  5.08 mm under the "Währung" / "Betrag" headings, where the reference layout in the
  QR-bill Style Guide has them as consecutive lines. The 5 mm belongs after a block, not
  between a label and its value. The amount rows now follow the same line advance as the
  information blocks, measured against the reference.
- **The reference line is now empty whenever the reference type is `NON`.** A reference of
  the literal string `"0"` counted as absent — correctly, it is not a valid reference — but
  was still written into the payload, which the standard forbids: "The element must not be
  filled in for the reference type NON" (Implementation Guidelines 2.3, 4.2.2, `Ref`).
- **Field truncation used three characters fewer than permitted.** `mb_strimwidth()`
  already counts the ellipsis against its width argument, and the code subtracted it a
  second time, so an over-long name was cut to 67 characters instead of the permitted 70
  (likewise 13 instead of 16, and 32 instead of 35). Values that already fit were never
  affected.
- **`measureHtmlHeight()` appended a blank page to the document on every call.** It probed
  on `clone $this`, but cloning is shallow, so the probe shared the document's page
  collection. Every bill without a payer name measures twice, and therefore came out as a
  three-page document instead of one. The measurement now runs on a separate document that
  mirrors format, orientation, unit, allowed paths and the selected font.
- The QR-bill receipt measured the **payment** block to decide where to place the
  "payable by" fill-in box, so on a bill without a payer name the corner-marked box was
  drawn too low — by ~15 mm once the bill also carried a reference and a subject. Each
  part now measures its own block.
- `PDFHelper::addAddressBoxC65()` drew the padded inner box as its debug frame, unlike the
  C5 helpers, which outline the envelope window. It now outlines the window as well
  (95 × 45 mm at 105/35). Debug output only; the address placement is unchanged.

### Removed

- The private `PDFHelper::getQrDataK()`. It became unreachable when the payload moved to
  `QrPayload` and was only ever called through reflection from the test suite, which now
  uses `QrPayload::build()` directly. The public `getQrDataS()` is unchanged.
- The unreachable sender-line branch in `fillRectWithAddressBox()` and its
  `COLOR_SENDER` constant. The `$sender` parameter was `null` at every call site, so no
  caller could ever reach it. The franking header's sender line
  (`AddressBoxOptions::$sender`) is a different feature and is unaffected.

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
