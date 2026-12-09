<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$user = currentUser();
if (!$user && !isAdmin()) {
    jsonResponse([
        'ok' => false,
        'requiresAuth' => true,
        'error' => 'Por segurança e privacidade dos tutores, entre na sua conta para visualizar o telefone completo.',
    ], 401);
}

$pubId = (int) ($_GET['id'] ?? 0);
if ($pubId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Publicação inválida.'], 400);
}

$pdo = getPDO();
$stmt = $pdo->prepare(
    "SELECT
        p.contato,
        p.localizacao,
        p.status,
        a.nome AS animal_nome,
        COALESCE(NULLIF(p.tutor_nome, ''), u.nome, 'Responsável') AS tutor_nome
     FROM publicacoes p
     INNER JOIN animais a ON a.id_animal = p.id_animal
     LEFT JOIN usuarios u ON u.id_usuario = a.id_usuario
     WHERE p.id_publicacao = :pid
     LIMIT 1"
);
$stmt->execute([':pid' => $pubId]);
$row = $stmt->fetch();

if (!$row) {
    jsonResponse(['ok' => false, 'error' => 'Publicação não encontrada.'], 404);
}

$contatoDecrypted = decryptSensitive($row['contato']);
$digits = preg_replace('/\D+/', '', $contatoDecrypted) ?? '';
$waNumber = strlen($digits) >= 10 && !str_starts_with($digits, '55') ? '55' . $digits : $digits;

jsonResponse([
    'ok' => true,
    'animal_nome' => $row['animal_nome'],
    'tutor_nome' => $row['tutor_nome'],
    'contato' => $contatoDecrypted,
    'localizacao' => $row['localizacao'],
    'whatsapp_url' => $waNumber !== '' ? 'https://wa.me/' . $waNumber : null,
    'tel_url' => $digits !== '' ? 'tel:+' . $waNumber : null,
]);
