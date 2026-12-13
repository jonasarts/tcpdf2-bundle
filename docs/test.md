# Testing the bundle

This bundle ships a real test suite plus the usual static-analysis and
code-style tooling. All commands are exposed as Composer scripts, mirroring the
other jonasarts bundles.

## Requirements

- PHP 8.3+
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
  calls), and the extra allowed paths: one that resolves reaches the engine's file
  sandbox, one that is empty or does not resolve raises a silenced deprecation, once.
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
- `EsrPlacementTest` — where the bill lands: swept over every format and orientation
  the document offers, through the footer, the page variant and the static helper; on a
  page that holds it, the bill is the A4-portrait bill moved with the bottom edge of the
  page, left-aligned; on a narrower page it raises a deprecation.
- `EsrEntryPointsTest` — page-break behaviour of the footer/page variants and the
  validation contracts (mode, country codes, assets that are missing, not images,
  outside the allowed paths or not importable), each rejected before a page is started
  or anything is drawn. The image fixtures are in `tests/fixtures/allowed/` (passed as
  an extra allowed path) and `tests/fixtures/not-allowed/`.
- `QrBillModeTest` — the strict QR-bill mode: one rejected bill per violation group
  through every entry point, chosen per call and per document, with nothing drawn and
  no page started; a valid bill drawn the same in both modes; the deprecation the
  lenient default raises.
- `DrawingPrimitivesTest` — the primitives on `TCPDF`, the debug grid, the default fonts
  and the document-level address-box wrappers.
- `DtoTest` / `EnumTest` / `RectTest` / `PaperFormatTest` — the typed DTO API,
  enums, geometry and paper-format value objects.
- `EsrLineBreakTest` / `EsrFitTest` — sweeps over every field length up to its maximum:
  lines are broken to their column without losing text, long values are set smaller and
  then shortened with "..." instead of running out of the information section, the type
  sizes stay within chapter 3.4, and no text is wider than its box or touches another,
  at every accepted outer border.
- `FontResolutionTest` — which standard Helvetica face each family/style pair selects
  in the PDF, including the legacy `helveticaB`.
- `FinalityConventionTest` — sweeps `src/`: every concrete class is final, marked
  `@final`, or a listed exception (and every listed exception still exists and is
  neither final nor `@final`).
- `ExceptionContractTest` — sweeps `src/`: every `throw` creates its exception in place
  (`throw new`), with a class that implements `Exception\TCPDFException`, and every
  exception class is final and extends the SPL exception of the same name.
- `ExtensionPointTest` — `TCPDF` is a documented extension point; the example subclass
  from [Using the bundle](02-basic-usage.md#extending-the-service)
  (`tests/Support/InvoicePdf.php`) renders its own content and the bundle's QR-bill.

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

`TCPDFBundleTest` boots a minimal `tests/Support/TestKernel.php` (FrameworkBundle + this
bundle) and asserts that the bundle registers and that the `TCPDF` service is
wired and injectable. `QrBillModeConfigurationTest` boots
`tests/Support/QrBillModeTestKernel.php`, which sets `tcpdf.qr_bill.mode` to the kernel's
environment name, and renders a PDF with a QR-bill through the service in either mode. The service is promised public, so that is checked against
the real container (`self::$kernel->getContainer()`): `self::getContainer()` is
the test container, which also exposes private services.

Run only the integration suite:

```bash
composer test-integration
# or
vendor/bin/phpunit --testsuite integration
```

The `TestKernel` writes its project, cache and log dirs below
`sys_get_temp_dir()/tcpdf2-bundle/<key>`, where `<key>` hashes the checkout path,
`PHP_VERSION` and the mtime of `vendor/composer/installed.json`. Nothing lands in
the bundle root, and no checkout, PHP version or dependency set loads a container
compiled by another (the compiled container is not invalidated when `vendor/`
changes).

## Strictness

`phpunit.dist.xml` sets `failOnWarning`, `failOnDeprecation` and `failOnRisky`:
a warning, a deprecation or a risky test fails the run. There is deliberately no
`ignoreIndirectDeprecations` - it would also hide deprecations of the bundle's
own API. Where old dependencies raise deprecations inside `vendor/`, the CI
matrix leaves that combination out instead (see below).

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
does not run again and reads as uncovered.

The covered sources are restricted to `src/` (see the `<source>` block in
`phpunit.dist.xml`).

## Continuous integration

`.github/workflows/ci.yml` runs:

| Job | PHP | Dependencies |
|-----|-----|--------------|
| Quality gates: validate, normalize, PHPStan (level `max`, `src/` and `tests/`), `rector-check`, `cs-check`, `composer-require-checker`, `composer-unused`, `composer audit` | 8.4 | highest |
| `composer test` (unit) | 8.3, 8.4, 8.5 | highest and lowest |
| `composer test-integration` | 8.3, 8.4, 8.5 | highest; lowest on 8.3 |
| Backward compatibility (`roave/backward-compatibility-check` against the latest release tag) | 8.4 | highest |

The integration suite boots Symfony, and some of its lowest dependencies
(`symfony/cache-contracts`, `browser-kit`, `string`, `event-dispatcher-contracts`)
predate PHP 8.4: there they raise deprecations inside `vendor/` - implicitly
nullable parameters - which the strict configuration rightly fails on. Measured
locally, all of them come from `vendor/symfony/*`, none from `src/` or `tests/`.
The unit suite loads no Symfony code and runs lowest everywhere. The backward
compatibility job fails on any break of the public API, unless `CHANGELOG.md`
announces the next major (`Next release: X.0.0`).

GitHub Actions are pinned to commit SHAs (the version in a trailing comment) and
the CI tools to exact versions; Renovate (`helpers:pinGitHubActionDigests`) keeps
the pins current and waits 3 days (`minimumReleaseAge`) before it auto-merges an
update. A green pipeline is the release gate.

[Return to the index.](index.md)
