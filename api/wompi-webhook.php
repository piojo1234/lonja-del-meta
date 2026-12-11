<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$privateConfigPath = dirname(__DIR__, 2) . '/config/wompi.php';
$config = file_exists($privateConfigPath) ? require $privateConfigPath : [];

$eventsSecret = $config['events_secret'] ?? getenv('WOMPI_EVENTS_SECRET') ?: '';
$siteUrl      = rtrim((string)($config['site_url'] ?? 'https://lonjadeavaluos.com'), '/');
$fromEmail    = (string)($config['from_email'] ?? 'noreply@lonjadeavaluos.com');
$adminEmail   = (string)($config['admin_email'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

if ($eventsSecret === '') {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Wompi events secret no configurado']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '{}', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'JSON inválido']);
    exit;
}

// Verificar checksum oficial de Wompi Events
$properties = $payload['signature']['properties'] ?? null;
$checksum   = (string)($payload['signature']['checksum'] ?? '');
$timestamp  = (string)($payload['timestamp'] ?? '');

if (!is_array($properties) || $checksum === '' || $timestamp === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Firma de evento incompleta']);
    exit;
}

$getNestedValue = static function (array $root, string $path): string {
    $current = $root;
    foreach (explode('.', $path) as $segment) {
        if (!is_array($current) || !array_key_exists($segment, $current)) {
            return '';
        }
        $current = $current[$segment];
    }
    return is_scalar($current) ? (string)$current : '';
};

$concat = '';
foreach ($properties as $prop) {
    $concat .= $getNestedValue($payload['data'] ?? [], (string)$prop);
}
$concat .= $timestamp . $eventsSecret;
$expectedChecksum = hash('sha256', $concat);

$headerChecksum = (string)($_SERVER['HTTP_X_EVENT_CHECKSUM'] ?? $checksum);
if (!hash_equals(strtolower($expectedChecksum), strtolower($checksum)) || !hash_equals(strtolower($expectedChecksum), strtolower($headerChecksum))) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Firma de evento inválida']);
    exit;
}

if (($payload['event'] ?? '') !== 'transaction.updated') {
    echo json_encode(['ok' => true, 'ignored' => true]);
    exit;
}

$tx = $payload['data']['transaction'] ?? [];
if (($tx['status'] ?? '') !== 'APPROVED') {
    echo json_encode(['ok' => true, 'status' => $tx['status'] ?? 'unknown']);
    exit;
}

$reference     = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($tx['reference'] ?? ''));
$customerEmail = filter_var((string)($tx['customer_email'] ?? ''), FILTER_VALIDATE_EMAIL);
$txId          = htmlspecialchars((string)($tx['id'] ?? ''), ENT_QUOTES, 'UTF-8');

if ($reference === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Referencia faltante']);
    exit;
}

$orderFile = dirname(__DIR__, 2) . '/data/orders/' . $reference . '.json';
$order = file_exists($orderFile) ? json_decode((string)file_get_contents($orderFile), true) : null;
if (!is_array($order)) {
    echo json_encode(['ok' => true, 'note' => 'Pedido no registrado localmente']);
    exit;
}

if (!empty($order['emailedAt'])) {
    echo json_encode(['ok' => true, 'duplicate' => true]);
    exit;
}

$catalogFiles = [
    'plantilla-urbana-master'                => ['Plantilla Master Avalúo Urbano 2026', 'assets/downloads/Plantilla_Master_Avaluo_Urbano_2026.zip'],
    'plantilla-rural-agro'                   => ['Plantilla Master Avalúo Rural Agropecuario 2026', 'assets/downloads/Plantilla_Master_Avaluo_Rural_Agropecuario_2026.zip'],
    'plantilla-maquinaria-equipo'            => ['Plantilla Pericial Maquinaria y Equipo 2026', 'assets/downloads/Plantilla_Pericial_Maquinaria_Equipo_Fijo_2026.zip'],
    'plantilla-dictamen-judicial'            => ['Plantilla Dictamen Pericial Judicial Art. 226 CGP', 'assets/downloads/Plantilla_Dictamen_Pericial_Judicial_Art226_CGP_2026.zip'],
    'matriz-homogeneizacion-pro'             => ['Matriz PRO Homogeneización de Mercado 2026', 'assets/downloads/Matriz_Pro_Homogeneizacion_Mercado_2026.zip'],
    'calculadora-depreciacion-ross'          => ['Calculadora Depreciación Ross-Heidecke / Fitto', 'assets/downloads/Calculadora_Depreciacion_Ross_Heidecke_Fitto_2026.zip'],
    'matriz-presupuestos-costo'              => ['Matriz APU Costo de Reposición Meta 2026', 'assets/downloads/Matriz_APU_Costo_Reposicion_Meta_2026.zip'],
    'kit-inspeccion-campo'                   => ['Kit Técnico Inspección Predial en Campo 2026', 'assets/downloads/Kit_Tecnico_Inspeccion_Predial_Campo_2026.zip'],
    'kit-fichas-mercado'                     => ['Kit Fichas Recolección Ofertas 2026', 'assets/downloads/Kit_Fichas_Recoleccion_Ofertas_Mercado_2026.zip'],
    'modelo-cartografico-qgis'               => ['Modelo Cartográfico Predial QGIS 2026', 'assets/downloads/Modelo_Cartografico_Predial_QGIS_2026.zip'],
    'pack-ofertas-villavicencio-2026'        => ['Pack Ofertas Villavicencio 2026', 'assets/downloads/Pack_Ofertas_Villavicencio_2026.zip'],
    'capa-catastral-urbana-villavicencio'    => ['Capa Catastral Urbana Villavicencio 2026', 'assets/downloads/Capa_Catastral_Urbana_Villavicencio_2026.zip'],
    'capa-catastral-rural-villavicencio'     => ['Capa Catastral Rural Villavicencio 2026', 'assets/downloads/Capa_Catastral_Rural_Villavicencio_2026.zip'],
    'combo-master-territorial-villavicencio' => ['Combo Master Territorial Villavicencio 2026', 'assets/downloads/Combo_Master_Territorial_Villavicencio_2026.zip'],
    'pack-ofertas-granada-2026'              => ['Pack Ofertas Granada 2026', 'assets/downloads/Pack_Ofertas_Granada_2026.zip'],
    'capa-catastral-urbana-granada'          => ['Capa Catastral Urbana Granada 2026', 'assets/downloads/Capa_Catastral_Urbana_Granada_2026.zip'],
    'capa-catastral-rural-granada'           => ['Capa Catastral Rural Granada 2026', 'assets/downloads/Capa_Catastral_Rural_Granada_2026.zip'],
    'combo-master-territorial-granada'       => ['Combo Master Territorial Granada 2026', 'assets/downloads/Combo_Master_Territorial_Granada_2026.zip'],
    'ficha-individual-50313'                 => ['Ficha Individual Granada', 'assets/downloads/Ficha_Comercial_O1.kmz'],
    'ficha-individual-50001'                 => ['Ficha Individual Villavicencio', 'assets/downloads/Ficha_Comercial_O1.kmz'],
];

