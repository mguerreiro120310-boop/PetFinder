<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$pdo = getPDO();
$errors = [];

// Logout do administrador
if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    logoutAdmin();
    setFlash('success', 'Sessão administrativa encerrada.');
    header('Location: ' . baseUrl('admin.php'));
    exit;
}

// Login do painel administrativo (único login do sistema)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_login') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sessão expirada. Recarregue a página.';
    } else {
        $attemptState = $_SESSION['admin_login_attempts'] ?? ['count' => 0, 'locked_until' => 0];
        if (($attemptState['locked_until'] ?? 0) > time()) {
            $wait = $attemptState['locked_until'] - time();
            $errors[] = "Muitas tentativas inválidas. Aguarde {$wait} segundos.";
        } else {
            $admUser = trim((string) ($_POST['admin_user'] ?? ''));
            $admPass = (string) ($_POST['admin_pass'] ?? '');
            if (verifyAdminCredentials($admUser, $admPass)) {
                unset($_SESSION['admin_login_attempts']);
                loginAdmin();
                setFlash('success', 'Bem-vindo ao Painel Administrativo do PetFinder.');
                header('Location: ' . baseUrl('admin.php'));
                exit;
            }
            $count = (int) ($attemptState['count'] ?? 0) + 1;
            $_SESSION['admin_login_attempts'] = [
                'count' => $count,
                'locked_until' => $count >= 5 ? time() + 60 : 0,
            ];
            $errors[] = 'Usuário ou senha de administrador inválidos (verifique PETFINDER_ADMIN_PASS no servidor).';
        }
    }
}

$isAdminAuth = isAdmin();

