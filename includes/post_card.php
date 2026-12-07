<?php
declare(strict_types=1);

/**
 * Renderiza um card de publicação estilo Instagram.
 * Requer variáveis: $pub (array), $currentUser (?array).
 */
$isOwner = $currentUser && (int) $currentUser['id_usuario'] === (int) $pub['id_usuario'];
$isFound = $pub['status'] === 'encontrado';
$pubId = (int) $pub['id_publicacao'];
?>
<article class="post-card" id="post-<?= $pubId ?>">
  <header class="post-header">
    <div class="post-author">
      <div class="avatar"><?= e(initials($pub['tutor_nome'])) ?></div>
      <div>
        <div class="post-author-name"><?= e($pub['tutor_nome']) ?></div>
        <div class="post-location">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
          <span><?= e($pub['localizacao']) ?> • <?= e(timeAgoBr($pub['data_publicacao'])) ?></span>
        </div>
      </div>
    </div>

    <?php if ($isFound): ?>
      <span class="badge badge-found"><span class="badge-dot"></span>Encontrado</span>
    <?php else: ?>
      <span class="badge badge-lost"><span class="badge-dot"></span>Animal perdido</span>
    <?php endif; ?>
  </header>

  <div class="post-media">
    <img src="<?= e(baseUrl($pub['foto'])) ?>" alt="Foto de <?= e($pub['animal_nome']) ?> (<?= e($pub['especie']) ?>)" loading="lazy">
  </div>

  <div class="post-actions">
    <div class="post-actions-left">
      <button type="button"
              class="icon-action <?= $pub['usuario_curtiu'] ? 'liked' : '' ?>"
              data-like-btn
              data-pub-id="<?= $pubId ?>"
              aria-label="Curtir publicação">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
        <span data-like-count><?= $pub['total_curtidas'] ?></span> curtidas
      </button>

      <button type="button"
              class="icon-action"
              data-focus-comment
              data-pub-id="<?= $pubId ?>"
              aria-label="Comentar publicação">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        <span data-comment-count="<?= $pubId ?>"><?= $pub['total_comentarios'] ?></span> comentários
      </button>
    </div>

    <button type="button"
            class="icon-action"
            data-share-btn
            data-pub-id="<?= $pubId ?>"
            data-pet-name="<?= e($pub['animal_nome']) ?>">
      <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
      <span>Compartilhar</span>
    </button>
  </div>

  <div class="post-body">
    <div class="post-title-row">
      <h2 class="post-pet-title">
        <?= e($pub['animal_nome']) ?> <?= $isFound ? 'já voltou para casa!' : 'está desaparecido!' ?>
      </h2>
    </div>

    <div class="post-specs">
      <span class="spec-tag"><?= e($pub['especie']) ?></span>
      <span class="spec-tag"><?= e($pub['raca']) ?></span>
      <span class="spec-tag">Cor: <?= e($pub['cor']) ?></span>
      <span class="spec-tag">Porte <?= e($pub['porte']) ?></span>
      <?php if (!empty($pub['oferece_recompensa']) && !$isFound): ?>
        <span class="badge badge-reward">Recompensa: <?= e($pub['recompensa_valor']) ?></span>
      <?php endif; ?>
    </div>

    <?php if (!empty($pub['oferece_recompensa']) && !$isFound): ?>
      <div class="reward-banner">
        <div>
          <div class="reward-banner-amount">Recompensa oferecida: <?= e($pub['recompensa_valor']) ?></div>
          <?php if (!empty($pub['recompensa_detalhes'])): ?>
            <div class="reward-banner-note"><?= e($pub['recompensa_detalhes']) ?></div>
          <?php endif; ?>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('recompensas.php')) ?>">Ver recompensas</a>
      </div>
    <?php endif; ?>

    <p class="post-desc"><?= nl2br(e($pub['descricao'])) ?></p>

    <div class="post-meta-line">
      <span><strong>Desapareceu em:</strong> <?= e(formatDateBr($pub['data_desaparecimento'])) ?></span>
      <span>
        <strong>Contato:</strong>
        <?= $currentUser ? e($pub['contato']) : e(maskPhone($pub['contato'])) . ' (entre para ver)' ?>
      </span>
    </div>

    <div class="post-cta-row">
      <?php if (!$isFound): ?>
        <button type="button" class="btn btn-orange btn-sm" data-contact-btn data-pub-id="<?= $pubId ?>">
          Tenho informações sobre <?= e($pub['animal_nome']) ?>
        </button>
      <?php endif; ?>

      <?php if ($isOwner): ?>
        <?php if (!$isFound): ?>
          <button type="button" class="btn btn-primary btn-sm" data-toggle-status data-pub-id="<?= $pubId ?>" data-target-status="encontrado">
            Marcar como Encontrado
          </button>
        <?php else: ?>
          <button type="button" class="btn btn-outline btn-sm" data-toggle-status data-pub-id="<?= $pubId ?>" data-target-status="perdido">
            Reabrir como Perdido
          </button>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <section class="post-comments" aria-label="Comentários">
    <div class="comment-list" id="comments-list-<?= $pubId ?>">
      <?php if (empty($pub['comentarios'])): ?>
        <div data-empty-comments style="font-size:0.85rem;color:var(--text-muted);">
          Nenhum comentário ainda. Seja o primeiro a ajudar!
        </div>
      <?php else: ?>
        <?php foreach ($pub['comentarios'] as $comment): ?>
          <div class="comment-item">
            <div class="avatar avatar-sm"><?= e(initials($comment['autor_nome'])) ?></div>
            <div class="comment-bubble">
              <div class="comment-head">
                <span class="comment-author"><?= e($comment['autor_nome']) ?></span>
                <span class="comment-time"><?= e(timeAgoBr($comment['data_comentario'])) ?></span>
              </div>
              <div><?= e($comment['texto']) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <form class="comment-form" data-comment-form data-pub-id="<?= $pubId ?>">
      <input
        id="comment-input-<?= $pubId ?>"
        class="form-control"
        type="text"
        name="texto"
        minlength="<?= PF_LIMITS['comment_min'] ?>"
        maxlength="<?= PF_LIMITS['comment_max'] ?>"
        placeholder="<?= $currentUser ? 'Escreva uma pista ou mensagem de apoio...' : 'Entre na sua conta para comentar...' ?>"
        required
      >
      <button type="submit" class="btn btn-primary btn-sm">Enviar</button>
    </form>
  </section>
</article>
