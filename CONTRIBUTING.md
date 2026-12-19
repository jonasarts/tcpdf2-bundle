# Contributing

This bundle follows the shared jonasarts package conventions. The **gold standard**
lives in one place, the `CONTRIBUTING.md` of
[registry2-bundle](https://github.com/jonasarts/registry2-bundle/blob/main/CONTRIBUTING.md#gold-standard-all-active-bundles),
and `registry2-bundle/tools/drift-lint.sh` checks every package against it. This file
lists only what is specific to this bundle and where it deviates.

This file and `CLAUDE.md` are `export-ignore`d — they live in the repository, not in the
Composer dist.

## Requirements

- PHP 8.3+ with the `ctype` and `mbstring` extensions (and `gd` for the tests that
  render bills); the CI matrix runs 8.3, 8.4 and 8.5
- Composer 2

No external services are needed for the test suites.

## Local workflow

```bash
composer install
composer hooks                  # once per clone: activate .githooks/pre-commit
composer cs-check               # PHP-CS-Fixer (report)
composer rector-check           # Rector (report)
composer phpstan                # PHPStan
composer test                   # unit suite
composer test-integration       # integration suite (boots a test kernel)
```

Apply all autofixes with `composer fix` (Rector, then PHP-CS-Fixer; or
individually with `composer rector` / `composer cs`), review them with
`git diff`, and run `composer check` before committing. CI only reports — it
never pushes fixes back. The pre-commit hook (`.githooks/pre-commit`) blocks
commits that fail `cs-check`, `rector-check` or `phpstan`. Always run
`composer normalize` after editing `composer.json`. Details: [docs/test.md](docs/test.md).

## Specific to this bundle

- **Package name**: `jonasarts/tcpdf2-bundle`, the successor of `jonasarts/tcpdf-bundle`
  on the `tecnickcom/tc-lib-pdf` engine. Only the package name carries the `2`: the
  namespace stays `jonasarts\Bundle\TCPDFBundle\`, so the two packages conflict.
  `UPGRADE-8.0.md` is the migration path from `tcpdf-bundle` and between the 8.x
  minors, `UPGRADE-9.0.md` the one from 8.x to 9.0.
- **composer.json**: `require` lists `php`, `ext-ctype`, `ext-mbstring`,
  `jonasarts/swiss-qr-bill`, `tecnickcom/tc-lib-pdf` and the `symfony/*` runtime
  components. The QR-bill rules live in `jonasarts/swiss-qr-bill`; never add them here.
- **Config**: `config/services.php` registers the public `TCPDF` service. The bundle
  keeps the config alias `tcpdf` and the package root as its path. The fonts and the
  QR-bill images stay in `src/Resources/assets/` (resolved by `TCPDF::assetsPath()`).
- **Finality**: `TCPDF\TCPDF` is a documented extension point (docs/02-basic-usage.md,
  "Extending the service") and is never made final. Every other concrete class is
  `final` (`Types\Rect` since 9.0).
- **Errors**: exceptions of `jonasarts/swiss-qr-bill` and of the engine pass through
  unwrapped; PHPStan checks `TCPDFException` and `SwissQrBillException`.
- **CI**: the unit suite runs lowest dependencies on every PHP version (it loads no
  Symfony code); the integration suite only on PHP 8.3 (old contracts and components
  raise PHP 8.4 deprecations in `vendor/`). A CI step checks that the QR-bill images are
  committed and non-empty. `/tools` (the demo renderer) is covered by `cs-check` and
  `rector-check` like `src` and `tests`.

## QR-bill assets

The QR-bill renderer resolves `src/Resources/assets/images/schere.png` and
`ch-kreuz.png`. **These binary assets must be committed** so they ship in the
dist (they are *not* `export-ignore`d). The CI checks that both are committed
and non-empty, and fails otherwise - `EsrRenderingTest` embeds them in real
documents, and a placeholder would only hide a broken dist.

## Looking at a rendered bill

The test suite asserts millimetres; to actually see a QR-bill, render the demo:

```bash
php tools/make-demo-bill.php            # ~/Downloads/qr-rechnung-test.pdf
php tools/make-demo-bill.php out.pdf    # or wherever
```

Three pages: a complete invoice with address box and franking row, an open bill
whose corner-marked fill-in fields show, and a bill carrying a Creditor
Reference (SCOR). Hold the first against a C5 window envelope and the layout
against the [Style Guide](https://www.six-group.com/dam/download/banking-services/standardization/qr-bill/style-guide-qr-bill-de.pdf),
whose mock-ups are drawn 1:1 — distances can be measured off them directly.

### Every variant at once

A demo route renders every variant of the QR-bill into one PDF, one payment part per
page, each headed with its variant:

```bash
php -S 127.0.0.1:8000 tools/qr-bill-demo.php
```

Then open <http://127.0.0.1:8000/qr-bill-demo> (`/` redirects there). The matrix is
address type S/K x CHF/EUR x reference QRR/SCOR/NON x with/without amount x
with/without debtor: 48 combinations, of which 40 are rendered after a summary page
that lists them with their page numbers. Skipped, and listed on the summary page with
the reason `jonasarts/swiss-qr-bill` gives: the 8 QR references in EUR (IG 2.4 permits a
QR reference only with CHF). The address type K is no longer permitted (IG 2.3) and the
bundle renders only strict bills; the demo builds the K bills in the library's
deprecated lenient mode, hands them to `EsrBillRenderer::render()` and marks every K
page with a "K - DEPRECATED / NICHT VERWENDEN" watermark.

The route lives in the test kernel (`tests/Support/Demo/QrBillDemoKernel`), never in
`src/`; `tests/Integration/QrBillDemoTest` calls it and counts the pages.

`/tools` is `export-ignore`d and is covered by `cs-check` and `rector-check`
like `src` and `tests`.

## Releasing

As in the gold standard: move the `CHANGELOG.md` `Unreleased` section to the new
version, make sure CI is green (including the backward-compatibility job) and the
QR-bill assets are committed, then create and push the annotated tag (no GitHub
release): `git tag -a vX.Y.Z -m "Release X.Y.Z" <commit> && git push origin vX.Y.Z`.
Spot-check `composer archive` — the QR-bill assets are present, but no `tests/`,
`docs/`, CI/tooling configs, `CONTRIBUTING.md` or `CLAUDE.md`.