// Exportação CSV para relatórios (somente admin)
if ($isAdminAuth && ($_GET['export'] ?? '') === 'csv') {
    $allPubs = fetchPublications(['ordem' => 'recentes']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="petfinder_alertas_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID', 'Animal', 'Espécie', 'Raça', 'Cor', 'Porte', 'Status', 'Responsável', 'Contato', 'Localização', 'Desaparecimento', 'Recompensa', 'Publicado em'], ';');
    foreach ($allPubs as $p) {
        fputcsv($out, [
            $p['id_publicacao'],
            $p['animal_nome'],
            $p['especie'],
            $p['raca'],
            $p['cor'],
            $p['porte'],
            $p['status'],
            $p['tutor_nome'],
            $p['contato'],
            $p['localizacao'],
            formatDateBr($p['data_desaparecimento']),
            $p['oferece_recompensa'] ? ($p['recompensa_valor'] ?? 'Sim') : 'Não',
            formatDateTimeBr($p['data_publicacao']),
        ], ';');
    }
    fclose($out);
    exit;
}

// Ações administrativas POST
if ($isAdminAuth && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Token de segurança inválido. Tente novamente.');
        header('Location: ' . baseUrl('admin.php'));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $tabRedirect = in_array($_POST['tab'] ?? '', ['visao', 'publicacoes', 'comentarios', 'recompensas'], true)
        ? (string) $_POST['tab']
        : 'publicacoes';

    if ($action === 'toggle_status') {
        $pubId = (int) ($_POST['id_publicacao'] ?? 0);
        $newStatus = ($_POST['status'] ?? '') === 'encontrado' ? 'encontrado' : 'perdido';
        if ($pubId > 0) {
            $pdo->prepare('UPDATE publicacoes SET status = :s WHERE id_publicacao = :id')
                ->execute([':s' => $newStatus, ':id' => $pubId]);
            setFlash('success', "Status da publicação #{$pubId} atualizado para {$newStatus}.");
        }
    } elseif ($action === 'update_publication') {
        $pubId = (int) ($_POST['id_publicacao'] ?? 0);
        $animalId = (int) ($_POST['id_animal'] ?? 0);

        $tutorNome = trim((string) ($_POST['tutor_nome'] ?? ''));
        $contato = trim((string) ($_POST['contato'] ?? ''));
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $especie = (string) ($_POST['especie'] ?? 'Cachorro');
        $raca = trim((string) ($_POST['raca'] ?? '')) ?: 'Sem Raça Definida (SRD)';
        $cor = trim((string) ($_POST['cor'] ?? ''));
        $porte = (string) ($_POST['porte'] ?? 'Médio');
        $localizacao = trim((string) ($_POST['localizacao'] ?? ''));
        $dataDesap = trim((string) ($_POST['data_desaparecimento'] ?? ''));
        $status = ($_POST['status'] ?? '') === 'encontrado' ? 'encontrado' : 'perdido';
        $descricao = trim((string) ($_POST['descricao'] ?? ''));
        $ofereceRecompensa = ($_POST['oferece_recompensa'] ?? '0') === '1';
        $recompensaValor = trim((string) ($_POST['recompensa_valor'] ?? ''));
        $recompensaDetalhes = trim((string) ($_POST['recompensa_detalhes'] ?? ''));

        $valErrors = [];
        if ($err = validateCharLength($tutorNome, PF_LIMITS['user_name_min'], PF_LIMITS['user_name_max'], 'Nome do responsável')) $valErrors[] = $err;
        if ($err = validateCharLength($nome, PF_LIMITS['pet_name_min'], PF_LIMITS['pet_name_max'], 'Nome do animal')) $valErrors[] = $err;
        if (!in_array($especie, ['Cachorro', 'Gato', 'Outro'], true)) $valErrors[] = 'Espécie inválida.';
        if ($err = validateCharLength($raca, 1, PF_LIMITS['pet_breed_max'], 'Raça')) $valErrors[] = $err;
        if ($err = validateCharLength($cor, PF_LIMITS['pet_color_min'], PF_LIMITS['pet_color_max'], 'Cor')) $valErrors[] = $err;
        if (!in_array($porte, ['Pequeno', 'Médio', 'Grande'], true)) $valErrors[] = 'Porte inválido.';
        if ($err = validateCharLength($localizacao, PF_LIMITS['pet_location_min'], PF_LIMITS['pet_location_max'], 'Localização')) $valErrors[] = $err;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataDesap)) $valErrors[] = 'Data inválida.';
        if ($err = validateCharLength($descricao, PF_LIMITS['pet_desc_min'], PF_LIMITS['pet_desc_max'], 'Descrição')) $valErrors[] = $err;
        $digits = preg_replace('/\D+/', '', $contato) ?? '';
        if (strlen($digits) < 10 || strlen($digits) > 11) $valErrors[] = 'Telefone inválido (10 ou 11 dígitos).';
        if ($ofereceRecompensa && ($err = validateCharLength($recompensaValor, PF_LIMITS['reward_value_min'], PF_LIMITS['reward_value_max'], 'Valor da recompensa'))) {
            $valErrors[] = $err;
        }
        if ($ofereceRecompensa && $recompensaDetalhes !== '' && ($err = validateCharLength($recompensaDetalhes, 1, PF_LIMITS['reward_details_max'], 'Detalhes da recompensa'))) {
            $valErrors[] = $err;
        }

        if ($valErrors || $pubId <= 0 || $animalId <= 0) {
            setFlash('error', implode(' ', $valErrors ?: ['Publicação inválida.']));
            header('Location: ' . baseUrl("admin.php?tab=publicacoes&edit_pub={$pubId}"));
            exit;
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE animais SET nome = :nome, especie = :especie, raca = :raca, cor = :cor, porte = :porte, descricao = :desc WHERE id_animal = :aid'
            )->execute([
                ':nome' => $nome,
                ':especie' => $especie,
                ':raca' => $raca,
                ':cor' => $cor,
                ':porte' => $porte,
                ':desc' => $descricao,
                ':aid' => $animalId,
            ]);

            $pdo->prepare(
                'UPDATE publicacoes
                 SET tutor_nome = :tutor, localizacao = :loc, contato = :contato,
                     data_desaparecimento = :data_desap, status = :status,
                     oferece_recompensa = :rec, recompensa_valor = :rec_val, recompensa_detalhes = :rec_det
                 WHERE id_publicacao = :pid'
            )->execute([
                ':tutor' => $tutorNome,
                ':loc' => $localizacao,
                ':contato' => encryptSensitive($contato),
                ':data_desap' => $dataDesap,
                ':status' => $status,
                ':rec' => $ofereceRecompensa ? 1 : 0,
                ':rec_val' => $ofereceRecompensa ? $recompensaValor : null,
                ':rec_det' => ($ofereceRecompensa && $recompensaDetalhes !== '') ? $recompensaDetalhes : null,
                ':pid' => $pubId,
            ]);

            // Upload opcional de novas fotos (respeitando o limite máximo de 3 fotos)
            $files = $_FILES['novas_fotos'] ?? null;
            if ($files && isset($files['name']) && is_array($files['name'])) {
                $existingCount = (int) $pdo->query("SELECT COUNT(*) FROM animal_fotos WHERE id_animal = {$animalId}")->fetchColumn();
                $slots = max(0, 3 - $existingCount);
                $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $stmtFoto = $pdo->prepare('INSERT INTO animal_fotos (id_animal, ordem, mime_type, dados) VALUES (:aid, :ordem, :mime, :dados)');

                foreach ($files['error'] as $idx => $errCode) {
                    if ($slots <= 0) break;
                    if ((int) $errCode !== UPLOAD_ERR_OK) continue;
                    $tmp = (string) ($files['tmp_name'][$idx] ?? '');
                    $size = (int) ($files['size'][$idx] ?? 0);
                    if ($tmp === '' || !is_uploaded_file($tmp) || $size > 5 * 1024 * 1024) continue;
                    $mime = (string) $finfo->file($tmp);
                    if (!in_array($mime, $allowedMimes, true)) continue;
                    $processed = compressImageForDb($tmp, $mime);
                    if ($processed['data'] === '') continue;

                    $existingCount++;
                    $stmtFoto->bindValue(':aid', $animalId, PDO::PARAM_INT);
                    $stmtFoto->bindValue(':ordem', $existingCount, PDO::PARAM_INT);
                    $stmtFoto->bindValue(':mime', $processed['mime'], PDO::PARAM_STR);
                    $stmtFoto->bindValue(':dados', $processed['data'], PDO::PARAM_LOB);
                    $stmtFoto->execute();
                    $newFotoId = (int) $pdo->lastInsertId();
                    if ($existingCount === 1) {
                        $pdo->prepare('UPDATE animais SET foto = :f WHERE id_animal = :aid')
                            ->execute([':f' => 'foto.php?id=' . $newFotoId, ':aid' => $animalId]);
                    }
                    $slots--;
                }
            }

            $pdo->commit();
            setFlash('success', "Publicação #{$pubId} ({$nome}) atualizada com sucesso!");
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('[PetFinder Admin] Erro ao atualizar publicação: ' . $e->getMessage());
            setFlash('error', 'Erro ao atualizar publicação.');
        }

        header('Location: ' . baseUrl('admin.php?tab=publicacoes'));
        exit;
    } elseif ($action === 'delete_photo') {
        $fotoId = (int) ($_POST['id_foto'] ?? 0);
        $pubId = (int) ($_POST['id_publicacao'] ?? 0);
        if ($fotoId > 0) {
            $pdo->prepare('DELETE FROM animal_fotos WHERE id_foto = :fid')->execute([':fid' => $fotoId]);
            setFlash('success', 'Foto removida.');
        }
        header('Location: ' . baseUrl("admin.php?tab=publicacoes&edit_pub={$pubId}"));
        exit;
    } elseif ($action === 'delete_publication') {
        $animalId = (int) ($_POST['id_animal'] ?? 0);
        if ($animalId > 0) {
            $pdo->prepare('DELETE FROM animais WHERE id_animal = :aid')->execute([':aid' => $animalId]);
            setFlash('success', 'Publicação removida com sucesso.');
        }
    } elseif ($action === 'update_comment') {
        $commentId = (int) ($_POST['id_comentario'] ?? 0);
        $autorNome = trim((string) ($_POST['autor_nome'] ?? ''));
        $texto = trim((string) ($_POST['texto'] ?? ''));
        $err1 = validateCharLength($autorNome, PF_LIMITS['user_name_min'], PF_LIMITS['user_name_max'], 'Autor');
        $err2 = validateCharLength($texto, PF_LIMITS['comment_min'], PF_LIMITS['comment_max'], 'Comentário');
        if ($commentId <= 0 || $err1 || $err2) {
            setFlash('error', $err1 ?: ($err2 ?: 'Comentário inválido.'));
            header('Location: ' . baseUrl("admin.php?tab=comentarios&edit_comment={$commentId}"));
            exit;
        }
        $pdo->prepare('UPDATE comentarios SET autor_nome = :autor, texto = :texto WHERE id = :id')
            ->execute([':autor' => $autorNome, ':texto' => $texto, ':id' => $commentId]);
        setFlash('success', "Comentário #{$commentId} atualizado.");
        header('Location: ' . baseUrl('admin.php?tab=comentarios'));
        exit;
    } elseif ($action === 'delete_comment') {
        $commentId = (int) ($_POST['id_comentario'] ?? 0);
        if ($commentId > 0) {
            $pdo->prepare('DELETE FROM comentarios WHERE id = :id')->execute([':id' => $commentId]);
            setFlash('success', 'Comentário removido com sucesso.');
        }
    } elseif ($action === 'remove_reward') {
        $pubId = (int) ($_POST['id_publicacao'] ?? 0);
        if ($pubId > 0) {
            $pdo->prepare('UPDATE publicacoes SET oferece_recompensa = 0, recompensa_valor = NULL, recompensa_detalhes = NULL WHERE id_publicacao = :id')
                ->execute([':id' => $pubId]);
            setFlash('success', 'Recompensa removida da publicação.');
        }
    }

    header('Location: ' . baseUrl('admin.php?tab=' . $tabRedirect));
    exit;
}