$links = [];
$productId   = (string)($order['productId'] ?? '');
$packageType = (string)($order['packageType'] ?? '');
$offerId     = (string)($order['offerId'] ?? '');

if ($packageType === 'single') {
    if (!empty($order['pdf'])) {
        $links[] = ['Ficha Pericial PDF (' . ($offerId ?: 'Muestra') . ')', $siteUrl . '/' . ltrim($order['pdf'], '/')];
    }
    if (!empty($order['kmz'])) {
        $links[] = ['Archivo Google Earth KMZ', $siteUrl . '/' . ltrim($order['kmz'], '/')];
    }
} elseif ($packageType === 'trio' || $packageType === 'full') {
    $isVillavo = str_contains($offerId, '50001') || str_contains($productId, '50001');
    $zipPath = $isVillavo ? 'assets/downloads/Pack_Ofertas_Villavicencio_2026.zip' : 'assets/downloads/Pack_Ofertas_Granada_2026.zip';
    $links[] = ['Pack de Ofertas y Fichas', $siteUrl . '/' . $zipPath];
    if (!empty($order['kmz'])) {
        $links[] = ['Capa KMZ Maestra', $siteUrl . '/' . ltrim($order['kmz'], '/')];
    }
} elseif (isset($catalogFiles[$productId])) {
    $links[] = [$catalogFiles[$productId][0], $siteUrl . '/' . $catalogFiles[$productId][1]];
}

$linksHtml = '';
foreach ($links as [$label, $url]) {
    $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $safeUrl   = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $linksHtml .= "<li style=\"margin:8px 0;\"><a href=\"{$safeUrl}\" style=\"color:#059669;font-weight:bold;\">{$safeLabel}</a></li>";
}
if ($linksHtml === '') {
    $linksHtml = "<li>Contáctanos por WhatsApp (+57 312 366 1758) con tu referencia <strong>{$reference}</strong> para entrega inmediata.</li>";
}

$subject = "Tus archivos de DataLonja PRO · Ref {$reference}";
$htmlBody = "
<div style=\"font-family:Arial,sans-serif;max-width:600px;margin:0 auto;color:#0f172a;\">
  <div style=\"background:#0C2F5A;color:#ffffff;padding:18px 22px;border-radius:10px 10px 0 0;\">
    <h2 style=\"margin:0;font-size:18px;\">Pago Confirmado · DataLonja PRO</h2>
    <p style=\"margin:4px 0 0;font-size:12px;color:#cbd5e1;\">Transacción Wompi: {$txId} · Referencia: {$reference}</p>
  </div>
  <div style=\"border:1px solid #e2e8f0;border-top:0;padding:20px;border-radius:0 0 10px 10px;\">
    <p style=\"font-size:14px;\">Gracias por tu compra. Aquí tienes los enlaces directos para descargar tus archivos:</p>
    <ul style=\"padding-left:18px;font-size:14px;\">{$linksHtml}</ul>
    <p style=\"font-size:12px;color:#64748b;margin-top:18px;\">
      Soporte pericial directo en WhatsApp: +57 312 366 1758 · <a href=\"{$siteUrl}\">{$siteUrl}</a>
    </p>
  </div>
</div>";

$headers = [
    'MIME-Version: 1.0',
    'Content-type: text/html; charset=UTF-8',
    'From: DataLonja PRO <' . $fromEmail . '>',
];
if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
    $headers[] = 'Bcc: ' . $adminEmail;
}

if ($customerEmail) {
    @mail($customerEmail, $subject, $htmlBody, implode("\r\n", $headers));
}

$order['emailedAt'] = gmdate('c');
$order['wompiTxId'] = $txId;
@file_put_contents($orderFile, json_encode($order, JSON_UNESCAPED_SLASHES));

echo json_encode(['ok' => true, 'emailed' => (bool)$customerEmail]);
