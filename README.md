# tcpdf2-bundle

Simplified access to the TCPDF PHP class for the Symfony framework, with helpers
for the Swiss QR-bill. The QR-bill rules come from the engine-free library
[jonasarts/swiss-qr-bill](https://github.com/jonasarts/swiss-qr-bill); this bundle
draws the bill.

Successor to [jonasarts/tcpdf-bundle](https://github.com/jonasarts/tcpdf-bundle),
which stays on the legacy `tecnickcom/tcpdf` 6.x engine. This bundle is the
migration target for [`tecnickcom/tc-lib-pdf`](https://github.com/tecnickcom/tc-lib-pdf),
the modern successor of TCPDF. The PHP namespace is unchanged
(`jonasarts\Bundle\TCPDFBundle\`), so the two packages cannot be installed
side by side. Coming from `tcpdf-bundle`? See [UPGRADE-8.0.md](UPGRADE-8.0.md); from 8.x, see
[UPGRADE-9.0.md](UPGRADE-9.0.md).

[![Latest Stable Version](https://poser.pugx.org/jonasarts/tcpdf2-bundle/v)](https://packagist.org/packages/jonasarts/tcpdf2-bundle)
[![Total Downloads](https://poser.pugx.org/jonasarts/tcpdf2-bundle/downloads)](https://packagist.org/packages/jonasarts/tcpdf2-bundle)
[![License](https://poser.pugx.org/jonasarts/tcpdf2-bundle/license)](https://packagist.org/packages/jonasarts/tcpdf2-bundle)
[![CI](https://github.com/jonasarts/tcpdf2-bundle/actions/workflows/ci.yml/badge.svg)](https://github.com/jonasarts/tcpdf2-bundle/actions/workflows/ci.yml)

Requires PHP 8.3 and Symfony `^7.4 || ^8.0`.

## Installation

All installation instructions are in the [documentation](docs/index.md).

## Documentation

* [Documentation index](docs/index.md)
* [Upgrading from 8.x to 9.0](UPGRADE-9.0.md)
* [Upgrading within 8.x and from tcpdf-bundle](UPGRADE-8.0.md)
* [Layout helpers & DTOs](docs/03-layout-helpers.md)
* [Change log](CHANGELOG.md)

## License

This bundle is released under the MIT license. See [LICENSE](LICENSE).

The underlying TCPDF library ([tecnickcom/tcpdf](https://packagist.org/packages/tecnickcom/tcpdf),
[tcpdf.org](https://tcpdf.org)) is licensed under the GNU LGPL v3 and is pulled
in as a Composer dependency.
