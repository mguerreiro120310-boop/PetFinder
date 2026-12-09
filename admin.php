<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$pdo = getPDO();
$errors = [];

// Logout exclusivo da sessão admin
if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    logoutAdmin();
    setFlash('success', 'Sessão administrativa encerrada.');
    header('Location: ' . baseUrl('admin.php'));
    exit;
}

// Login do painel administrativo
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
            $errors[] = 'Usuário ou senha de administrador inválidos (ou PETFINDER_ADMIN_PASS não configurada no servidor).';
        }
    }
}

$isAdminAuth = isAdmin();

// Ações administrativas (somente autenticado como admin)
if ($isAdminAuth && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Token de segurança inválido. Tente novamente.');
        header('Location: ' . baseUrl('admin.php'));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $tabRedirect = in_array($_POST['tab'] ?? '', ['publicacoes', 'comentarios', 'usuarios'], true)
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
    } elseif ($action === 'delete_publication') {
        $animalId = (int) ($_POST['id_animal'] ?? 0);
        if ($animalId > 0) {
            $pdo->prepare('DELETE FROM animais WHERE id_animal = :aid')->execute([':aid' => $animalId]);
            setFlash('success', 'Publicação removida com sucesso.');
        }
    } elseif ($action === 'delete_comment') {
        $commentId = (int) ($_POST['id_comentario'] ?? 0);
        if ($commentId > 0) {
            $pdo->prepare('DELETE FROM comentarios WHERE id = :id')->execute([':id' => $commentId]);
            setFlash('success', 'Comentário removido com sucesso.');
        }
    } elseif ($action === 'toggle_user_admin') {
        $targetUid = (int) ($_POST['id_usuario'] ?? 0);
        $newFlag = ($_POST['is_admin'] ?? '0') === '1' ? 1 : 0;
        if ($targetUid > 0) {
            $pdo->prepare('UPDATE usuarios SET is_admin = :a WHERE id_usuario = :id')
                ->execute([':a' => $newFlag, ':id' => $targetUid]);
            setFlash('success', $newFlag ? 'Usuário promovido a administrador.' : 'Permissão de administrador removida.');
        }
    } elseif ($action === 'delete_user') {
        $targetUid = (int) ($_POST['id_usuario'] ?? 0);
        $me = currentUser();
        if ($targetUid > 0 && (!$me || (int) $me['id_usuario'] !== $targetUid)) {
            $pdo->prepare('DELETE FROM usuarios WHERE id_usuario = :id')->execute([':id' => $targetUid]);
            setFlash('success', 'Usuário excluído.');
        }
    }

    header('Location: ' . baseUrl('admin.php?tab=' . $tabRedirect));
    exit;
}

$activeTab = in_array($_GET['tab'] ?? '', ['publicacoes', 'comentarios', 'usuarios'], true)
    ? (string) $_GET['tab']
    : 'publicacoes';

$currentPage = 'admin.php';
$pageTitle = 'Painel Administrativo — PetFinder';
require_once __DIR__ . '/includes/header.php';
?>

<?php if (!$isAdminAuth): ?>
  <main class="container">
    <div class="auth-wrapper">
      <div class="card">
        <div style="text-align:center;margin-bottom:20px;">
          <span class="badge badge-found">Área Restrita</span>
          <h1 style="margin:10px 0 6px;font-size:1.55rem;">Painel do Administrador</h1>
          <p style="margin:0;color:var(--text-muted);font-size:0.92rem;">
            Entre com as credenciais de administração para moderar publicações, comentários e usuários.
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

        <div style="margin-top:16px;padding:12px;border-radius:12px;background:#f8fafc;border:1px solid var(--border);font-size:0.82rem;color:var(--text-muted);">
          <strong>Configuração online (Render):</strong> defina a variável <code>PETFINDER_ADMIN_PASS</code> (e opcionalmente <code>PETFINDER_ADMIN_USER</code>) no painel Environment do Render. Em teste local (<code>localhost</code>), a senha padrão é <code>admin123</code>.
        </div>
      </div>
    </div>
  </main>
