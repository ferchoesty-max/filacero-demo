<?php
declare(strict_types=1);

use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

function qr_svg_data_uri(string $url): string
{
    $options = new QROptions([
        'outputType' => QROutputInterface::MARKUP_SVG,
        'eccLevel' => QRCode::ECC_M,
        'addQuietzone' => true,
        'quietzoneSize' => 2,
        'outputBase64' => true,
    ]);

    return (string) (new QRCode($options))->render($url);
}

function ticket_tracking_url(string $token): string
{
    $scheme = is_https_request() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8000');
    // Allow only safe host characters to avoid host-header injection in generated QR URLs.
    if (preg_match('/^[a-zA-Z0-9.\-:]+$/', $host) !== 1) {
        $host = '127.0.0.1:8000';
    }
    return $scheme . '://' . $host . '/ticket.php?t=' . rawurlencode($token);
}
