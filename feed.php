<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$currentUser = currentUser();
$especie = trim((string) ($_GET['especie'] ?? ''));
$cidade = mb_substr(trim((string) ($_GET['cidade'] ?? '')), 0, PF_LIMITS['search_max'], 'UTF-8');
$status = trim((string) ($_GET['status'] ?? ''));
$ordem = trim((string) ($_GET['ordem'] ?? 'recentes'));

$publications = fetchPublications([
    'especie' => $especie,
    'cidade' => $cidade,
    'status' => $status,
    'ordem' => $ordem,
], $currentUser ? (int) $currentUser['id_usuario'] : null);

$currentPage = 'feed.php';
$pageTitle = 'Feed de Publicações — PetFinder';
require_once __DIR__ . '/includes/header.php';

function buildFeedFilterUrl(array $overrides): string
{
    $params = array_merge([
        'especie' => $_GET['especie'] ?? '',
        'cidade' => $_GET['cidade'] ?? '',
        'status' => $_GET['status'] ?? '',
        'ordem' => $_GET['ordem'] ?? 'recentes',
    ], $overrides);
    $clean = array_filter($params, static fn ($v): bool => $v !== '');
    return baseUrl('feed.php' . ($clean ? '?' . http_build_query($clean) : ''));
}
?>

<main class="container container-narrow feed-layout">
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px;">
    <div>
      <h1 style="margin:0;font-size:1.65rem;">Feed da Comunidade</h1>
      <p style="margin:4px 0 0;color:var(--text-muted);font-size:0.92rem;">
        Curta, comente pistas e compartilhe para acelerar o reencontro.
      </p>
    </div>
    <a class="btn btn-orange" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">+ Reportar perdido</a>
  </div>

  <!-- Filtros do feed -->
  <section class="filter-panel" aria-label="Filtros do feed">
    <div class="species-chips">
      <a class="chip <?= $especie === '' ? 'active' : '' ?>" href="<?= e(buildFeedFilterUrl(['especie' => ''])) ?>">Todos</a>
      <a class="chip <?= $especie === 'Cachorro' ? 'active' : '' ?>" href="<?= e(buildFeedFilterUrl(['especie' => 'Cachorro'])) ?>">Cachorros</a>
      <a class="chip <?= $especie === 'Gato' ? 'active' : '' ?>" href="<?= e(buildFeedFilterUrl(['especie' => 'Gato'])) ?>">Gatos</a>
      <a class="chip <?= $especie === 'Outro' ? 'active' : '' ?>" href="<?= e(buildFeedFilterUrl(['especie' => 'Outro'])) ?>">Outros animais</a>
    </div>

    <form class="filter-inputs" method="GET" action="<?= e(baseUrl('feed.php')) ?>">
      <?php if ($especie !== ''): ?>
        <input type="hidden" name="especie" value="<?= e($especie) ?>">
      <?php endif; ?>

      <input
        class="form-control"
        type="text"
        name="cidade"
        maxlength="<?= PF_LIMITS['search_max'] ?>"
        value="<?= e($cidade) ?>"
        placeholder="Cidade, bairro ou nome do pet (ex.: Cacoal)"
      >

      <select class="form-control" name="status" aria-label="Filtrar por status">
        <option value="" <?= $status === '' ? 'selected' : '' ?>>Todos os status</option>
        <option value="perdido" <?= $status === 'perdido' ? 'selected' : '' ?>>Apenas perdidos</option>
        <option value="encontrado" <?= $status === 'encontrado' ? 'selected' : '' ?>>Encontrados</option>
      </select>

      <select class="form-control" name="ordem" aria-label="Ordenar publicações">
        <option value="recentes" <?= $ordem === 'recentes' ? 'selected' : '' ?>>Mais recentes</option>
        <option value="curtidas" <?= $ordem === 'curtidas' ? 'selected' : '' ?>>Mais curtidas</option>
        <option value="antigas" <?= $ordem === 'antigas' ? 'selected' : '' ?>>Mais antigas</option>
      </select>

      <button type="submit" class="btn btn-primary">Filtrar</button>
    </form>
  </section>

  <?php if (empty($publications)): ?>
    <div class="empty-state">
      <h2 style="margin:0 0 8px;font-size:1.2rem;">Nenhuma publicação encontrada</h2>
      <p style="margin:0 0 16px;color:var(--text-muted);">
        Tente limpar os filtros ou publique um novo alerta para ajudar a comunidade.
      </p>
      <a class="btn btn-outline" href="<?= e(baseUrl('feed.php')) ?>">Limpar filtros</a>
    </div>
  <?php else: ?>
    <div class="feed-stream">
      <?php foreach ($publications as $pub): ?>
        <?php require __DIR__ . '/includes/post_card.php'; ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
