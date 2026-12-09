<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/posts_repo.php';

$pdo = getPDO();
$errors = [];
$adminUrl = baseUrl('admin/');

// Logout do administrador
if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    logoutAdmin();
    setFlash('success', 'Sessão administrativa encerrada.');
    header('Location: ' . $adminUrl);
    exit;
}

// Login interno exclusivo do /admin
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
            $authed = authenticateAdmin($admUser, $admPass);
            if ($authed !== null) {
                unset($_SESSION['admin_login_attempts']);
                setFlash('success', 'Bem-vindo(a), ' . $authed['nome'] . '.');
                header('Location: ' . $adminUrl);
                exit;
            }
            $count = (int) ($attemptState['count'] ?? 0) + 1;
            $_SESSION['admin_login_attempts'] = [
                'count' => $count,
                'locked_until' => $count >= 5 ? time() + 60 : 0,
            ];
            $errors[] = 'Usuário/e-mail ou senha inválidos (ou conta desativada).';
        }
    }
}

$admin = currentAdmin();
$isAdminAuth = $admin !== null;

// Exportação CSV (somente admin autenticado)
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

// Ações POST administrativas com checagem de permissões granulares
if ($isAdminAuth && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Token de segurança inválido. Tente novamente.');
        header('Location: ' . $adminUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $tabRedirect = in_array($_POST['tab'] ?? '', ['visao', 'publicacoes', 'comentarios', 'recompensas', 'permissoes'], true)
        ? (string) $_POST['tab']
        : 'publicacoes';

    if ($action === 'toggle_status') {
        if (!adminCan('editar')) {
            setFlash('error', 'Você não tem permissão para editar publicações.');
        } else {
            $pubId = (int) ($_POST['id_publicacao'] ?? 0);
            $newStatus = ($_POST['status'] ?? '') === 'encontrado' ? 'encontrado' : 'perdido';
            if ($pubId > 0) {
                $pdo->prepare('UPDATE publicacoes SET status = :s WHERE id_publicacao = :id')
                    ->execute([':s' => $newStatus, ':id' => $pubId]);
                setFlash('success', "Status da publicação #{$pubId} atualizado para {$newStatus}.");
            }
        }
    } elseif ($action === 'update_publication') {
        if (!adminCan('editar')) {
            setFlash('error', 'Você não tem permissão para editar publicações.');
            header('Location: ' . $adminUrl . '?tab=publicacoes');
            exit;
        }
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
        if ($err = validatePastDate($dataDesap, 'Data do desaparecimento')) $valErrors[] = $err;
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
            header('Location: ' . $adminUrl . "?tab=publicacoes&edit_pub={$pubId}");
            exit;
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE animais SET nome = :nome, especie = :especie, raca = :raca, cor = :cor, porte = :porte, descricao = :desc WHERE id_animal = :aid'
            )->execute([
                ':nome' => $nome, ':especie' => $especie, ':raca' => $raca,
                ':cor' => $cor, ':porte' => $porte, ':desc' => $descricao, ':aid' => $animalId,
            ]);

            $pdo->prepare(
                'UPDATE publicacoes
                 SET tutor_nome = :tutor, localizacao = :loc, contato = :contato,
                     data_desaparecimento = :data_desap, status = :status,
                     oferece_recompensa = :rec, recompensa_valor = :rec_val, recompensa_detalhes = :rec_det
                 WHERE id_publicacao = :pid'
            )->execute([
                ':tutor' => $tutorNome, ':loc' => $localizacao, ':contato' => encryptSensitive($contato),
                ':data_desap' => $dataDesap, ':status' => $status,
                ':rec' => $ofereceRecompensa ? 1 : 0,
                ':rec_val' => $ofereceRecompensa ? $recompensaValor : null,
                ':rec_det' => ($ofereceRecompensa && $recompensaDetalhes !== '') ? $recompensaDetalhes : null,
                ':pid' => $pubId,
            ]);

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
            setFlash('success', "Publicação #{$pubId} ({$nome}) atualizada.");
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('[PetFinder Admin] Erro ao atualizar publicação: ' . $e->getMessage());
            setFlash('error', 'Erro ao atualizar publicação.');
        }

        header('Location: ' . $adminUrl . '?tab=publicacoes');
        exit;
    } elseif ($action === 'delete_photo') {
        if (adminCan('excluir')) {
            $fotoId = (int) ($_POST['id_foto'] ?? 0);
            $pubId = (int) ($_POST['id_publicacao'] ?? 0);
            if ($fotoId > 0) {
                $aidStmt = $pdo->prepare('SELECT id_animal FROM animal_fotos WHERE id_foto = :fid LIMIT 1');
                $aidStmt->execute([':fid' => $fotoId]);
                $aid = (int) $aidStmt->fetchColumn();

                $pdo->prepare('DELETE FROM animal_fotos WHERE id_foto = :fid')->execute([':fid' => $fotoId]);

                if ($aid > 0) {
                    $nextStmt = $pdo->prepare('SELECT id_foto FROM animal_fotos WHERE id_animal = :aid ORDER BY ordem ASC, id_foto ASC LIMIT 1');
                    $nextStmt->execute([':aid' => $aid]);
                    $nextId = (int) $nextStmt->fetchColumn();
                    $pdo->prepare('UPDATE animais SET foto = :f WHERE id_animal = :aid')
                        ->execute([':f' => 'foto.php?id=' . $nextId, ':aid' => $aid]);
                }
                setFlash('success', 'Foto removida.');
            }
            header('Location: ' . $adminUrl . "?tab=publicacoes&edit_pub={$pubId}");
            exit;
        }
        setFlash('error', 'Você não tem permissão para excluir fotos.');
    } elseif ($action === 'delete_publication') {
        if (!adminCan('excluir')) {
            setFlash('error', 'Você não tem permissão para excluir publicações.');
        } else {
            $animalId = (int) ($_POST['id_animal'] ?? 0);
            if ($animalId > 0) {
                $pdo->prepare('DELETE FROM animais WHERE id_animal = :aid')->execute([':aid' => $animalId]);
                setFlash('success', 'Publicação removida.');
            }
        }
    } elseif ($action === 'update_comment') {
        if (!adminCan('editar')) {
            setFlash('error', 'Você não tem permissão para editar comentários.');
        } else {
            $commentId = (int) ($_POST['id_comentario'] ?? 0);
            $autorNome = trim((string) ($_POST['autor_nome'] ?? ''));
            $texto = trim((string) ($_POST['texto'] ?? ''));
            $err1 = validateCharLength($autorNome, PF_LIMITS['user_name_min'], PF_LIMITS['user_name_max'], 'Autor');
            $err2 = validateCharLength($texto, PF_LIMITS['comment_min'], PF_LIMITS['comment_max'], 'Comentário');
            if ($commentId <= 0 || $err1 || $err2) {
                setFlash('error', $err1 ?: ($err2 ?: 'Comentário inválido.'));
                header('Location: ' . $adminUrl . "?tab=comentarios&edit_comment={$commentId}");
                exit;
            }
            $pdo->prepare('UPDATE comentarios SET autor_nome = :autor, texto = :texto WHERE id = :id')
                ->execute([':autor' => $autorNome, ':texto' => $texto, ':id' => $commentId]);
            setFlash('success', "Comentário #{$commentId} atualizado.");
        }
        header('Location: ' . $adminUrl . '?tab=comentarios');
        exit;
    } elseif ($action === 'delete_comment') {
        if (!adminCan('excluir')) {
            setFlash('error', 'Você não tem permissão para excluir comentários.');
        } else {
            $commentId = (int) ($_POST['id_comentario'] ?? 0);
            if ($commentId > 0) {
                $pdo->prepare('DELETE FROM comentarios WHERE id = :id')->execute([':id' => $commentId]);
                setFlash('success', 'Comentário removido.');
            }
        }
    } elseif ($action === 'remove_reward') {
        if (!adminCan('editar')) {
            setFlash('error', 'Você não tem permissão para alterar recompensas.');
        } else {
            $pubId = (int) ($_POST['id_publicacao'] ?? 0);
            if ($pubId > 0) {
                $pdo->prepare('UPDATE publicacoes SET oferece_recompensa = 0, recompensa_valor = NULL, recompensa_detalhes = NULL WHERE id_publicacao = :id')
                    ->execute([':id' => $pubId]);
                setFlash('success', 'Recompensa removida.');
            }
        }
    } elseif ($action === 'create_admin') {
        if (!adminCan('permissoes')) {
            setFlash('error', 'Você não tem permissão para criar administradores.');
        } else {
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $usuario = trim((string) ($_POST['usuario'] ?? ''));
            $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
            $senha = (string) ($_POST['senha'] ?? '');
            $papel = in_array($_POST['papel'] ?? '', ['super_admin', 'moderador', 'visualizador'], true)
                ? (string) $_POST['papel']
                : 'moderador';
            $podeEditar = ($papel === 'super_admin' || !empty($_POST['pode_editar'])) ? 1 : 0;
            $podeExcluir = ($papel === 'super_admin' || !empty($_POST['pode_excluir'])) ? 1 : 0;
            $podePerm = ($papel === 'super_admin' || !empty($_POST['pode_gerenciar_permissoes'])) ? 1 : 0;

            $admErr = [];
            if ($e1 = validateCharLength($nome, PF_LIMITS['user_name_min'], PF_LIMITS['user_name_max'], 'Nome')) $admErr[] = $e1;
            if (!preg_match('/^[a-zA-Z0-9._-]{3,40}$/', $usuario)) $admErr[] = 'Usuário deve ter 3 a 40 caracteres (letras, números, ponto, _ ou -).';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $admErr[] = 'E-mail inválido.';
            if ($e2 = validateCharLength($senha, PF_LIMITS['user_pass_min'], PF_LIMITS['user_pass_max'], 'Senha')) $admErr[] = $e2;

            if ($admErr) {
                setFlash('error', implode(' ', $admErr));
            } else {
                try {
                    $pdo->prepare(
                        'INSERT INTO admin_usuarios (nome, usuario, email, senha, papel, pode_editar, pode_excluir, pode_gerenciar_permissoes, ativo)
                         VALUES (:n, :u, :e, :s, :p, :pe, :px, :pp, 1)'
                    )->execute([
                        ':n' => $nome, ':u' => $usuario, ':e' => $email, ':s' => hashPassword($senha),
                        ':p' => $papel, ':pe' => $podeEditar, ':px' => $podeExcluir, ':pp' => $podePerm,
                    ]);
                    setFlash('success', "Administrador {$nome} (@{$usuario}) criado com sucesso.");
                } catch (PDOException $e) {
                    setFlash('error', 'Usuário ou e-mail já cadastrado.');
                }
            }
        }
        header('Location: ' . $adminUrl . '?tab=permissoes');
        exit;
    } elseif ($action === 'update_admin_perms') {
        if (!adminCan('permissoes')) {
            setFlash('error', 'Você não tem permissão para alterar permissões.');
        } else {
            $targetId = (int) ($_POST['id_admin'] ?? 0);
            $papel = in_array($_POST['papel'] ?? '', ['super_admin', 'moderador', 'visualizador'], true)
                ? (string) $_POST['papel']
                : 'moderador';
            $podeEditar = ($papel === 'super_admin' || !empty($_POST['pode_editar'])) ? 1 : 0;
            $podeExcluir = ($papel === 'super_admin' || !empty($_POST['pode_excluir'])) ? 1 : 0;
            $podePerm = ($papel === 'super_admin' || !empty($_POST['pode_gerenciar_permissoes'])) ? 1 : 0;
            $ativo = !empty($_POST['ativo']) ? 1 : 0;

            if ($targetId > 0) {
                $pdo->prepare(
                    'UPDATE admin_usuarios
                     SET papel = :p, pode_editar = :pe, pode_excluir = :px, pode_gerenciar_permissoes = :pp, ativo = :a
                     WHERE id_admin = :id'
                )->execute([
                    ':p' => $papel, ':pe' => $podeEditar, ':px' => $podeExcluir, ':pp' => $podePerm, ':a' => $ativo, ':id' => $targetId,
                ]);
                setFlash('success', 'Permissões do administrador atualizadas.');
            }
        }
        header('Location: ' . $adminUrl . '?tab=permissoes');
        exit;
    } elseif ($action === 'delete_admin') {
        if (!adminCan('permissoes')) {
            setFlash('error', 'Você não tem permissão para excluir administradores.');
        } else {
            $targetId = (int) ($_POST['id_admin'] ?? 0);
            if ($targetId > 0 && $targetId !== (int) $admin['id_admin']) {
                $pdo->prepare('DELETE FROM admin_usuarios WHERE id_admin = :id')->execute([':id' => $targetId]);
                setFlash('success', 'Conta administrativa removida.');
            }
        }
        header('Location: ' . $adminUrl . '?tab=permissoes');
        exit;
    }

    header('Location: ' . $adminUrl . '?tab=' . $tabRedirect);
    exit;
}

