<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use splitbrain\phpQRCode\QRCode;

/**
 * QR → SVG via vendored MIT encoder (Kreative/splitbrain) plus quiet zone.
 * Scanners need ≥4 empty modules around the symbol; the upstream SVG omits them.
 */
final class QrSvg
{
    /**
     * @param string $data Payload (e.g. otpauth URI)
     * @param int $modulePx Kept for call-site compatibility; SVG scales via CSS
     * @param int $quiet Quiet-zone modules (ISO recommends 4)
     */
    public static function render(string $data, int $modulePx = 4, int $quiet = 4): string
    {
        unset($modulePx);
        if ($data === '' || strlen($data) > 1200) {
            throw new \InvalidArgumentException('qr_payload_invalid');
        }
        $quiet = max(0, min(16, $quiet));
        $svg = QRCode::svg($data, ['s' => 'qrm']);
        if (!is_string($svg) || !preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $m)) {
            throw new \RuntimeException('qr_render_failed');
        }
        $w = (int) $m[1];
        $h = (int) $m[2];
        $outerW = $w + 2 * $quiet;
        $outerH = $h + 2 * $quiet;

        $rects = '';
        if (preg_match_all('/<rect\b[^>]*>/', $svg, $matches) === false) {
            throw new \RuntimeException('qr_render_failed');
        }
        foreach ($matches[0] as $rect) {
            if (!preg_match('/\bx="(\d+)"/', $rect, $xm) || !preg_match('/\by="(\d+)"/', $rect, $ym)) {
                continue;
            }
            $x = (int) $xm[1] + $quiet;
            $y = (int) $ym[1] + $quiet;
            $rects .= sprintf('<rect fill="#000000" x="%d" y="%d" width="1" height="1"/>', $x, $y);
        }
        if ($rects === '') {
            throw new \RuntimeException('qr_render_failed');
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" role="img" focusable="false" aria-hidden="true">'
            . '<rect fill="#ffffff" x="0" y="0" width="%d" height="%d"/>'
            . '%s</svg>',
            $outerW,
            $outerH,
            $outerW,
            $outerH,
            $rects
        );
    }
}
