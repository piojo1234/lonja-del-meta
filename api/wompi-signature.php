<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// Cargar configuración privada FUERA de public_html:
// En Hostinger: /home/uXXXXXXXX/config/wompi.php (un nivel arriba de public_html)
$privateConfigPath = dirname(__DIR__, 2) . '/config/wompi.php';
$config = file_exists($privateConfigPath) ? require $privateConfigPath : [];

$integritySecret = $config['integrity_secret'] ?? getenv('WOMPI_INTEGRITY_SECRET') ?: '';
$allowedOrigins = $config['allowed_origins'] ?? [];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

if ($integritySecret === '') {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Wompi integrity secret no configurado en el servidor']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '{}', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Payload JSON inválido']);
    exit;
}

$productId = trim((string)($payload['productId'] ?? ''));
$packageType = trim((string)($payload['packageType'] ?? ''));

// Catálogo oficial de precios en COP (fuente de verdad en el servidor)
$packagePrices = [
    'single' => 7000,
    'trio'   => 18000,
    'full'   => 35000,
];

$catalogPrices = [
    'pack-ofertas-villavicencio-2026'      => 85000,
    'capa-catastral-urbana-villavicencio'  => 140000,
    'capa-catastral-rural-villavicencio'   => 130000,
    'combo-master-territorial-granada'     => 240000,
    'ficha-individual-50313'               => 7000,
    'pack-ofertas-granada-2026'            => 95000,
    'capa-catastral-urbana-granada'        => 120000,
    'capa-catastral-rural-granada'         => 120000,
    'combo-master-territorial-villavicencio' => 290000,
    'ficha-individual-50001'               => 7000,
    'plantilla-urbana-master'              => 180000,
    'plantilla-rural-agro'                 => 240000,
    'plantilla-maquinaria-equipo'          => 190000,
    'plantilla-dictamen-judicial'          => 210000,
    'matriz-homogeneizacion-pro'           => 160000,
    'calculadora-depreciacion-ross'        => 120000,
    'matriz-presupuestos-costo'            => 190000,
    'kit-inspeccion-campo'                 => 95000,
    'kit-fichas-mercado'                   => 85000,
    'modelo-cartografico-qgis'             => 250000,
];

$priceCop = 0;
if ($packageType !== '' && isset($packagePrices[$packageType])) {
    $priceCop = $packagePrices[$packageType];
} elseif ($productId !== '' && isset($catalogPrices[$productId])) {
    $priceCop = $catalogPrices[$productId];
}

if ($priceCop <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Producto o paquete no válido para cobro en línea']);
    exit;
}

$currency = 'COP';
$amountInCents = $priceCop * 100;
$safeCode = preg_replace('/[^A-Za-z0-9_-]/', '', $productId !== '' ? $productId : $packageType);
$safeCode = substr($safeCode, 0, 24);
$reference = sprintf('LONJA-%s-%s-%s', $safeCode ?: 'ITEM', gmdate('YmdHis'), bin2hex(random_bytes(3)));

$signature = hash('sha256', $reference . $amountInCents . $currency . $integritySecret);

echo json_encode([
    'ok'            => true,
    'reference'     => $reference,
    'amountInCents' => $amountInCents,
    'currency'      => $currency,
    'signature'     => $signature,
]);
