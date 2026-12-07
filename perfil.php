<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$user = requireLogin('auth.php?tab=login');
$pdo = getPDO();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sessão inválida. Recarregue a página.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_profile') {
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $telefone = trim((string) ($_POST['telefone'] ?? ''));
            $novaSenha = (string) ($_POST['nova_senha'] ?? '');

            if ($err = validateCharLength($nome, PF_LIMITS['user_name_min'], PF_LIMITS['user_name_max'], 'O nome')) {
                $errors[] = $err;
            }
            $telDigits = preg_replace('/\D+/', '', $telefone) ?? '';
            if (strlen($telDigits) < 10 || strlen($telDigits) > 11 || mb_strlen($telefone, 'UTF-8') > PF_LIMITS['user_phone_max']) {
                $errors[] = 'Informe um telefone válido com DDD (10 ou 11 dígitos).';
            }
            if ($novaSenha !== '' && ($err = validateCharLength($novaSenha, PF_LIMITS['user_pass_min'], PF_LIMITS['user_pass_max'], 'A nova senha'))) {
                $errors[] = $err;
            }

            if (!$errors) {
                $telefoneCifrado = encryptSensitive($telefone);
                if ($novaSenha !== '') {
                    $stmt = $pdo->prepare(
                        'UPDATE usuarios SET nome = :nome, telefone = :telefone, senha = :senha WHERE id_usuario = :id'
                    );
                    $stmt->execute([
                        ':nome' => $nome,
                        ':telefone' => $telefoneCifrado,
                        ':senha' => hashPassword($novaSenha),
                        ':id' => (int) $user['id_usuario'],
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE usuarios SET nome = :nome, telefone = :telefone WHERE id_usuario = :id'
                    );
                    $stmt->execute([
                        ':nome' => $nome,
                        ':telefone' => $telefoneCifrado,
                        ':id' => (int) $user['id_usuario'],
                    ]);
                }
                setFlash('success', 'Informações do perfil atualizadas com sucesso.');
                header('Location: ' . baseUrl('perfil.php'));
                exit;
            }
        } elseif ($action === 'delete_post') {
            $animalId = (int) ($_POST['id_animal'] ?? 0);
            $check = $pdo->prepare('SELECT foto FROM animais WHERE id_animal = :aid AND id_usuario = :uid LIMIT 1');
            $check->execute([':aid' => $animalId, ':uid' => (int) $user['id_usuario']]);
            $row = $check->fetch();

            if ($row) {
                $del = $pdo->prepare('DELETE FROM animais WHERE id_animal = :aid AND id_usuario = :uid');
                $del->execute([':aid' => $animalId, ':uid' => (int) $user['id_usuario']]);

                // Remove arquivo enviado pelo usuário se não for uma das imagens padrão
                if (str_starts_with($row['foto'], 'uploads/pets/pet_')) {
                    $fullPath = __DIR__ . '/' . $row['foto'];
                    if (is_file($fullPath)) {
                        @unlink($fullPath);
                    }
                }
                setFlash('success', 'Publicação removida.');
            }
            header('Location: ' . baseUrl('perfil.php'));
            exit;
        }
    }
}

$myPosts = fetchPublications(['user_id' => (int) $user['id_usuario']], (int) $user['id_usuario']);
$foundCount = count(array_filter($myPosts, static fn (array $p): bool => $p['status'] === 'encontrado'));

