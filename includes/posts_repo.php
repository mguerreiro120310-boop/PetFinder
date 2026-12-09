<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Busca publicações com filtros, fotos (até 3) e comentários.
 *
 * @param array{
 *   especie?: string,
 *   cidade?: string,
 *   status?: string,
 *   ordem?: string,
 *   user_id?: int,
 *   publicacao_id?: int,
 *   apenas_recompensa?: bool,
 *   limit?: int
 * } $filters
 * @return array<int, array<string, mixed>>
 */
function fetchPublications(array $filters = [], ?int $viewerId = null): array
{
    $pdo = getPDO();
    $where = [];
    $params = [];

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
            COALESCE(NULLIF(p.tutor_nome, ''), u.nome, 'Responsável') AS tutor_nome,
            COALESCE(u.telefone, p.contato) AS tutor_telefone,
            (SELECT COUNT(*) FROM comentarios cm WHERE cm.id_publicacao = p.id_publicacao) AS total_comentarios
        FROM publicacoes p
        INNER JOIN animais a ON a.id_animal = p.id_animal
        LEFT JOIN usuarios u ON u.id_usuario = a.id_usuario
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
    $animalIds = array_map(static fn (array $r): int => (int) $r['id_animal'], $rows);

    $commentsByPub = fetchCommentsForPublications($pubIds);
    $photosByAnimal = fetchPhotosForAnimals($animalIds);

    foreach ($rows as &$row) {
        $pid = (int) $row['id_publicacao'];
        $aid = (int) $row['id_animal'];

        $row['contato'] = decryptSensitive($row['contato']);
        $row['tutor_telefone'] = decryptSensitive($row['tutor_telefone']);
        $row['oferece_recompensa'] = (bool) $row['oferece_recompensa'];
        $row['total_comentarios'] = (int) $row['total_comentarios'];
        $row['comentarios'] = $commentsByPub[$pid] ?? [];

        $dbPhotos = $photosByAnimal[$aid] ?? [];
        if ($dbPhotos) {
            $row['fotos'] = $dbPhotos;
            $row['foto_url'] = $dbPhotos[0];
        } else {
            $fallback = resolvePhotoUrl($row['foto']);
            $row['fotos'] = [$fallback];
            $row['foto_url'] = $fallback;
        }
    }
    unset($row);

    return $rows;
}

/**
 * Busca URLs das fotos armazenadas no banco agrupadas por animal (até 3 por animal).
 *
 * @param array<int, int> $animalIds
 * @return array<int, array<int, string>>
 */
function fetchPhotosForAnimals(array $animalIds): array
{
    if (!$animalIds) {
        return [];
    }
    $pdo = getPDO();
    $placeholders = implode(',', array_fill(0, count($animalIds), '?'));
    $sql = "
        SELECT id_foto, id_animal
        FROM animal_fotos
        WHERE id_animal IN ({$placeholders})
        ORDER BY ordem ASC, id_foto ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($animalIds);

    $grouped = [];
    foreach ($stmt->fetchAll() as $row) {
        $aid = (int) $row['id_animal'];
        $grouped[$aid][] = baseUrl('foto.php?id=' . (int) $row['id_foto']);
    }
    return $grouped;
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
            COALESCE(NULLIF(cm.autor_nome, ''), u.nome, 'Visitante') AS autor_nome
        FROM comentarios cm
        LEFT JOIN usuarios u ON u.id_usuario = cm.id_usuario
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
 * Estatísticas gerais para a página inicial e painel admin.
 * @return array{
 *   total: int, perdidos: int, encontrados: int, com_recompensa: int,
 *   comunidade: int, comentarios: int, fotos_total: int, fotos_bytes: int,
 *   cachorros: int, gatos: int, outros: int
 * }
 */
function fetchPlatformStats(): array
{
    $pdo = getPDO();
    $perdidos = (int) $pdo->query("SELECT COUNT(*) FROM publicacoes WHERE status = 'perdido'")->fetchColumn();
    $encontrados = (int) $pdo->query("SELECT COUNT(*) FROM publicacoes WHERE status = 'encontrado'")->fetchColumn();
    $comRecompensa = (int) $pdo->query("SELECT COUNT(*) FROM publicacoes WHERE oferece_recompensa = 1 AND status = 'perdido'")->fetchColumn();
    $comunidade = (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    $comentarios = (int) $pdo->query('SELECT COUNT(*) FROM comentarios')->fetchColumn();
    $fotosRow = $pdo->query('SELECT COUNT(*) AS qtd, COALESCE(SUM(OCTET_LENGTH(dados)), 0) AS bytes FROM animal_fotos')->fetch() ?: ['qtd' => 0, 'bytes' => 0];
    $cachorros = (int) $pdo->query("SELECT COUNT(*) FROM animais WHERE especie = 'Cachorro'")->fetchColumn();
    $gatos = (int) $pdo->query("SELECT COUNT(*) FROM animais WHERE especie = 'Gato'")->fetchColumn();
    $outros = (int) $pdo->query("SELECT COUNT(*) FROM animais WHERE especie = 'Outro'")->fetchColumn();

    return [
        'total' => $perdidos + $encontrados,
        'perdidos' => $perdidos,
        'encontrados' => $encontrados,
        'com_recompensa' => $comRecompensa,
        'comunidade' => $comunidade,
        'comentarios' => $comentarios,
        'fotos_total' => (int) $fotosRow['qtd'],
        'fotos_bytes' => (int) $fotosRow['bytes'],
        'cachorros' => $cachorros,
        'gatos' => $gatos,
        'outros' => $outros,
    ];
}
