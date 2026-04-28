<?php
// =============================================================
// PLOTSUITE — Dompdf loader
// Place at: config/dompdf.php
//
// SETUP (run once in your plotsuite folder):
//   Open CMD in C:\xampp\htdocs\plotsuite\ and run:
//   composer require dompdf/dompdf
//
// If you don't have Composer:
//   1. Download from https://getcomposer.org/Composer-Setup.exe
//   2. Install it
//   3. Open CMD in htdocs\plotsuite\ and run the line above
//
// After running, you will see a vendor/ folder appear.
// That is all you need.
// =============================================================

$vendorAutoload = __DIR__ . '/../vendor/autoload.php';

if (!file_exists($vendorAutoload)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Dompdf not installed. Run: composer require dompdf/dompdf in your plotsuite folder'
    ]);
    exit;
}

require_once $vendorAutoload;

use Dompdf\Dompdf;
use Dompdf\Options;

function make_pdf(string $html, string $filename): string
{
    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $outputPath = __DIR__ . '/../uploads/brochures/' . $filename;
    file_put_contents($outputPath, $dompdf->output());
    return $outputPath;
}
