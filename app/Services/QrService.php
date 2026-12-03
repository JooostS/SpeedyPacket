<?php

namespace App\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Tekent de QR-code voor het verzendlabel en de retourbon. De code bevat alleen een token (BR-01).
 *
 * Gebruikt door: PackageController en PackageReturnController.
 */
class QrService
{
    /** Zichtbare tekenmaat in pixels; de code schaalt vrij mee want het is een SVG. */
    private const SIZE = 400;

    /** Vier witte modules rond de code (de "stille zone"), anders vindt een camera de code niet. */
    private const QUIET_ZONE = 4;

    /**
     * De QR-code als SVG in een data-URI voor <img src="...">, dus zonder ruwe HTML in de view.
     * Foutcorrectie Q (25%): ook een beschadigd label moet scannen.
     */
    public function dataUri(string $content): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(self::SIZE, self::QUIET_ZONE), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($content, 'utf-8', ErrorCorrectionLevel::Q()));
    }
}
