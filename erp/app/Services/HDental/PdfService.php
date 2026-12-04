<?php

namespace App\Services\HDental;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the H Dental documents (devis, BL, factures, reçus, tickets,
 * bons de commande/réception) as PDF with dompdf.
 */
class PdfService
{
    public function __construct( protected CompanyService $company )
    {
        // ...
    }

    /**
     * Logo embedded as a data URI so dompdf never needs network access.
     */
    public function logoDataUri(): ?string
    {
        $logo = $this->company->get( 'hd_company_logo' ) ?: ns()->option->get( 'ns_store_square_logo' );
        $path = null;

        if ( $logo ) {
            $relative = parse_url( $logo, PHP_URL_PATH ) ?: $logo;
            $candidate = public_path( ltrim( $relative, '/' ) );

            if ( is_file( $candidate ) ) {
                $path = $candidate;
            }
        }

        $path = $path ?? public_path( 'images/hdental/logo-badge.png' );

        if ( ! is_file( $path ) ) {
            return null;
        }

        $extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

        if ( $extension === 'svg' ) {
            $fallback = public_path( 'images/hdental/logo-badge.png' );
            $path = is_file( $fallback ) ? $fallback : $path;
            $extension = 'png';
        }

        $mime = match ( $extension ) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return 'data:' . $mime . ';base64,' . base64_encode( file_get_contents( $path ) );
    }

    /**
     * @param array<string, mixed>              $data
     * @param array{0: float, 1: float}|string $paper
     */
    public function render( string $view, array $data, string $filename, bool $download = false, array|string $paper = 'A4' ): Response
    {
        $html = View::make( $view, array_merge( [
            'company' => $this->company->identity(),
            'logo' => $this->logoDataUri(),
            'money' => fn( $value, $decimals = 2 ) => $this->money( (float) $value, $decimals ),
            'qty' => fn( $value ) => $this->quantity( (float) $value ),
            'frDate' => fn( $value ) => $value ? \Carbon\Carbon::parse( $value )->format( 'd/m/Y' ) : '—',
        ], $data ) )->render();

        $options = new Options;
        $options->set( 'isRemoteEnabled', false );
        $options->set( 'isHtml5ParserEnabled', true );
        $options->set( 'defaultFont', 'DejaVu Sans' );
        $options->set( 'tempDir', storage_path( 'app' ) );
        $options->set( 'fontCache', storage_path( 'fonts' ) );
        $options->set( 'chroot', public_path() );

        if ( ! is_dir( storage_path( 'fonts' ) ) ) {
            @mkdir( storage_path( 'fonts' ), 0775, true );
        }

        $dompdf = new Dompdf( $options );
        $dompdf->loadHtml( $html, 'UTF-8' );

        if ( is_array( $paper ) ) {
            $dompdf->setPaper( [ 0, 0, $paper[ 0 ], $paper[ 1 ] ] );
        } else {
            $dompdf->setPaper( $paper, 'portrait' );
        }

        $dompdf->render();

        $canvas = $dompdf->getCanvas();

        if ( ! is_array( $paper ) ) {
            $canvas->page_text( $canvas->get_width() - 90, $canvas->get_height() - 28, 'Page {PAGE_NUM} / {PAGE_COUNT}', null, 7, [ 0.45, 0.5, 0.62 ] );
        }

        return response( $dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ( $download ? 'attachment' : 'inline' ) . '; filename="' . $filename . '"',
        ] );
    }

    public function money( float $value, int $decimals = 2 ): string
    {
        return number_format( $value, $decimals, ',', ' ' ) . ' DA';
    }

    public function quantity( float $value ): string
    {
        return rtrim( rtrim( number_format( $value, 3, ',', ' ' ), '0' ), ',' );
    }
}
