Setting up the bundle
=====================

## Install the bundle

Execute this console command in your project:

``` bash
composer require jonasarts/tcpdf2-bundle
```

## Enable the bundle

Composer enables the bundle for you in config/bundles.php

You can now use `jonasarts\Bundle\TCPDFBundle\TCPDF\TCPDF` class.

## Configuration

The bundle has one option, under the `tcpdf` key:

```yaml
# config/packages/tcpdf.yaml
tcpdf:
    qr_bill:
        # How strictly the QR-bill entry points check a bill: "strict" or "lenient".
        # "lenient" (the behaviour up to 8.5) is the default and deprecated; 9.0 removes it.
        mode: strict
```

See [Strict and lenient mode](03-layout-helpers.md#strict-and-lenient-mode).

## That's it

Check out the docs for information on how to use the bundle! [Return to the index.](index.md)

## Fonts

`tecnickcom/tc-lib-pdf` ships no font definitions — upstream they are generated into
`vendor/tecnickcom/tc-lib-pdf-font/target/fonts/` by a `make fonts` build step that a
plain `composer install` never runs.

This bundle avoids that: the four Helvetica metrics it needs (~48 KB) are bundled in
`src/Resources/assets/fonts/` and `K_PATH_FONTS` is pointed at them on first use. **No
build step and no configuration are required.**

To use a different font set, define the constant before the first PDF is built — the
bundle then leaves it alone. The directory also has to be declared as a trusted path,
because the engine reads font definitions through the same file sandbox as images:

```php
define('K_PATH_FONTS', '/path/to/your/fonts/');

$pdf = new TCPDF('P', 'mm', 'A4', ['/path/to/your/fonts']);
```

Without the second argument the first `setFont()` for such a family fails with
`unable to read file: …/yourfont.json`.

See `src/Resources/assets/fonts/README.md` for provenance and a licence-clean alternative.

### Subsetting

A Core font — all four bundled Helvetica faces are one — is supplied by the reader, so
nothing of it travels in the document. A font of your own is embedded, and by default it
is embedded whole. Pass `$subsetFonts` to reduce that to the glyphs the document actually
uses:

```php
$pdf = new TCPDF('P', 'mm', 'A4', ['/path/to/your/fonts'], subsetFonts: true);
```

A two-line A4 sheet set in DejaVu Sans Condensed measures 722 kB unsubsetted and 74 kB
subsetted. The flag is off by default, and it only applies to `TrueTypeUnicode` faces —
the engine ignores it for Core, Type1 and TrueType, where there is nothing to subset.
Pass it to the constructor; assigning the inherited property afterwards does nothing,
as the font stack is built before that.

## Loading local images

The engine reads local files only from an allowlist. The bundle's own asset directory,
the system temp directory and `vendor/tecnickcom/` are trusted by default. To load images
from elsewhere, pass the directories to the constructor:

```php
$pdf = new TCPDF('P', 'mm', 'A4', ['/var/www/shared/assets']);
```

Remote (HTTP) loading is disabled by default; that is deliberate, it is the main defence
against SSRF when rendering untrusted markup.