$currentPage = 'perfil.php';
$pageTitle = 'Meu Perfil — PetFinder';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container profile-grid">
  <!-- Coluna de dados e edição -->
  <section class="card">
    <div style="display:flex;align-items:center;gap:14px;margin-bottom:18px;">
      <div class="avatar avatar-lg"><?= e(initials($user['nome'])) ?></div>
      <div>
        <h1 style="margin:0;font-size:1.3rem;"><?= e($user['nome']) ?></h1>
        <div style="font-size:0.86rem;color:var(--text-muted);"><?= e($user['email']) ?></div>
        <div style="font-size:0.8rem;color:var(--text-muted);margin-top:2px;">
          Membro desde <?= e(formatDateBr($user['data_cadastro'])) ?>
        </div>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:22px;">
      <div style="background:var(--orange-50);border:1px solid var(--orange-100);border-radius:12px;padding:12px;">
        <div style="font-size:1.35rem;font-weight:800;color:var(--orange-600);"><?= count($myPosts) ?></div>
        <div style="font-size:0.78rem;font-weight:600;color:#9a3412;">Publicações</div>
      </div>
      <div style="background:var(--green-50);border:1px solid var(--green-100);border-radius:12px;padding:12px;">
        <div style="font-size:1.35rem;font-weight:800;color:var(--green-700);"><?= $foundCount ?></div>
        <div style="font-size:0.78rem;font-weight:600;color:var(--green-900);">Encontrados</div>
      </div>
    </div>

    <?php if ($errors): ?>
      <div class="alert alert-error" style="margin-bottom:16px;flex-direction:column;align-items:flex-start;">
        <?php foreach ($errors as $err): ?>
          <div>• <?= e($err) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <h2 style="margin:0 0 12px;font-size:1.05rem;">Editar informações</h2>
    <form class="form-grid" method="POST" action="<?= e(baseUrl('perfil.php')) ?>">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
      <input type="hidden" name="action" value="update_profile">

      <div class="form-group">
        <label class="form-label" for="prof-nome">Nome completo</label>
        <input class="form-control" id="prof-nome" type="text" name="nome" minlength="<?= PF_LIMITS['user_name_min'] ?>" maxlength="<?= PF_LIMITS['user_name_max'] ?>" value="<?= e($user['nome']) ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label" for="prof-tel">Telefone / WhatsApp</label>
        <input class="form-control" id="prof-tel" type="text" name="telefone" maxlength="<?= PF_LIMITS['user_phone_max'] ?>" data-phone-mask value="<?= e($user['telefone']) ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label" for="prof-senha">Nova senha (opcional)</label>
        <input class="form-control" id="prof-senha" type="password" name="nova_senha" minlength="<?= PF_LIMITS['user_pass_min'] ?>" maxlength="<?= PF_LIMITS['user_pass_max'] ?>" placeholder="Deixe em branco para manter">
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%;">Salvar alterações</button>
    </form>
  </section>

  <!-- Coluna de animais e publicações do usuário -->
  <section>
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;">
      <div>
        <h2 style="margin:0;font-size:1.4rem;">Meus animais e publicações</h2>
        <p style="margin:4px 0 0;color:var(--text-muted);font-size:0.9rem;">
          Atualize o status para <strong>Encontrado</strong> assim que seu pet voltar para casa.
        </p>
      </div>
      <a class="btn btn-orange" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">+ Cadastrar animal</a>
    </div>

    <?php if (empty($myPosts)): ?>
      <div class="empty-state">
        <p style="margin:0 0 14px;color:var(--text-muted);">Você ainda não cadastrou nenhum animal perdido.</p>
        <a class="btn btn-orange" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">Publicar primeiro alerta</a>
      </div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:14px;">
        <?php foreach ($myPosts as $pub): ?>
          <?php $isFound = $pub['status'] === 'encontrado'; ?>
          <div class="profile-pet-item">
            <img class="profile-pet-thumb" src="<?= e(baseUrl($pub['foto'])) ?>" alt="<?= e($pub['animal_nome']) ?>">
            <div style="flex:1;min-width:0;">
              <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">
                <strong style="font-size:1.12rem;"><?= e($pub['animal_nome']) ?></strong>
                <?php if ($isFound): ?>
                  <span class="badge badge-found"><span class="badge-dot"></span>Encontrado</span>
                <?php else: ?>
                  <span class="badge badge-lost"><span class="badge-dot"></span>Animal perdido</span>
                <?php endif; ?>
              </div>

              <div style="font-size:0.86rem;color:var(--text-muted);margin-bottom:6px;">
                <?= e($pub['especie']) ?> • <?= e($pub['raca']) ?> • Porte <?= e($pub['porte']) ?>
                <?php if (!empty($pub['oferece_recompensa']) && !$isFound): ?>
                  • <strong style="color:#92400e;">Recompensa: <?= e($pub['recompensa_valor']) ?></strong>
                <?php endif; ?>
              </div>
              <div style="font-size:0.86rem;color:var(--text-muted);margin-bottom:10px;">
                <?= e($pub['localizacao']) ?> • Desapareceu em <?= e(formatDateBr($pub['data_desaparecimento'])) ?>
              </div>

              <div style="display:flex;flex-wrap:wrap;gap:8px;">
                <?php if (!$isFound): ?>
                  <button type="button" class="btn btn-primary btn-sm" data-toggle-status data-pub-id="<?= (int) $pub['id_publicacao'] ?>" data-target-status="encontrado">
                    Marcar como Encontrado
                  </button>
                <?php else: ?>
                  <button type="button" class="btn btn-outline btn-sm" data-toggle-status data-pub-id="<?= (int) $pub['id_publicacao'] ?>" data-target-status="perdido">
                    Reabrir como Perdido
                  </button>
                <?php endif; ?>

                <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('publicacao.php?id=' . (int) $pub['id_publicacao'])) ?>">
                  Ver publicação
                </a>

                <form method="POST" action="<?= e(baseUrl('perfil.php')) ?>" onsubmit="return confirm('Tem certeza que deseja excluir esta publicação?');" style="margin:0;">
                  <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                  <input type="hidden" name="action" value="delete_post">
                  <input type="hidden" name="id_animal" value="<?= (int) $pub['id_animal'] ?>">
                  <button type="submit" class="btn btn-danger-outline btn-sm">Excluir</button>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
