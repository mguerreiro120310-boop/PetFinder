<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$user = currentUser();
if (!$user) {
    jsonResponse(['ok' => false, 'error' => 'Faça login para alterar o status.', 'requiresAuth' => true], 401);
}

$payload = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

if (!verifyCsrf($payload['csrf_token'] ?? null)) {
    jsonResponse(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.'], 403);
}

$pubId = (int) ($payload['id_publicacao'] ?? 0);
$newStatus = $payload['status'] ?? '';

if ($pubId <= 0 || !in_array($newStatus, ['perdido', 'encontrado'], true)) {
    jsonResponse(['ok' => false, 'error' => 'Parâmetros inválidos.'], 400);
}

$pdo = getPDO();
$stmt = $pdo->prepare(
    'SELECT p.id_publicacao, a.id_usuario
     FROM publicacoes p
     INNER JOIN animais a ON a.id_animal = p.id_animal
     WHERE p.id_publicacao = :pid
     LIMIT 1'
);
$stmt->execute([':pid' => $pubId]);
$row = $stmt->fetch();

if (!$row) {
    jsonResponse(['ok' => false, 'error' => 'Publicação não encontrada.'], 404);
}

if ((int) $row['id_usuario'] !== (int) $user['id_usuario']) {
    jsonResponse(['ok' => false, 'error' => 'Apenas o responsável pode alterar o status.'], 403);
}

$upd = $pdo->prepare('UPDATE publicacoes SET status = :status WHERE id_publicacao = :pid');
$upd->execute([':status' => $newStatus, ':pid' => $pubId]);

jsonResponse([
    'ok' => true,
    'status' => $newStatus,
]);