<?php else: ?>
  <?php
  $stats = fetchPlatformStats();
  $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, PF_LIMITS['search_max'], 'UTF-8');
  $statusFilter = trim((string) ($_GET['status'] ?? ''));

  $publications = fetchPublications([
      'cidade' => $search,
      'status' => $statusFilter,
      'ordem' => 'recentes',
  ]);

  $comments = $pdo->query("
      SELECT cm.id, cm.texto, cm.data_comentario, cm.id_publicacao,
             u.nome AS autor_nome, a.nome AS animal_nome
      FROM comentarios cm
      INNER JOIN usuarios u ON u.id_usuario = cm.id_usuario
      INNER JOIN publicacoes p ON p.id_publicacao = cm.id_publicacao
      INNER JOIN animais a ON a.id_animal = p.id_animal
      ORDER BY cm.data_comentario DESC
      LIMIT 100
  ")->fetchAll();

  $users = $pdo->query("
      SELECT id_usuario, nome, email, telefone, is_admin, data_cadastro,
             (SELECT COUNT(*) FROM animais a WHERE a.id_usuario = usuarios.id_usuario) AS total_animais
      FROM usuarios
      ORDER BY data_cadastro DESC
      LIMIT 100
  ")->fetchAll();
  ?>

  <main class="container" style="padding: 28px 18px 60px;">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:22px;">
      <div>
        <span class="badge badge-found">Administração</span>
        <h1 style="margin:8px 0 4px;font-size:1.7rem;">Dashboard Administrativo</h1>
        <p style="margin:0;color:var(--text-muted);font-size:0.92rem;">
          Visão geral e moderação completa de publicações, comentários e contas do PetFinder.
        </p>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('feed.php')) ?>">Ver Feed</a>
        <a class="btn btn-danger-outline btn-sm" href="<?= e(baseUrl('admin.php?logout=1')) ?>">Sair do Admin</a>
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
        <div class="stat-label">Animais perdidos</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?= $stats['encontrados'] ?></div>
        <div class="stat-label">Encontrados</div>
      </div>
      <div class="stat-card">
        <div class="stat-value" style="color:#92400e;"><?= $stats['com_recompensa'] ?></div>
        <div class="stat-label">Com recompensa</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?= $stats['comunidade'] ?></div>
        <div class="stat-label">Usuários cadastrados</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?= $stats['comentarios'] ?></div>
        <div class="stat-label">Comentários</div>
      </div>
    </section>

    <!-- Abas -->
    <div class="species-chips" style="margin: 22px 0 18px;">
      <a class="chip <?= $activeTab === 'publicacoes' ? 'active' : '' ?>" href="<?= e(baseUrl('admin.php?tab=publicacoes')) ?>">
        Publicações (<?= count($publications) ?>)
      </a>
      <a class="chip <?= $activeTab === 'comentarios' ? 'active' : '' ?>" href="<?= e(baseUrl('admin.php?tab=comentarios')) ?>">
        Comentários (<?= count($comments) ?>)
      </a>
      <a class="chip <?= $activeTab === 'usuarios' ? 'active' : '' ?>" href="<?= e(baseUrl('admin.php?tab=usuarios')) ?>">
        Usuários (<?= count($users) ?>)
      </a>
    </div>

    <?php if ($activeTab === 'publicacoes'): ?>
      <form class="filter-panel filter-inputs" method="GET" action="<?= e(baseUrl('admin.php')) ?>">
        <input type="hidden" name="tab" value="publicacoes">
        <input class="form-control" type="text" name="q" maxlength="<?= PF_LIMITS['search_max'] ?>" value="<?= e($search) ?>" placeholder="Buscar por animal, cidade ou raça...">
        <select class="form-control" name="status">
          <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>Todos os status</option>
          <option value="perdido" <?= $statusFilter === 'perdido' ? 'selected' : '' ?>>Perdidos</option>
          <option value="encontrado" <?= $statusFilter === 'encontrado' ? 'selected' : '' ?>>Encontrados</option>
        </select>
        <button type="submit" class="btn btn-primary">Filtrar</button>
        <a class="btn btn-outline" href="<?= e(baseUrl('admin.php?tab=publicacoes')) ?>">Limpar</a>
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
                      <div class="admin-submeta">
                        <?= empty($pub['id_usuario']) ? 'Sem conta (visitante)' : 'Conta #' . (int) $pub['id_usuario'] ?>
                      </div>
                    </div>
                  </td>
                  <td data-label="Local &amp; Data">
                    <div class="admin-loc-cell">
                      <div><?= e($pub['localizacao']) ?></div>
                      <div class="admin-muted">
                        Desap.: <?= e(formatDateBr($pub['data_desaparecimento'])) ?>
                      </div>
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
                <th>Ação</th>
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
                  <td data-label="Ação">
                    <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" onsubmit="return confirm('Remover este comentário?');" style="margin:0;">
                      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                      <input type="hidden" name="tab" value="comentarios">
                      <input type="hidden" name="action" value="delete_comment">
                      <input type="hidden" name="id_comentario" value="<?= (int) $cm['id'] ?>">
                      <button type="submit" class="btn btn-danger-outline btn-sm">Excluir</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

    <?php elseif ($activeTab === 'usuarios'): ?>
      <div class="card admin-table-wrap">
        <?php if (empty($users)): ?>
          <p style="margin:0;color:var(--text-muted);text-align:center;padding:24px 0;">Nenhum usuário cadastrado.</p>
        <?php else: ?>
          <table class="admin-table">
            <thead>
              <tr>
                <th>Usuário</th>
                <th>Telefone</th>
                <th>Alertas</th>
                <th>Cadastro</th>
                <th>Ações</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <tr>
                  <td data-label="Usuário">
                    <strong><?= e($u['nome']) ?></strong>
                    <?php if (!empty($u['is_admin'])): ?>
                      <span class="badge badge-found" style="font-size:0.7rem;padding:2px 7px;margin-left:4px;">Admin</span>
                    <?php endif; ?>
                    <div style="font-size:0.82rem;color:var(--text-muted);"><?= e($u['email']) ?></div>
                  </td>
                  <td data-label="Telefone"><?= e(decryptSensitive($u['telefone'])) ?></td>
                  <td data-label="Alertas"><?= (int) $u['total_animais'] ?></td>
                  <td data-label="Cadastro" style="font-size:0.82rem;color:var(--text-muted);"><?= e(formatDateBr($u['data_cadastro'])) ?></td>
                  <td data-label="Ações">
                    <div class="admin-actions-cell">
                      <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="tab" value="usuarios">
                        <input type="hidden" name="action" value="toggle_user_admin">
                        <input type="hidden" name="id_usuario" value="<?= (int) $u['id_usuario'] ?>">
                        <input type="hidden" name="is_admin" value="<?= !empty($u['is_admin']) ? '0' : '1' ?>">
                        <button type="submit" class="btn btn-outline btn-sm">
                          <?= !empty($u['is_admin']) ? 'Remover Admin' : 'Tornar Admin' ?>
                        </button>
                      </form>
                      <form method="POST" action="<?= e(baseUrl('admin.php')) ?>" onsubmit="return confirm('Excluir este usuário?');" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="tab" value="usuarios">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="id_usuario" value="<?= (int) $u['id_usuario'] ?>">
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
    <?php endif; ?>
  </main>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
