<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$currentUser = currentUser();
$isAdminUser = isAdmin();
$pdo = getPDO();
$errors = [];

$activeTab = ($_GET['tab'] ?? 'listar') === 'oferecer' ? 'oferecer' : 'listar';

// Somente o admin pode atualizar/remover recompensa de publicações já criadas por aqui
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdminUser) {
    $activeTab = 'oferecer';
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sessão inválida. Recarregue a página e tente novamente.';
    } else {
        $action = $_POST['action'] ?? 'save_reward';
        $pubId = (int) ($_POST['id_publicacao'] ?? 0);

        $pubStmt = $pdo->prepare(
            'SELECT p.id_publicacao, a.nome AS animal_nome
             FROM publicacoes p
             INNER JOIN animais a ON a.id_animal = p.id_animal
             WHERE p.id_publicacao = :pid
             LIMIT 1'
        );
        $pubStmt->execute([':pid' => $pubId]);
        $targetPub = $pubStmt->fetch();

        if (!$targetPub) {
            $errors[] = 'Selecione uma publicação válida.';
        } elseif ($action === 'remove_reward') {
            $pdo->prepare(
                'UPDATE publicacoes
                 SET oferece_recompensa = 0, recompensa_valor = NULL, recompensa_detalhes = NULL
                 WHERE id_publicacao = :pid'
            )->execute([':pid' => $pubId]);
            setFlash('success', "Recompensa removida da publicação de {$targetPub['animal_nome']}.");
            header('Location: ' . baseUrl('recompensas.php?tab=oferecer'));
            exit;
        } else {
            $valor = trim((string) ($_POST['recompensa_valor'] ?? ''));
            $detalhes = trim((string) ($_POST['recompensa_detalhes'] ?? ''));

            if ($err = validateCharLength($valor, PF_LIMITS['reward_value_min'], PF_LIMITS['reward_value_max'], 'O valor ou tipo da recompensa')) {
                $errors[] = $err;
            }
            if ($detalhes !== '' && ($err = validateCharLength($detalhes, 1, PF_LIMITS['reward_details_max'], 'Os detalhes da recompensa'))) {
                $errors[] = $err;
            }

            if (!$errors) {
                $pdo->prepare(
                    'UPDATE publicacoes
                     SET oferece_recompensa = 1, recompensa_valor = :valor, recompensa_detalhes = :detalhes
                     WHERE id_publicacao = :pid'
                )->execute([
                    ':valor' => $valor,
                    ':detalhes' => $detalhes !== '' ? $detalhes : null,
                    ':pid' => $pubId,
                ]);
                setFlash('success', "Recompensa de {$valor} atualizada para {$targetPub['animal_nome']}!");
                header('Location: ' . baseUrl('recompensas.php?tab=listar'));
                exit;
            }
        }
    }
}

$especie = trim((string) ($_GET['especie'] ?? ''));
$cidade = mb_substr(trim((string) ($_GET['cidade'] ?? '')), 0, PF_LIMITS['search_max'], 'UTF-8');

$rewardPosts = fetchPublications([
    'especie' => $especie,
    'cidade' => $cidade,
    'status' => 'perdido',
    'apenas_recompensa' => true,
    'ordem' => 'recentes',
]);

$allLostPosts = $isAdminUser
    ? fetchPublications(['status' => 'perdido', 'ordem' => 'recentes'])
    : [];

