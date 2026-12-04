<?php

namespace App\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Eye\SquareEye;
use BaconQrCode\Renderer\Image\ImagickImageBackEnd;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Module\SquareModule;
use BaconQrCode\Renderer\RendererStyle\EyeFill;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCodeService
{
    public function generateSvg(string $content, int $size = 320, string $foregroundHex = '#111827'): string
    {
        $fg = $this->hexToRgb($foregroundHex);
        $bg = new Rgb(255, 255, 255);

        $fill = Fill::withForegroundColor($bg, $fg, EyeFill::inherit(), EyeFill::inherit(), EyeFill::inherit());
        $style = new RendererStyle(
            size: $size,
            margin: 2,
            module: SquareModule::instance(),
            eye: SquareEye::instance(),
            fill: $fill,
        );

        $renderer = new ImageRenderer($style, new SvgImageBackEnd());
        $writer = new Writer($renderer);

        return $writer->writeString($content, 'UTF-8', ErrorCorrectionLevel::H());
    }

    public function generatePng(string $content, int $size = 800, string $foregroundHex = '#111827'): ?string
    {
        if (! extension_loaded('imagick')) {
            return null;
        }

        $fg = $this->hexToRgb($foregroundHex);
        $bg = new Rgb(255, 255, 255);

        $fill = Fill::withForegroundColor($bg, $fg, EyeFill::inherit(), EyeFill::inherit(), EyeFill::inherit());
        $style = new RendererStyle(
            size: $size,
            margin: 2,
            module: SquareModule::instance(),
            eye: SquareEye::instance(),
            fill: $fill,
        );

        $renderer = new ImageRenderer($style, new ImagickImageBackEnd());
        $writer = new Writer($renderer);

        return $writer->writeString($content, 'UTF-8', ErrorCorrectionLevel::H());
    }

    private function hexToRgb(string $hex): Rgb
    {
        $clean = ltrim(trim($hex), '#');

        if (strlen($clean) === 3) {
            $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
        }

        if (! preg_match('/^[0-9a-fA-F]{6}$/', $clean)) {
            return new Rgb(17, 24, 39);
        }

        return new Rgb(
            hexdec(substr($clean, 0, 2)),
            hexdec(substr($clean, 2, 2)),
            hexdec(substr($clean, 4, 2)),
        );
    }
}
