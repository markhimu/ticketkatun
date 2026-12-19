<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** QR per spec §8.3: ECC level M, quiet zone 4 modules, SVG output. */
final class QrRenderer
{
    public function svg(string $data): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 4,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'drawLightModules' => false,
            'connectPaths' => true,
            'markupDark' => '#000000',
        ]);

        return (new QRCode($options))->render($data);
    }

    public function dataUri(string $data): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->svg($data));
    }
}
