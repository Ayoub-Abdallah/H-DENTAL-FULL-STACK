<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use Illuminate\Http\Request;
use Picqer\Barcode\BarcodeGeneratorSVG;
use Throwable;

/**
 * Codes-barres vectoriels pour l'aperçu et l'impression des étiquettes.
 */
class LabelsController extends DashboardController
{
    /**
     * @var array<string, string>
     */
    protected array $types = [
        'code128' => BarcodeGeneratorSVG::TYPE_CODE_128,
        'code39' => BarcodeGeneratorSVG::TYPE_CODE_39,
        'ean13' => BarcodeGeneratorSVG::TYPE_EAN_13,
        'ean8' => BarcodeGeneratorSVG::TYPE_EAN_8,
        'upca' => BarcodeGeneratorSVG::TYPE_UPC_A,
        'upce' => BarcodeGeneratorSVG::TYPE_UPC_E,
        'codabar' => BarcodeGeneratorSVG::TYPE_CODABAR,
        'code11' => BarcodeGeneratorSVG::TYPE_CODE_11,
    ];

    public function barcode( Request $request, string $code )
    {
        $type = $this->types[ $request->query( 'type', 'code128' ) ] ?? BarcodeGeneratorSVG::TYPE_CODE_128;
        $generator = new BarcodeGeneratorSVG;

        try {
            $svg = $generator->getBarcode( $code, $type, 2, 60 );
        } catch ( Throwable $exception ) {
            /**
             * Codes invalid for the declared symbology fall back to Code 128.
             */
            $svg = $generator->getBarcode( $code, BarcodeGeneratorSVG::TYPE_CODE_128, 2, 60 );
        }

        return response( $svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=86400',
        ] );
    }
}
