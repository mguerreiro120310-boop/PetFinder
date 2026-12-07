<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$user = currentUser();
if (!$user) {
    jsonResponse(['ok' => false, 'error' => 'Faça login para comentar.', 'requiresAuth' => true], 401);
}

$payload = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

if (!verifyCsrf($payload['csrf_token'] ?? null)) {
    jsonResponse(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.'], 403);
}

$pubId = (int) ($payload['id_publicacao'] ?? 0);
$texto = trim((string) ($payload['texto'] ?? ''));

if ($pubId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Publicação inválida.'], 400);
}

if ($err = validateCharLength($texto, PF_LIMITS['comment_min'], PF_LIMITS['comment_max'], 'O comentário')) {
    jsonResponse(['ok' => false, 'error' => $err], 422);
}

$pdo = getPDO();
$existsStmt = $pdo->prepare('SELECT 1 FROM publicacoes WHERE id_publicacao = :id');
$existsStmt->execute([':id' => $pubId]);
if (!$existsStmt->fetchColumn()) {
    jsonResponse(['ok' => false, 'error' => 'Publicação não encontrada.'], 404);
}

$insStmt = $pdo->prepare(
    'INSERT INTO comentarios (id_usuario, id_publicacao, texto) VALUES (:uid, :pid, :texto)'
);
$insStmt->execute([
    ':uid' => (int) $user['id_usuario'],
    ':pid' => $pubId,
    ':texto' => $texto,
]);

$commentId = (int) $pdo->lastInsertId();
$countStmt = $pdo->prepare('SELECT COUNT(*) FROM comentarios WHERE id_publicacao = :pid');
$countStmt->execute([':pid' => $pubId]);
$total = (int) $countStmt->fetchColumn();

jsonResponse([
    'ok' => true,
    'total' => $total,
    'comment' => [
        'id' => $commentId,
        'autor_nome' => $user['nome'],
        'iniciais' => initials($user['nome']),
        'texto' => $texto,
        'tempo' => 'agora mesmo',
    ],
]);
