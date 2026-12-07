<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$user = currentUser();
if (!$user) {
    jsonResponse(['ok' => false, 'error' => 'Faça login para curtir publicações.', 'requiresAuth' => true], 401);
}

$payload = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

if (!verifyCsrf($payload['csrf_token'] ?? null)) {
    jsonResponse(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.'], 403);
}

$pubId = (int) ($payload['id_publicacao'] ?? 0);
if ($pubId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Publicação inválida.'], 400);
}

$pdo = getPDO();
$existsStmt = $pdo->prepare('SELECT 1 FROM publicacoes WHERE id_publicacao = :id');
$existsStmt->execute([':id' => $pubId]);
if (!$existsStmt->fetchColumn()) {
    jsonResponse(['ok' => false, 'error' => 'Publicação não encontrada.'], 404);
}

$checkStmt = $pdo->prepare('SELECT id FROM curtidas WHERE id_usuario = :uid AND id_publicacao = :pid');
$checkStmt->execute([':uid' => (int) $user['id_usuario'], ':pid' => $pubId]);
$existingId = $checkStmt->fetchColumn();

if ($existingId) {
    $delStmt = $pdo->prepare('DELETE FROM curtidas WHERE id = :id');
    $delStmt->execute([':id' => (int) $existingId]);
    $liked = false;
} else {
    $insStmt = $pdo->prepare('INSERT INTO curtidas (id_usuario, id_publicacao) VALUES (:uid, :pid)');
    $insStmt->execute([':uid' => (int) $user['id_usuario'], ':pid' => $pubId]);
    $liked = true;
}

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM curtidas WHERE id_publicacao = :pid');
$countStmt->execute([':pid' => $pubId]);
$total = (int) $countStmt->fetchColumn();

jsonResponse([
    'ok' => true,
    'liked' => $liked,
    'total' => $total,
]);
