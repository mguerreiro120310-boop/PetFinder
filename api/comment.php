<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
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
$autorNome = trim((string) ($payload['autor_nome'] ?? ''));

if ($autorNome === '' && isAdmin()) {
    $autorNome = 'Administrador';
}

if ($pubId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Publicação inválida.'], 400);
}

if ($err = validateCharLength($autorNome, PF_LIMITS['user_name_min'], PF_LIMITS['user_name_max'], 'Seu nome')) {
    jsonResponse(['ok' => false, 'error' => $err], 422);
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
    'INSERT INTO comentarios (id_usuario, autor_nome, id_publicacao, texto) VALUES (NULL, :autor, :pid, :texto)'
);
$insStmt->execute([
    ':autor' => $autorNome,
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
        'autor_nome' => $autorNome,
        'iniciais' => initials($autorNome),
        'texto' => $texto,
        'tempo' => 'agora mesmo',
    ],
]);
