<?php

namespace App\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Tekent de QR-code voor op het verzendlabel en de retourbon (TO 5.2). De code bevat alleen een token (BR-01).
 *
 * Gebruikt door: PackageController (labels) en PackageReturnController (retourbon).
 */
class QrService
{
    /** Zichtbare tekenmaat in pixels; de code schaalt vrij mee want het is een SVG. */
    private const SIZE = 400;

    /** Vier witte modules rond de code (de "stille zone"), anders vindt een camera de code niet. */
    private const QUIET_ZONE = 4;

    /**
     * De QR-code als data-URI voor <img src="...">. Daardoor staat er geen ruwe HTML in de view.
     * Foutcorrectie Q (25%): een label raakt op een pakket snel beschadigd of bevuild en moet dan nog scannen.
     *
     * Zo werkt het: de bibliotheek BaconQrCode maakt een SVG, die als base64 in een data-URI wordt gezet.
     * Gebruikt door: PackageController::labels en PackageReturnController::show.
     */
    public function dataUri(string $content): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(self::SIZE, self::QUIET_ZONE), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($content, 'utf-8', ErrorCorrectionLevel::Q()));
    }
}