$currentPage = 'recompensas.php';
$pageTitle = 'Recompensas — PetFinder';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container container-narrow feed-layout">
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px;">
    <div>
      <span class="badge badge-reward">Gratificação por reencontro</span>
      <h1 style="margin:8px 0 4px;font-size:1.65rem;">Recompensas PetFinder</h1>
      <p style="margin:0;color:var(--text-muted);font-size:0.92rem;">
        Veja animais perdidos com recompensa ou publique um alerta oferecendo gratificação sem precisar de conta.
      </p>
    </div>
  </div>

  <div class="tab-switch" role="tablist" style="max-width:440px;">
    <button type="button" class="tab-btn <?= $activeTab === 'listar' ? 'active' : '' ?>" data-reward-tab="listar">
      Com recompensa (<?= count($rewardPosts) ?>)
    </button>
    <button type="button" class="tab-btn <?= $activeTab === 'oferecer' ? 'active' : '' ?>" data-reward-tab="oferecer">
      Oferecer recompensa
    </button>
  </div>

  <!-- Aba 1: Lista de publicações com recompensa -->
  <section id="tab-reward-listar" style="<?= $activeTab === 'listar' ? '' : 'display:none;' ?>">
    <form class="filter-panel filter-inputs" method="GET" action="<?= e(baseUrl('recompensas.php')) ?>">
      <input type="hidden" name="tab" value="listar">
      <input
        class="form-control"
        type="text"
        name="cidade"
        maxlength="<?= PF_LIMITS['search_max'] ?>"
        value="<?= e($cidade) ?>"
        placeholder="Cidade, bairro ou nome do pet"
      >
      <select class="form-control" name="especie" aria-label="Filtrar espécie">
        <option value="" <?= $especie === '' ? 'selected' : '' ?>>Todas as espécies</option>
        <option value="Cachorro" <?= $especie === 'Cachorro' ? 'selected' : '' ?>>Cachorros</option>
        <option value="Gato" <?= $especie === 'Gato' ? 'selected' : '' ?>>Gatos</option>
        <option value="Outro" <?= $especie === 'Outro' ? 'selected' : '' ?>>Outros</option>
      </select>
      <button type="submit" class="btn btn-primary">Filtrar</button>
      <a class="btn btn-outline" href="<?= e(baseUrl('recompensas.php')) ?>">Limpar</a>
    </form>

    <?php if (empty($rewardPosts)): ?>
      <div class="empty-state">
        <h2 style="margin:0 0 8px;font-size:1.2rem;">Nenhum animal perdido com recompensa no momento</h2>
        <p style="margin:0 0 16px;color:var(--text-muted);">
          Publique um alerta de animal perdido e ative a opção de recompensa direto no formulário.
        </p>
        <a class="btn btn-orange" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">Publicar animal com recompensa</a>
      </div>
    <?php else: ?>
      <div class="feed-stream">
        <?php foreach ($rewardPosts as $pub): ?>
          <?php require __DIR__ . '/includes/post_card.php'; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Aba 2: Oferecer recompensa -->
  <section id="tab-reward-oferecer" style="<?= $activeTab === 'oferecer' ? '' : 'display:none;' ?>">
    <?php if (!$isAdminUser): ?>
      <div class="card" style="text-align:center;padding:34px 22px;">
        <h2 style="margin:0 0 8px;font-size:1.25rem;">Ofereça recompensa direto ao publicar</h2>
        <p style="margin:0 0 18px;color:var(--text-muted);">
          Não precisa criar conta! Basta abrir o formulário de publicação, preencher os dados e fotos do pet e marcar a opção <strong>Oferecer recompensa</strong>.
        </p>
        <a class="btn btn-orange btn-lg" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">Publicar animal perdido com recompensa</a>
      </div>
    <?php else: ?>
      <?php if ($errors): ?>
        <div class="alert alert-error" style="margin-bottom:16px;flex-direction:column;align-items:flex-start;">
          <?php foreach ($errors as $err): ?>
            <div>• <?= e($err) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="card">
        <h2 style="margin:0 0 6px;font-size:1.2rem;">Gerenciar recompensa (Admin)</h2>
        <p style="margin:0 0 18px;color:var(--text-muted);font-size:0.9rem;">
          Como administrador, você pode adicionar, editar ou remover a recompensa de qualquer alerta ativo.
        </p>

        <?php if (empty($allLostPosts)): ?>
          <p style="color:var(--text-muted);margin:0;">Nenhum alerta perdido ativo no momento.</p>
        <?php else: ?>
          <form class="form-grid" method="POST" action="<?= e(baseUrl('recompensas.php?tab=oferecer')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="save_reward">

            <div class="form-group">
              <label class="form-label" for="reward-pub-select">Animal perdido *</label>
              <select class="form-control" id="reward-pub-select" name="id_publicacao" required>
                <?php foreach ($allLostPosts as $mp): ?>
                  <option
                    value="<?= (int) $mp['id_publicacao'] ?>"
                    data-valor="<?= e($mp['recompensa_valor'] ?? '') ?>"
                    data-detalhes="<?= e($mp['recompensa_detalhes'] ?? '') ?>"
                  >
                    #<?= (int) $mp['id_publicacao'] ?> — <?= e($mp['animal_nome']) ?> (<?= e($mp['localizacao']) ?>)
                    <?= $mp['oferece_recompensa'] ? ' • Atual: ' . e($mp['recompensa_valor']) : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label class="form-label" for="reward-valor">Valor ou tipo da recompensa *</label>
              <input
                class="form-control"
                id="reward-valor"
                type="text"
                name="recompensa_valor"
                minlength="<?= PF_LIMITS['reward_value_min'] ?>"
                maxlength="<?= PF_LIMITS['reward_value_max'] ?>"
                value="<?= e($allLostPosts[0]['recompensa_valor'] ?? '') ?>"
                placeholder="Ex.: R$ 300,00 ou A combinar"
                required
              >
            </div>

            <div class="form-group">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                <label class="form-label" for="reward-detalhes">Observações da recompensa (opcional)</label>
                <span style="font-size:0.78rem;color:var(--text-muted);" data-char-counter="reward-detalhes">0 / <?= PF_LIMITS['reward_details_max'] ?></span>
              </div>
              <textarea
                class="form-control"
                id="reward-detalhes"
                name="recompensa_detalhes"
                maxlength="<?= PF_LIMITS['reward_details_max'] ?>"
                placeholder="Ex.: Pagamento na entrega segura do animal."
              ><?= e($allLostPosts[0]['recompensa_detalhes'] ?? '') ?></textarea>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between;align-items:center;">
              <button type="submit" class="btn btn-orange btn-lg">Salvar recompensa</button>
              <a class="btn btn-outline" href="<?= e(baseUrl('admin.php')) ?>">Voltar ao Painel Admin</a>
            </div>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
</main>

<script>
  document.querySelectorAll('[data-reward-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const tab = btn.dataset.rewardTab;
      document.querySelectorAll('[data-reward-tab]').forEach((b) => b.classList.toggle('active', b === btn));
      document.getElementById('tab-reward-listar').style.display = tab === 'listar' ? '' : 'none';
      document.getElementById('tab-reward-oferecer').style.display = tab === 'oferecer' ? '' : 'none';
    });
  });

  const pubSelect = document.getElementById('reward-pub-select');
  const valInput = document.getElementById('reward-valor');
  const detInput = document.getElementById('reward-detalhes');
  if (pubSelect && valInput && detInput) {
    pubSelect.addEventListener('change', () => {
      const opt = pubSelect.options[pubSelect.selectedIndex];
      valInput.value = opt?.dataset.valor || '';
      detInput.value = opt?.dataset.detalhes || '';
      detInput.dispatchEvent(new Event('input'));
    });
  }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
