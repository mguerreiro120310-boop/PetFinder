<?php
declare(strict_types=1);

/**
 * Renderiza um card de publicação estilo Instagram com carrossel de até 3 fotos.
 * Requer variável: $pub (array).
 */
$canManage = in_array((int) ($pub['id_publicacao'] ?? 0), $_SESSION['guest_pubs'] ?? [], true);
$isFound = $pub['status'] === 'encontrado';
$pubId = (int) $pub['id_publicacao'];
$fotos = !empty($pub['fotos']) && is_array($pub['fotos']) ? $pub['fotos'] : [$pub['foto_url'] ?? resolvePhotoUrl($pub['foto'] ?? '')];
$fotoCount = count($fotos);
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

  <div class="post-media" <?= $fotoCount > 1 ? 'data-carousel' : '' ?>>
    <?php foreach ($fotos as $idx => $fotoUrl): ?>
      <div class="carousel-slide pet-photo-frame <?= $idx === 0 ? 'active' : '' ?>" data-carousel-slide="<?= $idx ?>">
        <img class="pet-photo-bg" src="<?= e($fotoUrl) ?>" alt="" aria-hidden="true" loading="lazy">
        <img
          class="pet-photo-fg"
          src="<?= e($fotoUrl) ?>"
          alt="Foto <?= $idx + 1 ?> de <?= e($pub['animal_nome']) ?> (<?= e($pub['especie']) ?>)"
          loading="lazy"
        >
      </div>
    <?php endforeach; ?>

    <?php if ($fotoCount > 1): ?>
      <span class="carousel-counter" data-carousel-counter>1 / <?= $fotoCount ?></span>
      <button type="button" class="carousel-btn carousel-prev" data-carousel-prev aria-label="Foto anterior">‹</button>
      <button type="button" class="carousel-btn carousel-next" data-carousel-next aria-label="Próxima foto">›</button>
      <div class="carousel-dots">
        <?php for ($i = 0; $i < $fotoCount; $i++): ?>
          <button type="button" class="carousel-dot <?= $i === 0 ? 'active' : '' ?>" data-carousel-dot="<?= $i ?>" aria-label="Ver foto <?= $i + 1 ?>"></button>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="post-actions">
    <div class="post-actions-left">
      <button type="button"
              class="icon-action"
              data-focus-comment
              data-pub-id="<?= $pubId ?>"
              aria-label="Comentar publicação">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        <span data-comment-count="<?= $pubId ?>"><?= e(formatCommentsLabel((int) $pub['total_comentarios'])) ?></span>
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
        <?= $isFound ? e($pub['animal_nome']) . ' já voltou para casa!' : 'Ajude a encontrar ' . e($pub['animal_nome']) . '!' ?>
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
        <?= e(maskPhone($pub['contato'])) ?> (clique em "Tenho informações")
      </span>
    </div>

    <div class="post-cta-row">
      <?php if (!$isFound): ?>
        <button type="button" class="btn btn-orange btn-sm" data-contact-btn data-pub-id="<?= $pubId ?>">
          Tenho informações sobre <?= e($pub['animal_nome']) ?>
        </button>
      <?php endif; ?>

      <?php if ($canManage): ?>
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

    <form class="comment-form comment-form-guest" data-comment-form data-pub-id="<?= $pubId ?>">
      <input
        class="form-control comment-name-input"
        type="text"
        name="autor_nome"
        data-comment-author
        minlength="<?= PF_LIMITS['user_name_min'] ?>"
        maxlength="<?= PF_LIMITS['user_name_max'] ?>"
        placeholder="Seu nome"
        required
      >
      <div class="comment-input-row">
        <input
          id="comment-input-<?= $pubId ?>"
          class="form-control"
          type="text"
          name="texto"
          minlength="<?= PF_LIMITS['comment_min'] ?>"
          maxlength="<?= PF_LIMITS['comment_max'] ?>"
          placeholder="Escreva uma pista ou mensagem de apoio..."
          required
        >
        <button type="submit" class="btn btn-primary btn-sm">Enviar</button>
      </div>
      <div class="comment-char-hint" data-char-counter="comment-input-<?= $pubId ?>">0 / <?= PF_LIMITS['comment_max'] ?></div>
    </form>
  </section>
</article>