$activeTab = in_array($_GET['tab'] ?? '', ['visao', 'publicacoes', 'comentarios', 'recompensas', 'permissoes'], true)
    ? (string) $_GET['tab']
    : 'visao';

$editPubId = (int) ($_GET['edit_pub'] ?? 0);
$editCommentId = (int) ($_GET['edit_comment'] ?? 0);
if ($editPubId > 0) {
    $activeTab = 'publicacoes';
} elseif ($editCommentId > 0) {
    $activeTab = 'comentarios';
}
if ($activeTab === 'permissoes' && $isAdminAuth && !adminCan('permissoes')) {
    $activeTab = 'visao';
}

$flashes = getFlashes();
$csrf = csrfToken();
$base = rtrim(baseUrl(''), '/');
$cssVer = @filemtime(__DIR__ . '/../assets/css/style.css') ?: '20261209';
$jsVer = @filemtime(__DIR__ . '/../assets/js/app.js') ?: '20261209';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <meta name="base-url" content="<?= e($base) ?>">
  <meta name="theme-color" content="#2c4469">
  <link rel="icon" type="image/svg+xml" href="<?= e(baseUrl('assets/img/favicon.svg')) ?>">
  <title>PetFinder • Painel Interno de Administração</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/style.css')) ?>?v=<?= e((string) $cssVer) ?>">
