<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$activeTab = ($_GET['tab'] ?? 'listar') === 'oferecer' ? 'oferecer' : 'listar';
$especie = trim((string) ($_GET['especie'] ?? ''));
$cidade = mb_substr(trim((string) ($_GET['cidade'] ?? '')), 0, PF_LIMITS['search_max'], 'UTF-8');

$rewardPosts = fetchPublications([
    'especie' => $especie,
    'cidade' => $cidade,
    'status' => 'perdido',
    'apenas_recompensa' => true,
    'ordem' => 'recentes',
]);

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

  <section id="tab-reward-oferecer" style="<?= $activeTab === 'oferecer' ? '' : 'display:none;' ?>">
    <div class="card" style="text-align:center;padding:34px 22px;">
      <h2 style="margin:0 0 8px;font-size:1.25rem;">Ofereça recompensa direto ao publicar</h2>
      <p style="margin:0 0 18px;color:var(--text-muted);">
        Não precisa criar conta! Basta abrir o formulário de publicação, preencher seu nome, telefone, dados e fotos do pet e marcar a opção <strong>Oferecer recompensa</strong>.
      </p>
      <a class="btn btn-orange btn-lg" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">Publicar animal perdido com recompensa</a>
    </div>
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
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
