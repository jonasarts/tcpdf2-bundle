<?php

declare(strict_types=1);

/*
 * This file is part of the jonasarts/tcpdf2-bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\TCPDFBundle\TCPDF;

use Exception;
use jonasarts\Bundle\TCPDFBundle\Exception\InvalidArgumentException;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\Address;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\AddressBoxOptions;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Dto\EsrPayment;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Esr\EsrBillRenderer;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Layout\AddressBoxFormat;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Layout\AddressBoxRenderer;
use jonasarts\Bundle\TCPDFBundle\TCPDF\Types\Rect;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException as SwissQrBillInvalidArgument;
use jonasarts\SwissQrBill\Exception\InvalidQrBillException;
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;

abstract class PDFHelper
{
    final public const FONT_LIGHT = 'helvetica';

    final public const FONT_REGULAR = 'helvetica';

    final public const FONT_MEDIUM = 'helvetica';

    final public const FONT_BOLD = 'helveticaB';

    /**
     * Stroke width of the corner marks framing the "fill in by hand" boxes: 0.75 pt, as
     * the QR-bill Style Guide prescribes. Mirrors the default of the drawing primitive,
     * which this signature has to name explicitly.
     */
    private const CORNER_RECT_LINE_WIDTH = 0.75 * 25.4 / 72;

    public static function addDebugGrid(TCPDF &$pdf): void
    {
        // debug grid
        $rect = new Rect(0, 0, 10, 10);

        while ($rect->x < $pdf->getPageWidth()) {
            $pdf->drawRect($rect->x, $rect->y, $rect->width, $rect->height);

            $rect->x += $rect->width;
        }

        // reset x
        $rect->x = 0;

        while ($rect->y < $pdf->getPageHeight()) {
            $pdf->drawRect($rect->x, $rect->y, $rect->width, $rect->height);

            $rect->y += $rect->height;
        }
    }

    /**
     * Pre-register the fonts this helper uses.
     *
     * The engine has no separate "add font" step any more - a font is resolved and registered
     * when it is selected. Selecting each one here keeps the call meaningful (it surfaces a
     * missing definition file up front instead of mid-render) and leaves the regular face
     * active, as before.
     */
    public static function addDefaultFonts(TCPDF $pdf): void
    {
        $pdf->setFont(self::FONT_BOLD, 'B', 10);
        $pdf->setFont(self::FONT_REGULAR, '', 10);
        $pdf->setFont(self::FONT_LIGHT, '', 10);
    }

    /**
     * Address box for letters (with CompanyHeader).
     *
     * for C5 couvert with window left
     *
     * @param array{pp?: string, sender?: string}|null $pp
     */
    public static function addAddressBoxC5(TCPDF $pdf, string $address, ?array $pp = null, bool $debug = false): void
    {
        AddressBoxRenderer::render($pdf, AddressBoxFormat::C5, $address, AddressBoxOptions::fromLegacyArray($pp, $debug));
    }

    /**
     * Adressbox for C5 Left - shifted for Pingen.
     */
    public static function addAddressBoxC5Left4Pingen(TCPDF $pdf, string $address, bool $debug = false): void
    {
        AddressBoxRenderer::render($pdf, AddressBoxFormat::C5_LEFT_PINGEN, $address, new AddressBoxOptions(debug: $debug));
    }

    /**
     * for C5 couvert with window right.
     *
     * @param array{pp?: string, sender?: string}|null $pp
     */
    public static function addAddressBoxC5Right(TCPDF $pdf, string $address, ?array $pp = null, bool $debug = false): void
    {
        AddressBoxRenderer::render($pdf, AddressBoxFormat::C5_RIGHT, $address, AddressBoxOptions::fromLegacyArray($pp, $debug));
    }

    /**
     * Adressbox for C5 Right - shifted for Pingen.
     */
    public static function addAddressBoxC5Right4Pingen(TCPDF $pdf, string $address, bool $debug = false): void
    {
        AddressBoxRenderer::render($pdf, AddressBoxFormat::C5_RIGHT_PINGEN, $address, new AddressBoxOptions(debug: $debug));
    }

    /**
     * Address box for delivery notes (with CompanyLogo).
     *
     * for C6/5 document pocket with window right
     *
     * @param array{pp?: string, sender?: string}|null $pp
     */
    public static function addAddressBoxC65(TCPDF $pdf, string $address, ?array $pp = null, bool $debug = false): void
    {
        AddressBoxRenderer::render($pdf, AddressBoxFormat::C65, $address, AddressBoxOptions::fromLegacyArray($pp, $debug));
    }

    /**
     * Draw only the four corners of a rectangle.
     *
     * The mark itself is a drawing primitive and now lives on the document as
     * {@see TCPDF::drawCornerRect()}; this forwards to it and stays for callers that
     * already use the helper.
     */
    public static function drawCornerRect(TCPDF $pdf, float $x, float $y, int $w, int $h, float $lineWidth = self::CORNER_RECT_LINE_WIDTH): void
    {
        $pdf->drawCornerRect($x, $y, $w, $h, $lineWidth);
    }

    /**
     * Render a Swiss QR-bill (ESR) payment part + receipt at the bottom of the page,
     * left-aligned. A page narrower than the bill's 210 mm is rejected.
     *
     * @param AddressType|string $mode       the address type: "S" ("K" is rejected by the standard)
     * @param Mode|null          $qrBillMode {@see Mode::STRICT}, or null for the
     *                                       document's mode
     *
     * @throws InvalidQrBillException     if the bill breaks a rule of the QR-bill standard
     * @throws InvalidArgumentException   if $mode is not "S"/"K", $qrBillMode is lenient, the page
     *                                    is narrower than the bill or an asset is missing or cannot be drawn
     * @throws SwissQrBillInvalidArgument if the amount is out of range
     */
    public static function addQrCodeEsr(
        TCPDF $pdf,
        AddressType|string $mode,
        string $recipientName,
        ?string $recipientAddress1,
        ?string $recipientAddress2,
        ?string $recipientStreet,
        ?string $recipientBuildingNumber,
        ?string $recipientPostalCode,
        ?string $recipientCity,
        string $recipientCountryCode,
        string $senderName,
        ?string $senderAddress1,
        ?string $senderAddress2,
        ?string $senderStreet,
        ?string $senderBuildingNumber,
        ?string $senderPostalCode,
        ?string $senderCity,
        string $senderCountryCode,
        string $qr_iban,
        string $iban,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        ?string $asset_schere = null,
        ?string $asset_kreuz = null,
        ?Mode $qrBillMode = null,
    ): void {
        $prepared = self::prepareQrCodeEsr(
            $mode,
            $recipientName,
            $recipientAddress1,
            $recipientAddress2,
            $recipientStreet,
            $recipientBuildingNumber,
            $recipientPostalCode,
            $recipientCity,
            $recipientCountryCode,
            $senderName,
            $senderAddress1,
            $senderAddress2,
            $senderStreet,
            $senderBuildingNumber,
            $senderPostalCode,
            $senderCity,
            $senderCountryCode,
            $qr_iban,
            $iban,
            $amount,
            $reference,
            $subject,
            $asset_schere,
            $asset_kreuz,
            $qrBillMode ?? $pdf->getQrBillMode(),
        );
        self::checkAssets($pdf, $prepared);

        EsrBillRenderer::render($pdf, ...$prepared);
    }

    /**
     * Build and check the bill {@see addQrCodeEsr()} draws, and resolve its assets - without
     * drawing anything.
     *
     * Everything that can reject the bill happens here or in {@see checkAssets()}, which needs
     * the document, so a caller that starts a page for it can do so afterwards and leave the
     * document untouched when the bill is rejected.
     *
     * Every value is taken as given and `jonasarts/swiss-qr-bill` checks all of them, the
     * country codes included, so that one {@see InvalidQrBillException} lists every violation.
     *
     * @internal
     *
     * @return array{bill: QrBill, scissorsAsset: string, crossAsset: string}
     *
     * @throws InvalidQrBillException     if the bill breaks a rule of the QR-bill standard
     * @throws InvalidArgumentException   if $mode is not "S"/"K", $qrBillMode is lenient or an
     *                                    asset is missing
     * @throws SwissQrBillInvalidArgument if the amount is out of range
     */
    public static function prepareQrCodeEsr(
        AddressType|string $mode,
        string $recipientName,
        ?string $recipientAddress1,
        ?string $recipientAddress2,
        ?string $recipientStreet,
        ?string $recipientBuildingNumber,
        ?string $recipientPostalCode,
        ?string $recipientCity,
        string $recipientCountryCode,
        string $senderName,
        ?string $senderAddress1,
        ?string $senderAddress2,
        ?string $senderStreet,
        ?string $senderBuildingNumber,
        ?string $senderPostalCode,
        ?string $senderCity,
        string $senderCountryCode,
        string $qr_iban,
        string $iban,
        ?int $amount,
        ?string $reference,
        ?string $subject,
        ?string $asset_schere = null,
        ?string $asset_kreuz = null,
        ?Mode $qrBillMode = null,
    ): array {
        $addressType = self::resolveMode($mode);
        $qrBillMode = self::strictOnly($qrBillMode ?? Mode::STRICT);

        $bill = QrBill::create(
            $addressType,
            self::party($recipientName, $recipientAddress1, $recipientAddress2, $recipientStreet, $recipientBuildingNumber, $recipientPostalCode, $recipientCity, $recipientCountryCode),
            self::party($senderName, $senderAddress1, $senderAddress2, $senderStreet, $senderBuildingNumber, $senderPostalCode, $senderCity, $senderCountryCode),
            $qr_iban,
            $iban,
            $amount,
            $reference,
            $subject,
            $qrBillMode,
        );

        return self::prepared($bill, $asset_schere, $asset_kreuz);
    }

    /**
     * Typed, DTO-based entry point for the Swiss QR-bill (ESR).
     *
     * Goes straight to the renderer: the value objects already carry validated data, so
     * nothing is unpacked into positional arguments and re-checked on the way.
     *
     * @param Mode|null $qrBillMode {@see Mode::STRICT}, or null for the document's mode
     *
     * @throws InvalidQrBillException     if the bill breaks a rule of the QR-bill standard
     * @throws InvalidArgumentException   if $qrBillMode is lenient, the page is narrower than the
     *                                    bill or an asset is missing or cannot be drawn
     * @throws SwissQrBillInvalidArgument if the amount is out of range: {@see EsrPayment} checks it
     *                                    when built, but its properties stay writable
     */
    public static function addEsrPayment(TCPDF $pdf, EsrPayment $payment, Address $recipient, Address $sender, ?Mode $qrBillMode = null): void
    {
        $prepared = self::prepareEsrPayment($payment, $recipient, $sender, $qrBillMode ?? $pdf->getQrBillMode());
        self::checkAssets($pdf, $prepared);

        EsrBillRenderer::render($pdf, ...$prepared);
    }

    /**
     * Build the bill {@see addEsrPayment()} draws and resolve its assets - without drawing
     * anything. See {@see prepareQrCodeEsr()}.
     *
     * @internal
     *
     * @return array{bill: QrBill, scissorsAsset: string, crossAsset: string}
     *
     * @throws InvalidQrBillException     if the bill breaks a rule of the QR-bill standard
     * @throws InvalidArgumentException   if $qrBillMode is lenient or an asset is missing
     * @throws SwissQrBillInvalidArgument if the amount is out of range: {@see EsrPayment} checks it
     *                                    when built, but its properties stay writable
     */
    public static function prepareEsrPayment(EsrPayment $payment, Address $recipient, Address $sender, ?Mode $qrBillMode = null): array
    {
        $qrBillMode = self::strictOnly($qrBillMode ?? Mode::STRICT);

        $bill = QrBill::create(
            $payment->mode,
            self::addressParty($recipient),
            self::addressParty($sender),
            $payment->qrIban,
            $payment->iban,
            $payment->amount,
            $payment->reference,
            $payment->subject,
            $qrBillMode,
        );

        return self::prepared($bill, $payment->assetSchere, $payment->assetKreuz);
    }

    /**
     * The only mode since 9.0; the lenient mode of 8.x is rejected.
     *
     * @internal
     *
     * @throws InvalidArgumentException if $mode is {@see Mode::LENIENT}
     */
    public static function strictOnly(Mode $mode): Mode
    {
        if (Mode::STRICT !== $mode) {
            throw new InvalidArgumentException('The lenient QR-bill mode was removed in 9.0; use Mode::STRICT.');
        }

        return $mode;
    }

    /**
     * One party of the bill, as given: the library checks it.
     */
    private static function party(
        string $name,
        ?string $addressLine1,
        ?string $addressLine2,
        ?string $street,
        ?string $buildingNumber,
        ?string $postalCode,
        ?string $city,
        string $countryCode,
    ): Party {
        return new Party($name, $addressLine1 ?? '', $addressLine2 ?? '', $street ?? '', $buildingNumber ?? '', $postalCode ?? '', $city ?? '', $countryCode);
    }

    private static function addressParty(Address $address): Party
    {
        return self::party(
            $address->name,
            $address->addressLine1,
            $address->addressLine2,
            $address->street,
            $address->buildingNumber,
            $address->postalCode,
            $address->city,
            $address->countryCode,
        );
    }

    /**
     * The bill with its assets resolved, keyed like {@see EsrBillRenderer::render()}'s
     * parameters.
     *
     * @return array{bill: QrBill, scissorsAsset: string, crossAsset: string}
     *
     * @throws InvalidArgumentException if an asset is missing
     */
    private static function prepared(QrBill $bill, ?string $assetSchere, ?string $assetKreuz): array
    {
        return [
            'bill' => $bill,
            'scissorsAsset' => self::resolveAsset($assetSchere, 'schere.png'),
            'crossAsset' => self::resolveAsset($assetKreuz, 'ch-kreuz.png'),
        ];
    }

    /**
     * @throws InvalidArgumentException if $mode is not "S" or "K"
     */
    private static function resolveMode(AddressType|string $mode): AddressType
    {
        if ($mode instanceof AddressType) {
            return $mode;
        }

        return AddressType::tryFrom($mode)
            ?? throw new InvalidArgumentException(sprintf('Invalid ESR mode "%s", expected "S" or "K"', $mode));
    }

    /**
     * Typed, DTO-based address box.
     *
     * @throws InvalidArgumentException if $format is not a known address-box format
     */
    public static function addAddressBox(TCPDF $pdf, string $format, string $address, ?AddressBoxOptions $options = null): void
    {
        $boxFormat = AddressBoxFormat::tryFrom($format)
            ?? throw new InvalidArgumentException(sprintf('Unknown address-box format "%s"', $format));

        AddressBoxRenderer::render($pdf, $boxFormat, $address, $options);
    }

    /**
     * Resolve a bundled image asset, allowing the caller to override the path.
     *
     * Whether the document can draw it is checked by {@see checkAssets()}.
     *
     * @throws InvalidArgumentException if the resolved file does not exist
     */
    private static function resolveAsset(?string $override, string $defaultFilename): string
    {
        // src/TCPDF/PDFHelper.php -> src/Resources/assets/images/<file>
        $path = $override ?? \dirname(__DIR__).'/Resources/assets/images/'.$defaultFilename;

        if (!is_file($path)) {
            throw new InvalidArgumentException(sprintf('TCPDF asset not found: "%s"', $path));
        }

        return $path;
    }

    /**
     * Check that $pdf can draw both assets of a prepared bill, before the bill starts a page
     * or draws anything: the renderer would otherwise reject an asset half-way, after the
     * page was started and the first lines were drawn.
     *
     * The check is the one {@see TCPDF::drawImage()} runs: the engine of $pdf reads the file
     * through the document's file sandbox (its allowed paths) and imports it as an image.
     * It runs on a copy of the document's image store, so the document stays as it was,
     * whether the assets pass or not.
     *
     * @internal
     *
     * @param array{bill: QrBill, scissorsAsset: string, crossAsset: string} $prepared
     *
     * @throws InvalidArgumentException if the engine cannot read an asset or import it as an image
     */
    public static function checkAssets(TCPDF $pdf, array $prepared): void
    {
        $images = clone $pdf->image;

        foreach ([$prepared['scissorsAsset'], $prepared['crossAsset']] as $asset) {
            try {
                // the arguments TCPDF::drawImage() passes
                $images->add($asset, null, null, false, 100, true, []);
            } catch (Exception $e) {
                // the engine's Com\Tecnick\Pdf\Image\Exception or Com\Tecnick\File\Exception;
                // they share no base but \Exception, and their packages are not required here
                throw new InvalidArgumentException(sprintf('TCPDF asset cannot be drawn: "%s" (%s)', $asset, $e->getMessage()), 0, $e);
            }
        }
    }

    /**
     * Mode S (structured address) payload.
     *
     * Kept as the historical entry point; the payload itself is built by {@see Payload} of
     * `jonasarts/swiss-qr-bill`, without any check but the amount range. Values are
     * expected to be within their field limits already.
     *
     * @throws SwissQrBillInvalidArgument if the amount is negative or above 999 999 999.99
     */
    public static function getQrDataS(
        string $iban,
        string $recipientName,
        string $recipientStreet,
        string $recipientBuildingNumber,
        string $recipientPostalCode,
        string $recipientCity,
        string $recipientCountryCode,
        ?int $amount,
        string $senderName,
        string $senderStreet,
        string $senderBuildingNumber,
        string $senderPostalCode,
        string $senderCity,
        string $senderCountryCode,
        ?string $reference,
        ?string $subject,
    ): string {
        return Payload::build(
            AddressType::STRUCTURED,
            $iban,
            new Party(
                name: $recipientName,
                street: $recipientStreet,
                buildingNumber: $recipientBuildingNumber,
                postalCode: $recipientPostalCode,
                city: $recipientCity,
                countryCode: $recipientCountryCode,
            ),
            new Party(
                name: $senderName,
                street: $senderStreet,
                buildingNumber: $senderBuildingNumber,
                postalCode: $senderPostalCode,
                city: $senderCity,
                countryCode: $senderCountryCode,
            ),
            $amount,
            $reference,
            $subject,
        );
    }
}