$activeTab = in_array($_GET['tab'] ?? '', ['visao', 'publicacoes', 'comentarios', 'recompensas'], true)
    ? (string) $_GET['tab']
    : 'visao';

$editPubId = (int) ($_GET['edit_pub'] ?? 0);
$editCommentId = (int) ($_GET['edit_comment'] ?? 0);
if ($editPubId > 0) {
    $activeTab = 'publicacoes';
} elseif ($editCommentId > 0) {
    $activeTab = 'comentarios';
}

$currentPage = 'admin.php';
$pageTitle = 'Painel Administrativo — PetFinder';
require_once __DIR__ . '/includes/header.php';
?>

<?php if (!$isAdminAuth): ?>
  <main class="container">
    <div class="auth-wrapper">
      <div class="card">
        <div style="text-align:center;margin-bottom:20px;">
          <span class="badge badge-found">Acesso Restrito</span>
          <h1 style="margin:10px 0 6px;font-size:1.55rem;">Painel do Administrador</h1>
          <p style="margin:0;color:var(--text-muted);font-size:0.92rem;">
            Entre com as credenciais de administração para editar, moderar e acompanhar o PetFinder.
          </p>
        </div>

        <?php if ($errors): ?>
          <div class="alert alert-error" style="margin-bottom:16px;flex-direction:column;align-items:flex-start;">
            <?php foreach ($errors as $err): ?>
              <div>• <?= e($err) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" class="form-grid">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="action" value="admin_login">

          <div class="form-group">
            <label class="form-label" for="adm-user">Usuário administrador</label>
            <input class="form-control" id="adm-user" type="text" name="admin_user" value="admin" maxlength="60" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="adm-pass">Senha</label>
            <input class="form-control" id="adm-pass" type="password" name="admin_pass" maxlength="100" placeholder="Senha do administrador" required>
          </div>

          <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">Entrar no Dashboard</button>
        </form>
      </div>
    </div>
  </main>
