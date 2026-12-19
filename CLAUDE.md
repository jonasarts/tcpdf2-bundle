# CLAUDE.md — rules for AI changes to this bundle

This is a jonasarts Symfony bundle. **`registry2-bundle` is the canonical
template**; keep this bundle aligned (checked by `registry2-bundle/tools/drift-lint.sh`).
This file and `CONTRIBUTING.md` are `export-ignore`d.

This package is `jonasarts/tcpdf2-bundle`, the successor of
`jonasarts/tcpdf-bundle`. Per house convention (see `registry2-bundle`,
`pagination2-bundle`) only the **package name** carries the `2`; the PHP
namespace stays `jonasarts\Bundle\TCPDFBundle\` and the bundle class stays
`src/TCPDFBundle.php`. The two packages therefore conflict and must not be
installed side by side.

**Purpose of the fork:** `tecnickcom/tcpdf` is deprecated upstream in favour of
`tecnickcom/tc-lib-pdf` (^8, PHP >= 8.2). `tcpdf-bundle` stays on the legacy 6.x
engine; **this bundle carries the tc-lib-pdf one**. The migration landed in 8.1.0:
`TCPDF` extends `Com\Tecnick\Pdf\Tcpdf`, and the legacy surface is gone — no
`\TCPDF` base class, no `Header()`/`Footer()` overrides, no `Cell()`/`MultiCell()`,
no cursor. Consumers coming from `tcpdf-bundle` follow `UPGRADE-8.0.md`; keep it
accurate, it is the only migration path there is.

## Always

- After editing `composer.json`, run `composer normalize` and
  `composer validate --strict`. `composer normalize` owns field order/format.
- Keep `require` minimal and correct: `php`, `ext-ctype`, `ext-mbstring`,
  `jonasarts/swiss-qr-bill` (`^2.0.2`), `tecnickcom/tc-lib-pdf` and the `symfony/*`
  components used at runtime, at `^7.4 || ^8.0`. Services are configured in
  `config/services.php` (never YAML/XML).
- The QR-bill rules (payload, references, accounts, field limits, print forms) live
  in `jonasarts/swiss-qr-bill` since 8.6.0; the bundle keeps layout and drawing. 9.0
  removed the old wrappers (`Esr\QrPayload`, `Esr\EsrParty`, `Esr\EsrBill`,
  `Enum\EsrMode`, `Enum\ReferenceType`, `Utils\BankingUtils`). Never add QR-bill
  logic here; change the library instead. Only the strict mode exists since 9.0
  (`tcpdf.qr_bill.mode` accepts only `strict`; `PDFHelper::strictOnly()` rejects
  `Mode::LENIENT`).
- The QR-bill assets (`src/Resources/assets/images/schere.png`, `ch-kreuz.png`)
  must be committed and must NOT be `export-ignore`d — they ship in the dist and
  the asset resolver throws if they are missing.
- Before claiming done, all gates must pass: `composer validate --strict`,
  `composer normalize --dry-run`, `composer cs-check`, `composer rector-check`,
  `composer phpstan`, `composer test`, `composer test-integration`,
  `composer audit`, plus `composer-require-checker check` and `composer-unused`.

## Never

- Never add a `version` field (Packagist uses the VCS tag).
- Never use `symfony/symfony`; depend on individual components.
- Never commit `composer.lock` (git-ignored; libraries don't ship a lock).
- Never rename the test dir away from lowercase `tests/`, or the config away from
  `phpunit.dist.xml`.
- Never delete user docs. Process docs (`MODERNIZATION.md`, `EXECUTION_PLAN.md`,
  `HANDOFF-*.md`, `handoffs/`, `docs/changes.md`) must not exist here.
- Never weaken a CI gate to make it pass; fix the cause.

## Conventions

- Tests: `tests/Unit`, `tests/Integration` (boots a test kernel) and
  `tests/Support` (kernels, doubles, helpers); the suites `unit` and
  `integration` select their directory. `composer test` = unit;
  `composer test-integration` = integration.
- The `TCPDF` service is `public: true` (BC: fetchable by id / injectable).
- Docs: `docs/index.md`, numbered topics (contiguous), `docs/test.md`; every
  heading in ATX (`#`). Upgrade guides are `UPGRADE-X.0.md` at the root
  (`UPGRADE-8.0.md` covers 8.x and the move from `tcpdf-bundle`, `UPGRADE-9.0.md`
  the move from 8.x).
  Changelog is the root `CHANGELOG.md` (Keep a Changelog + SemVer); top section is
  `Unreleased` until tagged; a planned major adds `Next release: X.0.0`.
- Every PHP file starts with the shared file header, kept by PHP-CS-Fixer's
  `header_comment`. Rector skips `RenameMethodRector` in `tests/`.
- New dev/test/doc artifacts must be added to `.gitattributes` as `export-ignore`.
- **PHP floor: 8.3**, as the template. PHPUnit `^12.0 || ^13.0`, Rector targets
  `php83` and PHPStan checks `phpVersion` 80300-80500 — no `new Foo()->bar()`
  without parentheses (8.4), in `src/`, `tests/` or the tool configs.
- A test kernel must override `getProjectDir()` (plus `getCacheDir()` /
  `getLogDir()`) to a `sys_get_temp_dir()` path, so nothing (e.g. FrameworkBundle's
  debug dump `config/reference.php`) is written into the bundle root. The path is
  unique per checkout, PHP version and dependency set
  (`sys_get_temp_dir().'/tcpdf2-bundle/'.hash('xxh128', root|PHP_VERSION|mtime(installed.json))`),
  so no checkout loads a container compiled by another.
- CI: GitHub Actions are pinned to commit SHAs (`uses: owner/action@<sha> # vX.Y.Z`),
  CI tools to exact versions, Composer included (`tools: composer:X.Y.Z`, never
  `composer:v2`; setup-php installs Composer in every job); Renovate keeps them
  current (`helpers:pinGitHubActionDigests` for actions, one regex
  `customManagers` entry per setup-php tool) with a 3-day `minimumReleaseAge`
  before auto-merge. Never switch back to floating tags.
- CI: unit tests on PHP 8.3–8.5 with highest and lowest dependencies;
  integration tests on 8.3–8.5 with highest and on 8.3 with lowest. The `bc` job
  (verbatim from registry2) checks backward compatibility against the latest
  `vX.Y.Z` tag; never silence a finding - restore compatibility or plan the
  major. `.editorconfig`, `.gitignore`, `renovate.json`, `.claude/settings.json`
  and `.githooks/pre-commit` are byte-identical to registry2's copies.
- CI: every `actions/checkout` step has `with: { persist-credentials: false }`
  (`composer update` runs third-party plugin code after the checkout; it must
  not find the `GITHUB_TOKEN` in `.git/config`).
- `SECURITY.md` (supported versions, reporting route) is user documentation:
  shipped in the dist, never `export-ignore`d.
- `phpunit.dist.xml` fails on warnings, deprecations and risky tests. Never relax
  that (e.g. `ignoreIndirectDeprecations` also hides deprecations of the bundle's
  own API); instead exclude a lowest-deps job only where the old dependencies are
  shown to raise deprecations inside `vendor/` only. The CI matrix states each
  exclusion and why.
- PHPStan runs on `level: max` over `src` and `tests`. Never add a baseline or
  lower the level; fix findings.
- Class finality: new classes are `final` unless built for extension (abstract
  bases, documented extension points). DTOs / value objects are `final readonly`.
  An existing non-final public class is never made `final` in a minor: mark it
  `@final since X.Y.0; extending this class is deprecated, it will be final in
  X+1.0.` plus what to use instead (Symfony's DebugClassLoader reports extensions as
  deprecations), and make it `final` in the next major. Give a service an
  interface (and a service alias) before it becomes final, so users can still mock
  it. Never enable Rector's `FinalizeClassesWithoutChildrenRector`: it finalizes
  public API without a deprecation period. Exempt: the bundle class and
  `TCPDF\TCPDF`, a **documented extension point** (docs/02-basic-usage.md,
  "Extending the service"; `ExtensionPointTest` runs the documented subclass) - it
  must never become final or `@final`, and its public/protected API is SemVer.
  The sweep in `tests/Unit/FinalityConventionTest.php` fails on any other concrete
  class that is neither final nor `@final`, and on an exception that is.
- Exceptions: the bundle throws only its own exceptions, all under one base
  interface (`Exception\TCPDFException extends Throwable`). Each concrete class is
  `final` and extends the SPL exception it replaces
  (`Exception\InvalidArgumentException extends \InvalidArgumentException`), so
  existing `catch` blocks keep working. `tests/Unit/ExceptionContractTest.php` sweeps
  every `throw new` in `src/`; never throw `\Exception` or a bare SPL exception.
  Exceptions of `jonasarts/swiss-qr-bill` (`InvalidQrBillException`, its
  `InvalidArgumentException`) and of the tc-lib-pdf engine pass through unwrapped:
  both are part of the public API (the library's types are in the method
  signatures; the engine is the parent class). Document the library's with
  `@throws` under the alias `SwissQrBillInvalidArgument`.
- Error surface: PHPStan checks `@throws` (`exceptions.check.missingCheckedExceptionInThrows`
  and `tooWideThrowType`, checked: `TCPDFException`, `SwissQrBillException`). Fix a
  finding by documenting the exception. Only a checked exception that cannot occur
  by construction gets a scoped `ignoreErrors` entry (identifier, message, path),
  with the reason as a comment; tests are exempt as a whole. drift-lint checks both
  flags. Check everything before the first side effect (a rejected QR-bill leaves
  the document as it was). Never swallow an error or fall back silently: where
  throwing would break BC in a minor, raise a silenced `E_USER_DEPRECATED`
  ("Since jonasarts/tcpdf2-bundle X.Y: ... will throw ... in X+1.0") and throw in
  the next major. Never map to HTTP.
- Public services (the `TCPDF` service) are tested against the real container
  (`self::$kernel->getContainer()`), not `self::getContainer()`, which also
  exposes private services.
- Local workflow: Composer scripts `fix` (Rector, then PHP-CS-Fixer), `check`
  (all local gates, report only) and `hooks` (`git config core.hooksPath
  .githooks`), plus the versioned, executable `.githooks/pre-commit` (POSIX sh)
  that runs cs-check, rector-check and phpstan for staged PHP / composer.json /
  phpstan.dist.neon changes, never modifies files, and aborts with
  "composer fix → git diff → commit again". `.githooks` is export-ignored.

## Releasing

- Release tags are always `vX.Y.Z` (annotated). Never create a bare `X.Y.Z` tag.
- Before tagging, run `git fetch --tags origin` and check both the remote tags
  and the Packagist version list: Packagist treats `X.Y.Z` and `vX.Y.Z` as the
  same version, so an existing tag in either form means the version is taken.
- Published stable versions are immutable on Packagist. Never move or re-create
  a published tag on a different commit; new code always gets a new version.
- Before tagging, move the `Unreleased` changelog section to `## [X.Y.Z] - <date>`
  and start a new, empty `## [Unreleased]` above it (checked by drift-lint).
- A release is the pushed annotated tag only, with the message `Release X.Y.Z`
  (`git tag -a vX.Y.Z -m "Release X.Y.Z" <commit>`); Packagist syncs via webhook.
  No GitHub release is created (no `gh` CLI / API token).

## Drift

When changing a shared convention, update the registry2 template first, then this
bundle, and confirm with `registry2-bundle/tools/drift-lint.sh`.
