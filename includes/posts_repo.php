<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Busca publicações com filtros, contagem de curtidas/comentários e status de curtida do usuário.
 *
 * @param array{
 *   especie?: string,
 *   cidade?: string,
 *   status?: string,
 *   ordem?: string,
 *   user_id?: int,
 *   publicacao_id?: int,
 *   limit?: int
 * } $filters
 * @return array<int, array<string, mixed>>
 */
function fetchPublications(array $filters = [], ?int $viewerId = null): array
{
    $pdo = getPDO();
    $where = [];
    $params = [':viewer_id' => $viewerId ?? 0];

    if (!empty($filters['especie']) && in_array($filters['especie'], ['Cachorro', 'Gato', 'Outro'], true)) {
        $where[] = 'a.especie = :especie';
        $params[':especie'] = $filters['especie'];
    }

    if (!empty($filters['status']) && in_array($filters['status'], ['perdido', 'encontrado'], true)) {
        $where[] = 'p.status = :status';
        $params[':status'] = $filters['status'];
    }

    if (!empty($filters['cidade'])) {
        $where[] = '(p.localizacao LIKE :busca OR a.nome LIKE :busca_nome OR a.raca LIKE :busca_raca)';
        $term = '%' . trim((string) $filters['cidade']) . '%';
        $params[':busca'] = $term;
        $params[':busca_nome'] = $term;
        $params[':busca_raca'] = $term;
    }

    if (!empty($filters['user_id'])) {
        $where[] = 'a.id_usuario = :owner_id';
        $params[':owner_id'] = (int) $filters['user_id'];
    }

    if (!empty($filters['publicacao_id'])) {
        $where[] = 'p.id_publicacao = :pub_id';
        $params[':pub_id'] = (int) $filters['publicacao_id'];
    }

    if (!empty($filters['apenas_recompensa'])) {
        $where[] = 'p.oferece_recompensa = 1';
    }

    $orderSql = match ($filters['ordem'] ?? 'recentes') {
        'antigas' => 'p.data_publicacao ASC, p.id_publicacao ASC',
        'curtidas' => 'total_curtidas DESC, p.data_publicacao DESC',
        default => 'p.data_publicacao DESC, p.id_publicacao DESC',
    };

    $limitSql = '';
    if (!empty($filters['limit']) && (int) $filters['limit'] > 0) {
        $limitSql = 'LIMIT ' . (int) $filters['limit'];
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $sql = "
        SELECT
            p.id_publicacao,
            p.id_animal,
            p.localizacao,
            p.contato,
            p.data_desaparecimento,
            p.status,
            p.oferece_recompensa,
            p.recompensa_valor,
            p.recompensa_detalhes,
            p.data_publicacao,
            a.id_usuario,
            a.nome AS animal_nome,
            a.especie,
            a.raca,
            a.cor,
            a.porte,
            a.foto,
            a.descricao,
            u.nome AS tutor_nome,
            u.telefone AS tutor_telefone,
            (SELECT COUNT(*) FROM curtidas c WHERE c.id_publicacao = p.id_publicacao) AS total_curtidas,
            (SELECT COUNT(*) FROM comentarios cm WHERE cm.id_publicacao = p.id_publicacao) AS total_comentarios,
            EXISTS(
                SELECT 1 FROM curtidas c2
                WHERE c2.id_publicacao = p.id_publicacao AND c2.id_usuario = :viewer_id
            ) AS usuario_curtiu
        FROM publicacoes p
        INNER JOIN animais a ON a.id_animal = p.id_animal
        INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
        {$whereSql}
        ORDER BY {$orderSql}
        {$limitSql}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    if (!$rows) {
        return [];
    }

    $pubIds = array_map(static fn (array $r): int => (int) $r['id_publicacao'], $rows);
    $commentsByPub = fetchCommentsForPublications($pubIds);

    foreach ($rows as &$row) {
        $pid = (int) $row['id_publicacao'];
        $row['contato'] = decryptSensitive($row['contato']);
        $row['tutor_telefone'] = decryptSensitive($row['tutor_telefone']);
        $row['oferece_recompensa'] = (bool) $row['oferece_recompensa'];
        $row['total_curtidas'] = (int) $row['total_curtidas'];
        $row['total_comentarios'] = (int) $row['total_comentarios'];
        $row['usuario_curtiu'] = (bool) $row['usuario_curtiu'];
        $row['comentarios'] = $commentsByPub[$pid] ?? [];
    }
    unset($row);

    return $rows;
}

/**
 * Busca comentários agrupados por publicação.
 *
 * @param array<int, int> $pubIds
 * @return array<int, array<int, array<string, mixed>>>
 */
function fetchCommentsForPublications(array $pubIds): array
{
    if (!$pubIds) {
        return [];
    }
    $pdo = getPDO();
    $placeholders = implode(',', array_fill(0, count($pubIds), '?'));
    $sql = "
        SELECT
            cm.id,
            cm.id_publicacao,
            cm.id_usuario,
            cm.texto,
            cm.data_comentario,
            u.nome AS autor_nome
        FROM comentarios cm
        INNER JOIN usuarios u ON u.id_usuario = cm.id_usuario
        WHERE cm.id_publicacao IN ({$placeholders})
        ORDER BY cm.data_comentario ASC, cm.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($pubIds);

    $grouped = [];
    foreach ($stmt->fetchAll() as $comment) {
        $pid = (int) $comment['id_publicacao'];
        $grouped[$pid][] = $comment;
    }
    return $grouped;
}

/**
 * Estatísticas gerais para a página inicial.
 * @return array{perdidos: int, encontrados: int, comunidade: int}
 */
function fetchPlatformStats(): array
{
    $pdo = getPDO();
    $perdidos = (int) $pdo->query("SELECT COUNT(*) FROM publicacoes WHERE status = 'perdido'")->fetchColumn();
    $encontrados = (int) $pdo->query("SELECT COUNT(*) FROM publicacoes WHERE status = 'encontrado'")->fetchColumn();
    $comunidade = (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();

    return [
        'perdidos' => $perdidos,
        'encontrados' => $encontrados,
        'comunidade' => $comunidade,
    ];
}