</head>
<body class="admin-shell-body">

<?php if (!$isAdminAuth): ?>
  <main class="container" style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 14px;">
    <div style="width:100%;max-width:440px;">
      <?php if ($flashes): ?>
        <div class="flash-stack" style="margin:0 0 14px;">
          <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><span><?= e($flash['message']) ?></span></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="card" style="padding:28px 24px;">
        <div style="text-align:center;margin-bottom:22px;">
          <div class="brand-icon" style="margin:0 auto 12px;width:46px;height:46px;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          </div>
          <span class="badge badge-found">Painel Interno • /admin</span>
          <h1 style="margin:10px 0 6px;font-size:1.5rem;">Acesso Administrativo</h1>
          <p style="margin:0;color:var(--text-muted);font-size:0.9rem;">
            Área restrita para gestão, moderação e relatórios do PetFinder.
          </p>
        </div>

        <?php if ($errors): ?>
          <div class="alert alert-error" style="margin-bottom:16px;flex-direction:column;align-items:flex-start;">
            <?php foreach ($errors as $err): ?>
              <div>• <?= e($err) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="<?= e($adminUrl) ?>" class="form-grid">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="admin_login">

          <div class="form-group">
            <label class="form-label" for="adm-user">Usuário ou e-mail</label>
            <input class="form-control" id="adm-user" type="text" name="admin_user" maxlength="150" placeholder="admin" required autofocus>
          </div>

          <div class="form-group">
            <label class="form-label" for="adm-pass">Senha</label>
            <input class="form-control" id="adm-pass" type="password" name="admin_pass" maxlength="100" placeholder="Digite sua senha" required>
          </div>

          <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">Entrar no Painel</button>
        </form>
      </div>
    </div>
  </main>
