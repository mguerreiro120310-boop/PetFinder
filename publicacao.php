<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$currentUser = currentUser();
$pubId = (int) ($_GET['id'] ?? 0);
$posts = $pubId > 0
    ? fetchPublications(['publicacao_id' => $pubId], $currentUser ? (int) $currentUser['id_usuario'] : null)
    : [];
$pub = $posts[0] ?? null;

$currentPage = 'feed.php';
$pageTitle = $pub ? ($pub['animal_nome'] . ' — PetFinder') : 'Publicação não encontrada — PetFinder';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container container-narrow feed-layout">
  <div style="margin-bottom:16px;">
    <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('feed.php')) ?>">← Voltar para o feed</a>
  </div>

  <?php if (!$pub): ?>
    <div class="empty-state">
      <h1 style="margin:0 0 8px;font-size:1.3rem;">Publicação não encontrada</h1>
      <p style="margin:0 0 16px;color:var(--text-muted);">Este alerta pode ter sido removido pelo tutor.</p>
      <a class="btn btn-primary" href="<?= e(baseUrl('feed.php')) ?>">Ver todas as publicações</a>
    </div>
  <?php else: ?>
    <?php require __DIR__ . '/includes/post_card.php'; ?>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
