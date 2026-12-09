<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$id = (int) ($_GET['id'] ?? 0);

function sendFallbackSvg(): void
{
    http_response_code(200);
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 600" preserveAspectRatio="xMidYMid slice">'
        . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#f2f6fc"/><stop offset="100%" stop-color="#e0eaf8"/></linearGradient></defs>'
        . '<rect width="800" height="600" fill="url(#g)"/>'
        . '<circle cx="400" cy="260" r="96" fill="#ffffff" fill-opacity="0.86"/>'
        . '<g transform="translate(340,200) scale(5)" fill="none" stroke="#527bb3" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
        . '<circle cx="11" cy="4" r="2"/><circle cx="18" cy="8" r="2"/><circle cx="20" cy="16" r="2"/>'
        . '<path d="M9 10a5 5 0 0 1 5 5v3.5a3.5 3.5 0 0 1-6.84 1.045Q6.52 17.48 4.46 16.84A3.5 3.5 0 0 1 5.5 10Z"/>'
        . '</g>'
        . '<text x="400" y="405" text-anchor="middle" font-family="system-ui,-apple-system,sans-serif" font-size="24" font-weight="700" fill="#3d6294">Foto indisponível</text>'
        . '</svg>';
    exit;
}

if ($id <= 0) {
    sendFallbackSvg();
}

try {
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT mime_type, dados FROM animal_fotos WHERE id_foto = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();

    if (!$row || empty($row['dados'])) {
        sendFallbackSvg();
    }

    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $mime = in_array($row['mime_type'], $allowedMimes, true) ? $row['mime_type'] : 'image/jpeg';

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($row['dados']));
    header('Cache-Control: public, max-age=604800, immutable');
    header('X-Content-Type-Options: nosniff');
    echo $row['dados'];
    exit;
} catch (Throwable $e) {
    error_log('[PetFinder] Erro ao servir foto #' . $id . ': ' . $e->getMessage());
    sendFallbackSvg();
}
