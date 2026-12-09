<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$id = (int) ($_GET['id'] ?? 0);

function sendFallbackSvg(): void
{
    http_response_code(200);
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 520">'
        . '<rect width="800" height="520" fill="#ecfdf5"/>'
        . '<circle cx="400" cy="220" r="78" fill="#d1fae5"/>'
        . '<text x="400" y="236" text-anchor="middle" font-family="sans-serif" font-size="64" fill="#059669">🐾</text>'
        . '<text x="400" y="345" text-anchor="middle" font-family="sans-serif" font-size="24" font-weight="700" fill="#047857">Foto indisponível</text>'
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
