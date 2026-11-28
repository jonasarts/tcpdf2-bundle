Testing the bundle
==================

This bundle ships a real test suite plus the usual static-analysis and
code-style tooling. All commands are exposed as Composer scripts, mirroring the
other jonasarts bundles.

## Requirements

- PHP 8.2+
- Composer

No external services are needed.

## Install the dev dependencies

From the bundle root:

```bash
composer install
```

This pulls in PHPUnit, PHPStan, Rector and PHP-CS-Fixer (see `require-dev`).

## Composer scripts

| Command | What it runs |
|---------|--------------|
| `composer test` | PHPUnit – **unit** suite (default suite) |
| `composer test-integration` | PHPUnit – **integration** suite |
| `composer phpstan` | Static analysis (`phpstan.dist.neon`) |
| `composer cs-check` | PHP-CS-Fixer dry-run (report only) |
| `composer cs` | PHP-CS-Fixer – apply fixes |
| `composer rector-check` | Rector dry-run (report only) |
| `composer rector` | Rector – apply changes |
| `composer fix` | Rector, then PHP-CS-Fixer – apply all cleanups |
| `composer check` | All local gates, report only (validate, normalize, cs, rector, phpstan, both suites, audit) |
| `composer hooks` | Activate the repository's git hooks (`.githooks/`) |

CI only *reports* (dry-runs); it never pushes fixes back. Cleanups are applied
and reviewed locally:

```bash
composer fix      # Rector + PHP-CS-Fixer
git diff          # review the cleanups
composer check    # full local check before committing / tagging
```

`composer-require-checker check` and `composer-unused` are global tools and are
run separately (CI runs them too).

### Pre-commit hook

`.githooks/pre-commit` runs `cs-check`, `rector-check` and `phpstan` when a
commit touches PHP files, `composer.json` or `phpstan.dist.neon`, and aborts the
commit if anything needs cleaning. It never changes files itself: run
`composer fix`, review with `git diff`, stage and commit again. Activate it once
per clone with `composer hooks` (`git config core.hooksPath .githooks`). The
checks run against the working tree, not only the staged content.

## Test suites

The suites are defined in `phpunit.dist.xml`.

### unit — `tests/Unit/`

Pure unit tests; no Symfony kernel is booted. They cover the PDF helper and the
Swiss QR-bill logic:

- `TCPDFTest` — the `TCPDF` / `PDFHelper` drawing behaviour, exercised via
  `tests/Support/RecordingTCPDF` (a recording double that captures the drawing
  calls).
- `AddressBoxTest` / `HeaderFooterTest` — layout helpers, their millimetre coordinates
  and the debug frame.
- `EsrPartyTest` — field limits, name trimming and the per-mode QR-bill address lines.
- `ReferenceTypeTest` — the three reference types (QRR / SCOR / NON), the account each
  one selects and how each is printed.
- `BankingUtilsTest` — ESR reference-number generation and validation.
- `QrPayloadTest` — the SPC QR payload (K-/S-mode), escaping and edge cases.
- `EsrLayoutTest` — a golden-file regression on the whole QR-bill layout, recorded
  through `tests/Support/TracingTCPDF` (see below).
- `EsrRenderingTest` — renders complete bills through the real engine. The golden test
  stubs the barcode, images and HTML renderer, so it would stay green even if none of them
  worked; this one actually produces a PDF.
- `EsrEntryPointsTest` — page-break behaviour of the footer/page variants and the
  validation contracts (mode, country codes, missing assets).
- `DrawingPrimitivesTest` — the primitives on `TCPDF`, the debug grid, the default fonts
  and the document-level address-box wrappers.
- `DtoTest` / `EnumTest` / `RectTest` / `PaperFormatTest` — the typed DTO API,
  enums, geometry and paper-format value objects.

Run only the unit suite:

```bash
composer test
# or
vendor/bin/phpunit --testsuite unit
```

### Golden files for the QR-bill layout

`PDFHelper::addQrCodeEsr()` draws the payment part and receipt in one long routine, and
every millimetre of it is a contract with the QR-bill standard. `EsrLayoutTest` therefore
freezes the complete, ordered sequence of drawing calls plus the printed HTML in
`tests/fixtures/esr_layout_*.txt`, recorded by the `TracingTCPDF` double.

Five scenarios cover both address modes, both amount states, a present and an absent
reference, a named vs. an empty payer, and a named payer without an address.

After an *intentional* layout change, regenerate and review the diff:

```bash
UPDATE_ESR_GOLDEN=1 vendor/bin/phpunit --testsuite unit --filter EsrLayoutTest
git diff tests/fixtures
```

Never run it just to make the test pass — the diff is the review.

The golden files record *which* calls happen with *which* arguments, not what they
produce: `TracingTCPDF` stubs `drawQrCode()`, `drawImage()`, `addHTMLCell()` and
`measureHtmlHeight()`. `EsrRenderingTest` covers the other half by rendering real
documents. Both are needed; neither replaces the other.

### integration — `tests/Integration/`

`TCPDFBundleTest` boots a minimal `tests/TestKernel.php` (FrameworkBundle + this
bundle) and asserts that the bundle registers and that the `TCPDF` service is
wired and injectable.

Run only the integration suite:

```bash
composer test-integration
# or
vendor/bin/phpunit --testsuite integration
```

The `TestKernel` writes its cache/logs to the system temp directory, so no
project-level `var/` is required.

## Running a single test

```bash
vendor/bin/phpunit --testsuite unit --filter testGeneratesEsrReference
```

## Coverage

Coverage needs Xdebug or PCOV. With one of them enabled:

```bash
rm -rf "$(php -r 'echo sys_get_temp_dir();')/tcpdf2-bundle"
XDEBUG_MODE=coverage vendor/bin/phpunit --testsuite unit,integration --coverage-text
```

Name both suites: `phpunit.dist.xml` defaults to `unit` alone, and the bundle
class is only exercised by the integration suite. Clear the kernel cache first -
a container compiled by an earlier run is reused, so the bundle's wiring code
does not run again and reads as uncovered. The same applies to a second checkout
or another dependency set on the same machine: they share that cache directory,
and a container compiled against different Symfony versions fails to boot.

The covered sources are restricted to `src/` (see the `<source>` block in
`phpunit.dist.xml`).

## Continuous integration

`.github/workflows/ci.yml` runs the quality gates (PHPStan, `composer
rector-check`, `composer cs-check` and the composer checks) on PHP 8.4,
`composer test` on a PHP 8.2-8.5 × highest/lowest dependency matrix, and
`composer test-integration` on PHP 8.2-8.5. A green pipeline is the release
gate.

[Return to the index.](index.md)
