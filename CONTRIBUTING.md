# Contributing

This bundle follows the shared jonasarts Symfony-bundle conventions.
**`registry2-bundle` is the canonical template**; this bundle is kept aligned
with it and checked by `registry2-bundle/tools/drift-lint.sh`.

This file and `CLAUDE.md` are `export-ignore`d — they live in the repository, not
in the Composer dist.

## Requirements

- PHP 8.2+ with the `ctype` and `mbstring` extensions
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
`composer normalize` after editing `composer.json`.

## Gold standard

- **composer.json**: no `version` field; `type: "symfony-bundle"`,
  `minimum-stability: "stable"`, `prefer-stable: true`,
  `config.sort-packages: true`. `require` lists `php`, `ext-ctype`,
  `ext-mbstring`, `tecnickcom/tcpdf` and the `symfony/*` runtime components at
  `^7.0 || ^8.0`. `symfony/yaml` is a **runtime** dependency (the bundle imports
  `Resources/config/services.yaml`). Dev tooling pinned: PHPUnit
  `^12.0 || ^13.0`, php-cs-fixer `^3.95`, phpstan `^2.0`, rector `^2.0`.
  Field order/format is owned by `composer normalize`; the bundle must pass
  `composer validate --strict` and `composer normalize --dry-run`.
- **Layout**: tests in `tests/` (lowercase); PHPUnit config `phpunit.dist.xml`;
  test suites `unit` (`tests/Unit`) and `integration` (`tests/Integration`).
- **Scripts**: `cs`, `cs-check`, `rector`, `rector-check`, `phpstan`,
  `test` (= `phpunit --testsuite unit`), `test-integration`; additionally (local
  to this bundle) `fix`, `check` and `hooks`.
- **Docs**: `docs/index.md`, `01-install.md`, `02-basic-usage.md`,
  `03-layout-helpers.md`, `docs/test.md`; changelog is the root `CHANGELOG.md`
  (Keep a Changelog + SemVer).
- **Dist hygiene**: dev/test/doc/CI/tooling files are kept out of the dist via
  `.gitattributes export-ignore`. `composer.lock` is git-ignored.

## QR-bill assets

The QR-bill renderer resolves `src/Resources/assets/images/schere.png` and
`ch-kreuz.png`. **These binary assets must be committed** so they ship in the
dist (they are *not* `export-ignore`d). If a checkout lacks them, the CI creates
empty placeholders so the asset resolver does not throw (the tests never render
them).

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

`/tools` is `export-ignore`d and is covered by `cs-check` and `rector-check`
like `src` and `tests`.

## CI gates

`.github/workflows/ci.yml` enforces on every push/PR: `composer validate
--strict`, `composer normalize --dry-run`, `cs-check`, `rector-check`,
`phpstan`, `composer-require-checker`, `composer-unused`, `composer audit`, the
unit suite on a PHP 8.2-8.5 × highest/lowest matrix, and the integration suite
on PHP 8.2-8.5.

`composer-unused.php` ignores `symfony/yaml` — a real runtime dependency
(loader-imported `services.yaml`) the tool cannot detect.

## Releasing

1. Move the `CHANGELOG.md` `Unreleased` section to the new version.
2. Ensure CI is green and the QR-bill assets are committed.
3. For a new major, check backward compatibility and bump SemVer accordingly.
4. Create the annotated tag on the release commit and push it; Packagist syncs
   via webhook. No GitHub release is created — the tag and `CHANGELOG.md` are
   the release record:
   `git tag -a vX.Y.Z -m "Release X.Y.Z" <commit> && git push origin vX.Y.Z`
5. Spot-check `composer archive` — the QR-bill assets are present, but no
   `tests/`, `docs/`, CI/tooling configs, `CONTRIBUTING.md` or `CLAUDE.md`.