<?php else: ?>
  <?php
  $stats = fetchPlatformStats();
  $recoveryRate = $stats['total'] > 0 ? round(($stats['encontrados'] / $stats['total']) * 100) : 0;
  $fotosMb = $stats['fotos_bytes'] >= 1048576
      ? number_format($stats['fotos_bytes'] / 1048576, 2, ',', '.') . ' MB'
      : number_format($stats['fotos_bytes'] / 1024, 0, ',', '.') . ' KB';

  $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, PF_LIMITS['search_max'], 'UTF-8');
  $statusFilter = trim((string) ($_GET['status'] ?? ''));
  $especieFilter = trim((string) ($_GET['especie'] ?? ''));

  $publications = fetchPublications([
      'cidade' => $search,
      'status' => $statusFilter,
      'especie' => $especieFilter,
      'ordem' => 'recentes',
  ]);

  $rewardPublications = fetchPublications([
      'apenas_recompensa' => true,
      'ordem' => 'recentes',
  ]);

  $comments = $pdo->query("
      SELECT cm.id, cm.texto, cm.data_comentario, cm.id_publicacao,
             COALESCE(NULLIF(cm.autor_nome, ''), u.nome, 'Visitante') AS autor_nome,
             a.nome AS animal_nome
      FROM comentarios cm
      LEFT JOIN usuarios u ON u.id_usuario = cm.id_usuario
      INNER JOIN publicacoes p ON p.id_publicacao = cm.id_publicacao
      INNER JOIN animais a ON a.id_animal = p.id_animal
      ORDER BY cm.data_comentario DESC
      LIMIT 150
  ")->fetchAll();

  $editingPub = null;
  $editingPhotos = [];
  if ($editPubId > 0) {
      $found = fetchPublications(['publicacao_id' => $editPubId]);
      $editingPub = $found[0] ?? null;
      if ($editingPub) {
          $pStmt = $pdo->prepare('SELECT id_foto, ordem FROM animal_fotos WHERE id_animal = :aid ORDER BY ordem ASC, id_foto ASC');
          $pStmt->execute([':aid' => (int) $editingPub['id_animal']]);
          $editingPhotos = $pStmt->fetchAll();
      }
  }

  $editingComment = null;
  if ($editCommentId > 0) {
      $cStmt = $pdo->prepare("
          SELECT cm.id, cm.texto, COALESCE(NULLIF(cm.autor_nome, ''), u.nome, 'Visitante') AS autor_nome
          FROM comentarios cm
          LEFT JOIN usuarios u ON u.id_usuario = cm.id_usuario
          WHERE cm.id = :id LIMIT 1
      ");
      $cStmt->execute([':id' => $editCommentId]);
      $editingComment = $cStmt->fetch() ?: null;
  }
  ?>

  <main class="container" style="padding: 26px 14px 60px;">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:20px;">
      <div>
        <span class="badge badge-found">Administração PetFinder</span>
        <h1 style="margin:8px 0 4px;font-size:1.7rem;">Dashboard Administrativo</h1>
        <p style="margin:0;color:var(--text-muted);font-size:0.92rem;">
          Gerencie alertas, edite informações, modere comentários e acompanhe estatísticas em tempo real.
        </p>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a class="btn btn-orange btn-sm" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">+ Nova Publicação</a>
        <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('admin.php?export=csv')) ?>">Exportar CSV</a>
        <a class="btn btn-danger-outline btn-sm" href="<?= e(baseUrl('admin.php?logout=1')) ?>">Sair</a>
      </div>
    </div>

    <!-- KPI Cards -->
    <section class="admin-kpi-grid" aria-label="Resumo geral">
      <div class="stat-card">
        <div class="stat-value"><?= $stats['total'] ?></div>
        <div class="stat-label">Total de alertas</div>
      </div>
      <div class="stat-card">
        <div class="stat-value orange"><?= $stats['perdidos'] ?></div>
        <div class="stat-label">Perdidos ativos</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?= $stats['encontrados'] ?></div>
        <div class="stat-label">Encontrados (<?= $recoveryRate ?>%)</div>
      </div>
      <div class="stat-card">
        <div class="stat-value" style="color:#92400e;"><?= $stats['com_recompensa'] ?></div>
        <div class="stat-label">Com recompensa</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?= $stats['comentarios'] ?></div>
        <div class="stat-label">Comentários</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?= $stats['fotos_total'] ?></div>
        <div class="stat-label">Fotos (<?= e($fotosMb) ?>)</div>
      </div>
    </section>

    <!-- Abas de navegação do Dashboard -->
    <div class="species-chips" style="margin: 22px 0 18px;">
      <a class="chip <?= $activeTab === 'visao' ? 'active' : '' ?>" href="<?= e(baseUrl('admin.php?tab=visao')) ?>">
        Visão Geral
      </a>
      <a class="chip <?= $activeTab === 'publicacoes' ? 'active' : '' ?>" href="<?= e(baseUrl('admin.php?tab=publicacoes')) ?>">
        Publicações (<?= $stats['total'] ?>)
      </a>
      <a class="chip <?= $activeTab === 'comentarios' ? 'active' : '' ?>" href="<?= e(baseUrl('admin.php?tab=comentarios')) ?>">
        Comentários (<?= count($comments) ?>)
      </a>
      <a class="chip <?= $activeTab === 'recompensas' ? 'active' : '' ?>" href="<?= e(baseUrl('admin.php?tab=recompensas')) ?>">
        Recompensas (<?= count($rewardPublications) ?>)
      </a>
    </div>

    <?php if ($activeTab === 'visao'): ?>
      <?php
      $speciesTotal = max(1, $stats['cachorros'] + $stats['gatos'] + $stats['outros']);
      $dogPct = round(($stats['cachorros'] / $speciesTotal) * 100);
      $catPct = round(($stats['gatos'] / $speciesTotal) * 100);
      $otherPct = round(($stats['outros'] / $speciesTotal) * 100);
      $lostPct = $stats['total'] > 0 ? round(($stats['perdidos'] / $stats['total']) * 100) : 0;
      ?>
      <div class="admin-analytics-grid">
        <div class="card">
          <h2 style="margin:0 0 14px;font-size:1.1rem;">Distribuição por Espécie</h2>
          <div class="admin-bar-list">
            <div class="admin-bar-item">
              <div class="admin-bar-head"><span>Cachorros</span><strong><?= $stats['cachorros'] ?> (<?= $dogPct ?>%)</strong></div>
              <div class="admin-bar-track"><div class="admin-bar-fill green" style="width:<?= $dogPct ?>%;"></div></div>
            </div>
            <div class="admin-bar-item">
              <div class="admin-bar-head"><span>Gatos</span><strong><?= $stats['gatos'] ?> (<?= $catPct ?>%)</strong></div>
              <div class="admin-bar-track"><div class="admin-bar-fill orange" style="width:<?= $catPct ?>%;"></div></div>
            </div>
            <div class="admin-bar-item">
              <div class="admin-bar-head"><span>Outros animais</span><strong><?= $stats['outros'] ?> (<?= $otherPct ?>%)</strong></div>
              <div class="admin-bar-track"><div class="admin-bar-fill amber" style="width:<?= $otherPct ?>%;"></div></div>
            </div>
          </div>
        </div>

        <div class="card">
          <h2 style="margin:0 0 14px;font-size:1.1rem;">Status dos Reencontros</h2>
          <div class="admin-bar-list">
            <div class="admin-bar-item">
              <div class="admin-bar-head"><span>Animais perdidos</span><strong><?= $stats['perdidos'] ?> (<?= $lostPct ?>%)</strong></div>
              <div class="admin-bar-track"><div class="admin-bar-fill orange" style="width:<?= $lostPct ?>%;"></div></div>
            </div>
            <div class="admin-bar-item">
              <div class="admin-bar-head"><span>Animais encontrados</span><strong><?= $stats['encontrados'] ?> (<?= $recoveryRate ?>%)</strong></div>
              <div class="admin-bar-track"><div class="admin-bar-fill green" style="width:<?= $recoveryRate ?>%;"></div></div>
            </div>
          </div>
          <div style="margin-top:16px;font-size:0.84rem;color:var(--text-muted);">
            Armazenamento de fotos no MySQL: <strong><?= e($fotosMb) ?></strong> (<?= $stats['fotos_total'] ?> imagens salvas).
          </div>
        </div>
      </div>

      <div class="card" style="margin-top:18px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap;">
          <h2 style="margin:0;font-size:1.1rem;">Últimas publicações</h2>
          <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('admin.php?tab=publicacoes')) ?>">Gerenciar todas</a>
        </div>
        <div style="display:flex;flex-direction:column;gap:10px;">
          <?php foreach (array_slice($publications, 0, 5) as $pub): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px;border:1px solid var(--border);border-radius:12px;flex-wrap:wrap;">
              <div class="admin-pet-cell">
                <img src="<?= e($pub['foto_url']) ?>" alt="<?= e($pub['animal_nome']) ?>" class="admin-thumb" width="56" height="56">
                <div>
                  <strong><?= e($pub['animal_nome']) ?></strong> • <span class="admin-muted"><?= e($pub['localizacao']) ?></span>
                  <div class="admin-muted">Responsável: <?= e($pub['tutor_nome']) ?> • <?= e($pub['contato']) ?></div>
                </div>
              </div>
              <div style="display:flex;gap:8px;align-items:center;">
                <?php if ($pub['status'] === 'encontrado'): ?>
                  <span class="badge badge-found"><span class="badge-dot"></span>Encontrado</span>
                <?php else: ?>
                  <span class="badge badge-lost"><span class="badge-dot"></span>Perdido</span>
                <?php endif; ?>
                <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('admin.php?tab=publicacoes&edit_pub=' . (int) $pub['id_publicacao'])) ?>">Editar</a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

    <?php elseif ($activeTab === 'publicacoes'): ?>
      <?php if ($editingPub): ?>
        <!-- Formulário completo de edição de publicação -->
        <div class="card" style="margin-bottom:22px;border-color:var(--green-500);">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
            <h2 style="margin:0;font-size:1.25rem;">Editando Publicação #<?= (int) $editingPub['id_publicacao'] ?> — <?= e($editingPub['animal_nome']) ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('admin.php?tab=publicacoes')) ?>">Cancelar edição</a>
          </div>

          <!-- Fotos atuais com remoção individual -->
          <?php if ($editingPhotos): ?>
            <div style="margin-bottom:16px;">
              <div class="form-label" style="margin-bottom:8px;">Fotos salvas no banco (<?= count($editingPhotos) ?> / 3)</div>
              <div style="display:flex;flex-wrap:wrap;gap:12px;">
                <?php foreach ($editingPhotos as $ep): ?>
                  <div style="display:flex;flex-direction:column;align-items:center;gap:6px;padding:8px;border:1px solid var(--border);border-radius:12px;">
                    <img src="<?= e(baseUrl('foto.php?id=' . (int) $ep['id_foto'])) ?>" alt="Foto" width="90" height="90" style="width:90px;height:90px;object-fit:cover;border-radius:8px;">
                    <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" onsubmit="return confirm('Remover esta foto?');" style="margin:0;">
                      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                      <input type="hidden" name="action" value="delete_photo">
                      <input type="hidden" name="id_foto" value="<?= (int) $ep['id_foto'] ?>">
                      <input type="hidden" name="id_publicacao" value="<?= (int) $editingPub['id_publicacao'] ?>">
                      <button type="submit" class="btn btn-danger-outline btn-sm">Remover</button>
                    </form>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>

          <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" enctype="multipart/form-data" class="form-grid">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="update_publication">
            <input type="hidden" name="id_publicacao" value="<?= (int) $editingPub['id_publicacao'] ?>">
            <input type="hidden" name="id_animal" value="<?= (int) $editingPub['id_animal'] ?>">

            <div class="form-grid form-grid-2">
              <div class="form-group">
                <label class="form-label">Nome do responsável *</label>
                <input class="form-control" type="text" name="tutor_nome" minlength="<?= PF_LIMITS['user_name_min'] ?>" maxlength="<?= PF_LIMITS['user_name_max'] ?>" value="<?= e($editingPub['tutor_nome']) ?>" required>
              </div>
              <div class="form-group">
                <label class="form-label">Telefone / Contato *</label>
                <input class="form-control" type="text" name="contato" data-phone-mask maxlength="<?= PF_LIMITS['user_phone_max'] ?>" value="<?= e($editingPub['contato']) ?>" required>
              </div>
            </div>

            <div class="form-grid form-grid-2">
              <div class="form-group">
                <label class="form-label">Nome do animal *</label>
                <input class="form-control" type="text" name="nome" minlength="<?= PF_LIMITS['pet_name_min'] ?>" maxlength="<?= PF_LIMITS['pet_name_max'] ?>" value="<?= e($editingPub['animal_nome']) ?>" required>
              </div>
              <div class="form-group">
                <label class="form-label">Espécie *</label>
                <select class="form-control" name="especie">
                  <?php foreach (['Cachorro', 'Gato', 'Outro'] as $opt): ?>
                    <option value="<?= e($opt) ?>" <?= $editingPub['especie'] === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div class="form-grid form-grid-2">
              <div class="form-group">
                <label class="form-label">Raça</label>
                <input class="form-control" type="text" name="raca" maxlength="<?= PF_LIMITS['pet_breed_max'] ?>" value="<?= e($editingPub['raca']) ?>">
              </div>
              <div class="form-group">
                <label class="form-label">Cor predominante *</label>
                <input class="form-control" type="text" name="cor" minlength="<?= PF_LIMITS['pet_color_min'] ?>" maxlength="<?= PF_LIMITS['pet_color_max'] ?>" value="<?= e($editingPub['cor']) ?>" required>
              </div>
            </div>

            <div class="form-grid form-grid-2">
              <div class="form-group">
                <label class="form-label">Porte *</label>
                <select class="form-control" name="porte">
                  <?php foreach (['Pequeno', 'Médio', 'Grande'] as $pOpt): ?>
                    <option value="<?= e($pOpt) ?>" <?= $editingPub['porte'] === $pOpt ? 'selected' : '' ?>><?= e($pOpt) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Status *</label>
                <select class="form-control" name="status">
                  <option value="perdido" <?= $editingPub['status'] === 'perdido' ? 'selected' : '' ?>>Perdido</option>
                  <option value="encontrado" <?= $editingPub['status'] === 'encontrado' ? 'selected' : '' ?>>Encontrado</option>
                </select>
              </div>
            </div>

            <div class="form-grid form-grid-2">
              <div class="form-group">
                <label class="form-label">Localização *</label>
                <input class="form-control" type="text" name="localizacao" minlength="<?= PF_LIMITS['pet_location_min'] ?>" maxlength="<?= PF_LIMITS['pet_location_max'] ?>" value="<?= e($editingPub['localizacao']) ?>" required>
              </div>
              <div class="form-group">
                <label class="form-label">Data do desaparecimento *</label>
                <input class="form-control" type="date" name="data_desaparecimento" value="<?= e($editingPub['data_desaparecimento']) ?>" required>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">Descrição *</label>
              <textarea class="form-control" name="descricao" minlength="<?= PF_LIMITS['pet_desc_min'] ?>" maxlength="<?= PF_LIMITS['pet_desc_max'] ?>" required><?= e($editingPub['descricao']) ?></textarea>
            </div>

            <div class="form-grid form-grid-2">
              <div class="form-group">
                <label class="form-label">Oferece recompensa?</label>
                <select class="form-control" name="oferece_recompensa">
                  <option value="0" <?= !$editingPub['oferece_recompensa'] ? 'selected' : '' ?>>Não</option>
                  <option value="1" <?= $editingPub['oferece_recompensa'] ? 'selected' : '' ?>>Sim</option>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Valor da recompensa</label>
                <input class="form-control" type="text" name="recompensa_valor" maxlength="<?= PF_LIMITS['reward_value_max'] ?>" value="<?= e($editingPub['recompensa_valor'] ?? '') ?>" placeholder="Ex.: R$ 300,00">
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">Detalhes da recompensa</label>
              <input class="form-control" type="text" name="recompensa_detalhes" maxlength="<?= PF_LIMITS['reward_details_max'] ?>" value="<?= e($editingPub['recompensa_detalhes'] ?? '') ?>">
            </div>

            <?php if (count($editingPhotos) < 3): ?>
              <div class="form-group">
                <label class="form-label">Adicionar novas fotos (restam <?= 3 - count($editingPhotos) ?> vaga(s))</label>
                <input class="form-control" type="file" name="novas_fotos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
              </div>
            <?php endif; ?>

            <div style="display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;">
              <a class="btn btn-outline" href="<?= e(baseUrl('admin.php?tab=publicacoes')) ?>">Cancelar</a>
              <button type="submit" class="btn btn-primary btn-lg">Salvar alterações</button>
            </div>
          </form>
        </div>
      <?php endif; ?>

      <form class="filter-panel filter-inputs" method="GET" action="<?= e(baseUrl('admin.php')) ?>">
        <input type="hidden" name="tab" value="publicacoes">
        <input class="form-control" type="text" name="q" maxlength="<?= PF_LIMITS['search_max'] ?>" value="<?= e($search) ?>" placeholder="Buscar por animal, cidade ou raça...">
        <select class="form-control" name="especie">
          <option value="" <?= $especieFilter === '' ? 'selected' : '' ?>>Todas as espécies</option>
          <option value="Cachorro" <?= $especieFilter === 'Cachorro' ? 'selected' : '' ?>>Cachorros</option>
          <option value="Gato" <?= $especieFilter === 'Gato' ? 'selected' : '' ?>>Gatos</option>
          <option value="Outro" <?= $especieFilter === 'Outro' ? 'selected' : '' ?>>Outros</option>
        </select>
        <select class="form-control" name="status">
          <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>Todos os status</option>
          <option value="perdido" <?= $statusFilter === 'perdido' ? 'selected' : '' ?>>Perdidos</option>
          <option value="encontrado" <?= $statusFilter === 'encontrado' ? 'selected' : '' ?>>Encontrados</option>
        </select>
        <button type="submit" class="btn btn-primary">Filtrar</button>
      </form>

      <div class="card admin-table-wrap">
        <?php if (empty($publications)): ?>
          <p style="margin:0;color:var(--text-muted);text-align:center;padding:24px 0;">Nenhuma publicação encontrada.</p>
        <?php else: ?>
          <table class="admin-table">
            <thead>
              <tr>
                <th>Animal</th>
                <th>Responsável &amp; Contato</th>
                <th>Local &amp; Data</th>
                <th>Status</th>
                <th>Ações</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($publications as $pub): ?>
                <?php $isFound = $pub['status'] === 'encontrado'; ?>
                <tr>
                  <td data-label="Animal">
                    <div class="admin-pet-cell">
                      <img src="<?= e($pub['foto_url']) ?>" alt="<?= e($pub['animal_nome']) ?>" class="admin-thumb" width="56" height="56">
                      <div class="admin-pet-info">
                        <strong class="admin-pet-name"><?= e($pub['animal_nome']) ?></strong>
                        <div class="admin-muted">
                          <?= e($pub['especie']) ?> • <?= count($pub['fotos']) ?> foto(s)
                        </div>
                        <?php if ($pub['oferece_recompensa'] && !$isFound): ?>
                          <span class="badge badge-reward admin-reward-pill">
                            <?= e($pub['recompensa_valor']) ?>
                          </span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td data-label="Responsável &amp; Contato">
                    <div class="admin-contact-cell">
                      <strong><?= e($pub['tutor_nome']) ?></strong>
                      <div class="admin-phone"><?= e($pub['contato']) ?></div>
                    </div>
                  </td>
                  <td data-label="Local &amp; Data">
                    <div class="admin-loc-cell">
                      <div><?= e($pub['localizacao']) ?></div>
                      <div class="admin-muted">Desap.: <?= e(formatDateBr($pub['data_desaparecimento'])) ?></div>
                    </div>
                  </td>
                  <td data-label="Status">
                    <?php if ($isFound): ?>
                      <span class="badge badge-found"><span class="badge-dot"></span>Encontrado</span>
                    <?php else: ?>
                      <span class="badge badge-lost"><span class="badge-dot"></span>Perdido</span>
                    <?php endif; ?>
                  </td>
                  <td data-label="Ações">
                    <div class="admin-actions-cell">
                      <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('admin.php?tab=publicacoes&edit_pub=' . (int) $pub['id_publicacao'])) ?>">Editar</a>
                      <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('publicacao.php?id=' . (int) $pub['id_publicacao'])) ?>" target="_blank">Ver</a>
                      <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="tab" value="publicacoes">
                        <input type="hidden" name="action" value="toggle_status">
                        <input type="hidden" name="id_publicacao" value="<?= (int) $pub['id_publicacao'] ?>">
                        <input type="hidden" name="status" value="<?= $isFound ? 'perdido' : 'encontrado' ?>">
                        <button type="submit" class="btn btn-primary btn-sm">
                          <?= $isFound ? 'Reabrir' : 'Encontrado' ?>
                        </button>
                      </form>
                      <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" onsubmit="return confirm('Excluir esta publicação permanentemente?');" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="tab" value="publicacoes">
                        <input type="hidden" name="action" value="delete_publication">
                        <input type="hidden" name="id_animal" value="<?= (int) $pub['id_animal'] ?>">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Excluir</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

    <?php elseif ($activeTab === 'comentarios'): ?>
      <?php if ($editingComment): ?>
        <div class="card" style="margin-bottom:20px;border-color:var(--green-500);">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;">
            <h2 style="margin:0;font-size:1.15rem;">Editando Comentário #<?= (int) $editingComment['id'] ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('admin.php?tab=comentarios')) ?>">Cancelar</a>
          </div>
          <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" class="form-grid">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="update_comment">
            <input type="hidden" name="id_comentario" value="<?= (int) $editingComment['id'] ?>">

            <div class="form-group">
              <label class="form-label">Nome do autor</label>
              <input class="form-control" type="text" name="autor_nome" minlength="<?= PF_LIMITS['user_name_min'] ?>" maxlength="<?= PF_LIMITS['user_name_max'] ?>" value="<?= e($editingComment['autor_nome']) ?>" required>
            </div>
            <div class="form-group">
              <label class="form-label">Texto do comentário</label>
              <textarea class="form-control" name="texto" minlength="<?= PF_LIMITS['comment_min'] ?>" maxlength="<?= PF_LIMITS['comment_max'] ?>" required><?= e($editingComment['texto']) ?></textarea>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
              <a class="btn btn-outline" href="<?= e(baseUrl('admin.php?tab=comentarios')) ?>">Cancelar</a>
              <button type="submit" class="btn btn-primary">Salvar comentário</button>
            </div>
          </form>
        </div>
      <?php endif; ?>

      <div class="card admin-table-wrap">
        <?php if (empty($comments)): ?>
          <p style="margin:0;color:var(--text-muted);text-align:center;padding:24px 0;">Nenhum comentário registrado.</p>
        <?php else: ?>
          <table class="admin-table">
            <thead>
              <tr>
                <th>Autor</th>
                <th>Publicação</th>
                <th>Comentário</th>
                <th>Data</th>
                <th>Ações</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($comments as $cm): ?>
                <tr>
                  <td data-label="Autor"><strong><?= e($cm['autor_nome']) ?></strong></td>
                  <td data-label="Publicação">
                    <a href="<?= e(baseUrl('publicacao.php?id=' . (int) $cm['id_publicacao'])) ?>" style="color:var(--green-700);font-weight:600;">
                      <?= e($cm['animal_nome']) ?> (#<?= (int) $cm['id_publicacao'] ?>)
                    </a>
                  </td>
                  <td data-label="Comentário"><?= e($cm['texto']) ?></td>
                  <td data-label="Data" style="white-space:nowrap;font-size:0.82rem;color:var(--text-muted);"><?= e(formatDateTimeBr($cm['data_comentario'])) ?></td>
                  <td data-label="Ações">
                    <div class="admin-actions-cell">
                      <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('admin.php?tab=comentarios&edit_comment=' . (int) $cm['id'])) ?>">Editar</a>
                      <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" onsubmit="return confirm('Remover este comentário?');" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="tab" value="comentarios">
                        <input type="hidden" name="action" value="delete_comment">
                        <input type="hidden" name="id_comentario" value="<?= (int) $cm['id'] ?>">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Excluir</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

    <?php elseif ($activeTab === 'recompensas'): ?>
      <div class="card admin-table-wrap">
        <?php if (empty($rewardPublications)): ?>
          <p style="margin:0;color:var(--text-muted);text-align:center;padding:24px 0;">Nenhuma publicação com recompensa ativa.</p>
        <?php else: ?>
          <table class="admin-table">
            <thead>
              <tr>
                <th>Animal</th>
                <th>Recompensa</th>
                <th>Responsável</th>
                <th>Ações</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rewardPublications as $rp): ?>
                <tr>
                  <td data-label="Animal">
                    <div class="admin-pet-cell">
                      <img src="<?= e($rp['foto_url']) ?>" alt="<?= e($rp['animal_nome']) ?>" class="admin-thumb" width="56" height="56">
                      <div>
                        <strong><?= e($rp['animal_nome']) ?></strong>
                        <div class="admin-muted"><?= e($rp['localizacao']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td data-label="Recompensa">
                    <span class="badge badge-reward"><?= e($rp['recompensa_valor']) ?></span>
                    <?php if (!empty($rp['recompensa_detalhes'])): ?>
                      <div class="admin-muted" style="margin-top:4px;"><?= e($rp['recompensa_detalhes']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td data-label="Responsável">
                    <strong><?= e($rp['tutor_nome']) ?></strong>
                    <div class="admin-phone"><?= e($rp['contato']) ?></div>
                  </td>
                  <td data-label="Ações">
                    <div class="admin-actions-cell">
                      <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('admin.php?tab=publicacoes&edit_pub=' . (int) $rp['id_publicacao'])) ?>">Editar</a>
                      <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" onsubmit="return confirm('Remover a recompensa desta publicação?');" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="tab" value="recompensas">
                        <input type="hidden" name="action" value="remove_reward">
                        <input type="hidden" name="id_publicacao" value="<?= (int) $rp['id_publicacao'] ?>">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Remover</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </main>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