<?php else: ?>
  <?php
  $stats = fetchPlatformStats();
  $trends = fetchDisappearanceTrends();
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

  $adminAccounts = adminCan('permissoes')
      ? $pdo->query('SELECT id_admin, nome, usuario, email, papel, pode_editar, pode_excluir, pode_gerenciar_permissoes, ativo, ultimo_acesso, data_cadastro FROM admin_usuarios ORDER BY data_cadastro DESC')->fetchAll()
      : [];

  $editingPub = null;
  $editingPhotos = [];
  if ($editPubId > 0 && adminCan('editar')) {
      $found = fetchPublications(['publicacao_id' => $editPubId]);
      $editingPub = $found[0] ?? null;
      if ($editingPub) {
          $pStmt = $pdo->prepare('SELECT id_foto, ordem FROM animal_fotos WHERE id_animal = :aid ORDER BY ordem ASC, id_foto ASC');
          $pStmt->execute([':aid' => (int) $editingPub['id_animal']]);
          $editingPhotos = $pStmt->fetchAll();
      }
  }

  $editingComment = null;
  if ($editCommentId > 0 && adminCan('editar')) {
      $cStmt = $pdo->prepare("
          SELECT cm.id, cm.texto, COALESCE(NULLIF(cm.autor_nome, ''), u.nome, 'Visitante') AS autor_nome
          FROM comentarios cm
          LEFT JOIN usuarios u ON u.id_usuario = cm.id_usuario
          WHERE cm.id = :id LIMIT 1
      ");
      $cStmt->execute([':id' => $editCommentId]);
      $editingComment = $cStmt->fetch() ?: null;
  }

  $papelLabels = [
      'super_admin' => 'Super Admin',
      'moderador' => 'Moderador',
      'visualizador' => 'Visualizador',
  ];
  ?>

  <!-- Barra superior exclusiva do Painel Interno /admin -->
  <header class="admin-topbar">
    <div class="container admin-topbar-inner">
      <div style="display:flex;align-items:center;gap:10px;">
        <span class="brand-icon" style="width:34px;height:34px;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </span>
        <div>
          <div style="font-weight:800;font-size:1rem;color:#fff;line-height:1.1;">PetFinder Admin</div>
          <div style="font-size:0.75rem;color:#fef08a;">
            <?= e($admin['nome']) ?> • <?= e($papelLabels[$admin['papel']] ?? $admin['papel']) ?>
          </div>
        </div>
      </div>

      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <a class="btn btn-sm admin-top-btn" href="<?= e(baseUrl('feed.php')) ?>" target="_blank">Ver Site</a>
        <a class="btn btn-sm admin-top-btn" href="<?= e($adminUrl . '?export=csv') ?>">Exportar CSV</a>
        <a class="btn btn-sm admin-top-logout" href="<?= e($adminUrl . '?logout=1') ?>">Sair</a>
      </div>
    </div>
  </header>

  <?php if ($flashes): ?>
    <div class="container flash-stack">
      <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><span><?= e($flash['message']) ?></span></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <main class="container" style="padding: 24px 14px 56px;">
    <!-- KPI Cards -->
    <section class="admin-kpi-grid" aria-label="Resumo geral">
      <div class="stat-card">
        <div class="stat-value"><?= $stats['total'] ?></div>
        <div class="stat-label">Total de alertas</div>
      </div>
      <div class="stat-card">
        <div class="stat-value orange"><?= $stats['perdidos'] ?></div>
        <div class="stat-label">Animais perdidos</div>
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
        <div class="stat-value"><?= $trends['ultimos_7_dias'] ?></div>
        <div class="stat-label">Últimos 7 dias (30d: <?= $trends['ultimos_30_dias'] ?>)</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?= $stats['fotos_total'] ?></div>
        <div class="stat-label">Fotos (<?= e($fotosMb) ?>)</div>
      </div>
    </section>

    <!-- Abas do Dashboard -->
    <div class="species-chips" style="margin: 22px 0 18px;">
      <a class="chip <?= $activeTab === 'visao' ? 'active' : '' ?>" href="<?= e($adminUrl . '?tab=visao') ?>">
        Visão Geral &amp; Tendências
      </a>
      <a class="chip <?= $activeTab === 'publicacoes' ? 'active' : '' ?>" href="<?= e($adminUrl . '?tab=publicacoes') ?>">
        Publicações (<?= $stats['total'] ?>)
      </a>
      <a class="chip <?= $activeTab === 'comentarios' ? 'active' : '' ?>" href="<?= e($adminUrl . '?tab=comentarios') ?>">
        Comentários (<?= count($comments) ?>)
      </a>
      <a class="chip <?= $activeTab === 'recompensas' ? 'active' : '' ?>" href="<?= e($adminUrl . '?tab=recompensas') ?>">
        Recompensas (<?= count($rewardPublications) ?>)
      </a>
      <?php if (adminCan('permissoes')): ?>
        <a class="chip <?= $activeTab === 'permissoes' ? 'active' : '' ?>" href="<?= e($adminUrl . '?tab=permissoes') ?>">
          Permissões &amp; Admins (<?= count($adminAccounts) + 1 ?>)
        </a>
      <?php endif; ?>
    </div>

    <?php if ($activeTab === 'visao'): ?>
      <?php
      $speciesTotal = max(1, $stats['cachorros'] + $stats['gatos'] + $stats['outros']);
      $dogPct = round(($stats['cachorros'] / $speciesTotal) * 100);
      $catPct = round(($stats['gatos'] / $speciesTotal) * 100);
      $otherPct = round(($stats['outros'] / $speciesTotal) * 100);
      $porteTotal = max(1, array_sum($trends['portes']));
      $maxLoc = !empty($trends['top_locais']) ? max(1, (int) $trends['top_locais'][0]['total']) : 1;
      ?>

      <!-- Locais com maior tendência ao desaparecimento -->
      <div class="card" style="margin-bottom:18px;">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;">
          <div>
            <h2 style="margin:0;font-size:1.15rem;">Locais com Maior Tendência ao Desaparecimento</h2>
            <p style="margin:4px 0 0;font-size:0.86rem;color:var(--text-muted);">
              Ranking das regiões e bairros com mais registros de animais perdidos.
            </p>
          </div>
          <span class="badge badge-lost">Mapa de Incidência</span>
        </div>

        <?php if (empty($trends['top_locais'])): ?>
          <p style="margin:0;color:var(--text-muted);">Ainda não há registros suficientes para calcular tendências por local.</p>
        <?php else: ?>
          <div class="admin-bar-list">
            <?php foreach ($trends['top_locais'] as $idx => $loc): ?>
              <?php $pct = round(($loc['total'] / $maxLoc) * 100); ?>
              <div class="admin-hotspot-row">
                <div class="admin-bar-head" style="flex-wrap:wrap;gap:6px;">
                  <span>
                    <strong style="color:var(--orange-600);">#<?= $idx + 1 ?></strong>
                    <strong><?= e($loc['localizacao']) ?></strong>
                  </span>
                  <span style="font-size:0.83rem;">
                    <strong><?= $loc['total'] ?> alerta(s)</strong>
                    <span class="admin-muted"> • <?= $loc['perdidos'] ?> perdido(s), <?= $loc['encontrados'] ?> encontrado(s)</span>
                  </span>
                </div>
                <div class="admin-bar-track">
                  <div class="admin-bar-fill <?= $idx === 0 ? 'orange' : 'green' ?>" style="width:<?= $pct ?>%;"></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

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
          <h2 style="margin:0 0 14px;font-size:1.1rem;">Distribuição por Porte</h2>
          <div class="admin-bar-list">
            <?php foreach (['Pequeno' => 'green', 'Médio' => 'orange', 'Grande' => 'amber'] as $pLabel => $barColor): ?>
              <?php $pVal = $trends['portes'][$pLabel] ?? 0; $pPct = round(($pVal / $porteTotal) * 100); ?>
              <div class="admin-bar-item">
                <div class="admin-bar-head"><span>Porte <?= e($pLabel) ?></span><strong><?= $pVal ?> (<?= $pPct ?>%)</strong></div>
                <div class="admin-bar-track"><div class="admin-bar-fill <?= $barColor ?>" style="width:<?= $pPct ?>%;"></div></div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

    <?php elseif ($activeTab === 'publicacoes'): ?>
      <?php if ($editingPub): ?>
        <div class="card" style="margin-bottom:22px;border-color:var(--green-500);">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
            <h2 style="margin:0;font-size:1.25rem;">Editando Publicação #<?= (int) $editingPub['id_publicacao'] ?> — <?= e($editingPub['animal_nome']) ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= e($adminUrl . '?tab=publicacoes') ?>">Cancelar edição</a>
          </div>

          <?php if ($editingPhotos): ?>
            <div style="margin-bottom:16px;">
              <div class="form-label" style="margin-bottom:8px;">Fotos salvas no banco (<?= count($editingPhotos) ?> / 3)</div>
              <div style="display:flex;flex-wrap:wrap;gap:12px;">
                <?php foreach ($editingPhotos as $ep): ?>
                  <div style="display:flex;flex-direction:column;align-items:center;gap:6px;padding:8px;border:1px solid var(--border);border-radius:12px;">
                    <img src="<?= e(baseUrl('foto.php?id=' . (int) $ep['id_foto'])) ?>" alt="Foto" width="132" height="99" style="width:132px;aspect-ratio:4/3;height:auto;object-fit:cover;border-radius:8px;">
                    <?php if (adminCan('excluir')): ?>
                      <form method="POST" action="<?= e($adminUrl) ?>" onsubmit="return confirm('Remover esta foto?');" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="delete_photo">
                        <input type="hidden" name="id_foto" value="<?= (int) $ep['id_foto'] ?>">
                        <input type="hidden" name="id_publicacao" value="<?= (int) $editingPub['id_publicacao'] ?>">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Remover</button>
                      </form>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>

          <form method="POST" action="<?= e($adminUrl) ?>" enctype="multipart/form-data" class="form-grid">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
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
                <input class="form-control" type="text" name="contato" data-phone-mask minlength="14" maxlength="15" value="<?= e($editingPub['contato']) ?>" required>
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
              <a class="btn btn-outline" href="<?= e($adminUrl . '?tab=publicacoes') ?>">Cancelar</a>
              <button type="submit" class="btn btn-primary btn-lg">Salvar alterações</button>
            </div>
          </form>
        </div>
      <?php endif; ?>

      <form class="filter-panel filter-inputs" method="GET" action="<?= e($adminUrl) ?>">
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
                        <div class="admin-muted"><?= e($pub['especie']) ?> • <?= count($pub['fotos']) ?> foto(s)</div>
                        <?php if ($pub['oferece_recompensa'] && !$isFound): ?>
                          <span class="badge badge-reward admin-reward-pill"><?= e($pub['recompensa_valor']) ?></span>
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
                      <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('publicacao.php?id=' . (int) $pub['id_publicacao'])) ?>" target="_blank">Ver</a>
                      <?php if (adminCan('editar')): ?>
                        <a class="btn btn-outline btn-sm" href="<?= e($adminUrl . '?tab=publicacoes&edit_pub=' . (int) $pub['id_publicacao']) ?>">Editar</a>
                        <form method="POST" action="<?= e($adminUrl) ?>" style="margin:0;">
                          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                          <input type="hidden" name="tab" value="publicacoes">
                          <input type="hidden" name="action" value="toggle_status">
                          <input type="hidden" name="id_publicacao" value="<?= (int) $pub['id_publicacao'] ?>">
                          <input type="hidden" name="status" value="<?= $isFound ? 'perdido' : 'encontrado' ?>">
                          <button type="submit" class="btn btn-primary btn-sm"><?= $isFound ? 'Reabrir' : 'Encontrado' ?></button>
                        </form>
                      <?php endif; ?>
                      <?php if (adminCan('excluir')): ?>
                        <form method="POST" action="<?= e($adminUrl) ?>" onsubmit="return confirm('Excluir esta publicação permanentemente?');" style="margin:0;">
                          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                          <input type="hidden" name="tab" value="publicacoes">
                          <input type="hidden" name="action" value="delete_publication">
                          <input type="hidden" name="id_animal" value="<?= (int) $pub['id_animal'] ?>">
                          <button type="submit" class="btn btn-danger-outline btn-sm">Excluir</button>
                        </form>
                      <?php endif; ?>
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
            <a class="btn btn-outline btn-sm" href="<?= e($adminUrl . '?tab=comentarios') ?>">Cancelar</a>
          </div>
          <form method="POST" action="<?= e($adminUrl) ?>" class="form-grid">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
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
              <a class="btn btn-outline" href="<?= e($adminUrl . '?tab=comentarios') ?>">Cancelar</a>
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
                    <a href="<?= e(baseUrl('publicacao.php?id=' . (int) $cm['id_publicacao'])) ?>" target="_blank" style="color:var(--green-700);font-weight:600;">
                      <?= e($cm['animal_nome']) ?> (#<?= (int) $cm['id_publicacao'] ?>)
                    </a>
                  </td>
                  <td data-label="Comentário"><?= e($cm['texto']) ?></td>
                  <td data-label="Data" style="white-space:nowrap;font-size:0.82rem;color:var(--text-muted);"><?= e(formatDateTimeBr($cm['data_comentario'])) ?></td>
                  <td data-label="Ações">
                    <div class="admin-actions-cell">
                      <?php if (adminCan('editar')): ?>
                        <a class="btn btn-outline btn-sm" href="<?= e($adminUrl . '?tab=comentarios&edit_comment=' . (int) $cm['id']) ?>">Editar</a>
                      <?php endif; ?>
                      <?php if (adminCan('excluir')): ?>
                        <form method="POST" action="<?= e($adminUrl) ?>" onsubmit="return confirm('Remover este comentário?');" style="margin:0;">
                          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                          <input type="hidden" name="tab" value="comentarios">
                          <input type="hidden" name="action" value="delete_comment">
                          <input type="hidden" name="id_comentario" value="<?= (int) $cm['id'] ?>">
                          <button type="submit" class="btn btn-danger-outline btn-sm">Excluir</button>
                        </form>
                      <?php endif; ?>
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
                      <?php if (adminCan('editar')): ?>
                        <a class="btn btn-outline btn-sm" href="<?= e($adminUrl . '?tab=publicacoes&edit_pub=' . (int) $rp['id_publicacao']) ?>">Editar</a>
                        <form method="POST" action="<?= e($adminUrl) ?>" onsubmit="return confirm('Remover a recompensa desta publicação?');" style="margin:0;">
                          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                          <input type="hidden" name="tab" value="recompensas">
                          <input type="hidden" name="action" value="remove_reward">
                          <input type="hidden" name="id_publicacao" value="<?= (int) $rp['id_publicacao'] ?>">
                          <button type="submit" class="btn btn-danger-outline btn-sm">Remover</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

    <?php elseif ($activeTab === 'permissoes' && adminCan('permissoes')): ?>
      <div class="card" style="margin-bottom:20px;">
        <h2 style="margin:0 0 6px;font-size:1.18rem;">Adicionar Novo Administrador</h2>
        <p style="margin:0 0 16px;font-size:0.88rem;color:var(--text-muted);">
          Crie contas para moderadores ou visualizadores e defina exatamente o que cada um pode fazer.
        </p>

        <form method="POST" action="<?= e($adminUrl) ?>" class="form-grid">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="create_admin">

          <div class="form-grid form-grid-2">
            <div class="form-group">
              <label class="form-label">Nome completo *</label>
              <input class="form-control" type="text" name="nome" minlength="<?= PF_LIMITS['user_name_min'] ?>" maxlength="<?= PF_LIMITS['user_name_max'] ?>" placeholder="Ex.: Ana Gestora" required>
            </div>
            <div class="form-group">
              <label class="form-label">Usuário de login *</label>
              <input class="form-control" type="text" name="usuario" minlength="3" maxlength="40" placeholder="Ex.: ana.admin" required>
            </div>
          </div>

          <div class="form-grid form-grid-2">
            <div class="form-group">
              <label class="form-label">E-mail *</label>
              <input class="form-control" type="email" name="email" maxlength="150" placeholder="ana@prefeitura.gov.br" required>
            </div>
            <div class="form-group">
              <label class="form-label">Senha inicial *</label>
              <input class="form-control" type="password" name="senha" minlength="<?= PF_LIMITS['user_pass_min'] ?>" maxlength="<?= PF_LIMITS['user_pass_max'] ?>" placeholder="Mín. 6 caracteres" required>
            </div>
          </div>

          <div class="form-grid form-grid-2">
            <div class="form-group">
              <label class="form-label">Papel</label>
              <select class="form-control" name="papel">
                <option value="moderador">Moderador</option>
                <option value="visualizador">Visualizador (somente leitura)</option>
                <option value="super_admin">Super Admin (acesso total)</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Permissões granulares</label>
              <div style="display:flex;flex-wrap:wrap;gap:12px;padding-top:8px;font-size:0.88rem;">
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="pode_editar" value="1" checked> Editar</label>
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="pode_excluir" value="1" checked> Excluir</label>
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="pode_gerenciar_permissoes" value="1"> Permissões</label>
              </div>
            </div>
          </div>

          <div style="display:flex;justify-content:flex-end;">
            <button type="submit" class="btn btn-primary">Criar Administrador</button>
          </div>
        </form>
      </div>

      <div class="card admin-table-wrap">
        <div style="padding:10px 6px 14px;font-size:0.86rem;color:var(--text-muted);">
          <strong>Admin Master (servidor):</strong> conta principal controlada pelas variáveis <code>PETFINDER_ADMIN_USER</code> / <code>PETFINDER_ADMIN_PASS</code> (acesso total permanente).
        </div>

        <?php if (empty($adminAccounts)): ?>
          <p style="margin:0;color:var(--text-muted);text-align:center;padding:18px 0;">Nenhum administrador adicional cadastrado ainda.</p>
        <?php else: ?>
          <table class="admin-table">
            <thead>
              <tr>
                <th>Administrador</th>
                <th>Papel &amp; Permissões</th>
                <th>Último acesso</th>
                <th>Ações</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($adminAccounts as $ac): ?>
                <tr>
                  <td data-label="Administrador">
                    <strong><?= e($ac['nome']) ?></strong>
                    <div class="admin-muted">@<?= e($ac['usuario']) ?> • <?= e($ac['email']) ?></div>
                    <?php if (empty($ac['ativo'])): ?>
                      <span class="badge badge-lost" style="font-size:0.7rem;padding:2px 8px;margin-top:4px;">Desativado</span>
                    <?php else: ?>
                      <span class="badge badge-found" style="font-size:0.7rem;padding:2px 8px;margin-top:4px;">Ativo</span>
                    <?php endif; ?>
                  </td>
                  <td data-label="Papel &amp; Permissões">
                    <form method="POST" action="<?= e($adminUrl) ?>" style="display:flex;flex-direction:column;gap:8px;margin:0;">
                      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                      <input type="hidden" name="action" value="update_admin_perms">
                      <input type="hidden" name="id_admin" value="<?= (int) $ac['id_admin'] ?>">
                      <select class="form-control" name="papel" style="padding:6px 10px;font-size:0.84rem;">
                        <option value="super_admin" <?= $ac['papel'] === 'super_admin' ? 'selected' : '' ?>>Super Admin</option>
                        <option value="moderador" <?= $ac['papel'] === 'moderador' ? 'selected' : '' ?>>Moderador</option>
                        <option value="visualizador" <?= $ac['papel'] === 'visualizador' ? 'selected' : '' ?>>Visualizador</option>
                      </select>
                      <div style="display:flex;flex-wrap:wrap;gap:10px;font-size:0.8rem;">
                        <label><input type="checkbox" name="pode_editar" value="1" <?= !empty($ac['pode_editar']) ? 'checked' : '' ?>> Editar</label>
                        <label><input type="checkbox" name="pode_excluir" value="1" <?= !empty($ac['pode_excluir']) ? 'checked' : '' ?>> Excluir</label>
                        <label><input type="checkbox" name="pode_gerenciar_permissoes" value="1" <?= !empty($ac['pode_gerenciar_permissoes']) ? 'checked' : '' ?>> Permissões</label>
                        <label><input type="checkbox" name="ativo" value="1" <?= !empty($ac['ativo']) ? 'checked' : '' ?>> Ativo</label>
                      </div>
                      <div>
                        <button type="submit" class="btn btn-primary btn-sm">Salvar permissões</button>
                      </div>
                    </form>
                  </td>
                  <td data-label="Último acesso" class="admin-muted">
                    <?= !empty($ac['ultimo_acesso']) ? e(formatDateTimeBr($ac['ultimo_acesso'])) : 'Nunca entrou' ?>
                  </td>
                  <td data-label="Ações">
                    <?php if ((int) $ac['id_admin'] !== (int) $admin['id_admin']): ?>
                      <form method="POST" action="<?= e($adminUrl) ?>" onsubmit="return confirm('Excluir este administrador?');" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="delete_admin">
                        <input type="hidden" name="id_admin" value="<?= (int) $ac['id_admin'] ?>">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Excluir</button>
                      </form>
                    <?php else: ?>
                      <span class="admin-muted">Sessão atual</span>
                    <?php endif; ?>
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

<script src="<?= e(baseUrl('assets/js/app.js')) ?>?v=<?= e((string) $jsVer) ?>"></script>
</body>
</html>
