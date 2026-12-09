<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$currentPage = 'index.php';
$pageTitle = 'PetFinder — Seu melhor amigo pode estar mais perto do que você imagina';

$stats = fetchPlatformStats();
$recentPosts = fetchPublications(['limit' => 3]);
$featuredPost = $recentPosts[0] ?? null;

require_once __DIR__ . '/includes/header.php';
?>

<section class="home-banner-wrap">
  <div class="container">
    <div class="home-banner">
      <div class="home-banner-content">
        <span class="home-banner-tag">PetFinder • Reencontros que transformam</span>
        <h2 class="home-banner-title">Cada compartilhamento pode trazer um melhor amigo de volta para casa.</h2>
        <p class="home-banner-text">
          Conectamos tutores e a comunidade em tempo real para localizar animais perdidos de forma rápida, solidária e sem burocracia.
        </p>
        <div class="home-banner-actions">
          <a class="btn btn-orange" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">Reportar animal perdido</a>
          <a class="btn btn-outline" href="<?= e(baseUrl('feed.php')) ?>" style="background:rgba(255,255,255,0.95);">Explorar feed</a>
        </div>
      </div>
      <div class="home-banner-media">
        <?php $bannerVer = @filemtime(__DIR__ . '/assets/img/banner-pet.jpg') ?: '2'; ?>
        <img src="<?= e(baseUrl('assets/img/banner-pet.jpg')) ?>?v=<?= e((string) $bannerVer) ?>" alt="Filhote de gato esperando reencontro com sua família">
      </div>
    </div>
  </div>
</section>

<section class="hero">
  <div class="container hero-grid">
    <div>
      <div class="hero-pill">
        <span class="badge-dot" style="background:var(--orange-500);"></span>
        Rede social de localização de animais perdidos
      </div>
      <h1>Seu melhor amigo pode estar <span>mais perto</span> do que você imagina.</h1>
      <p class="hero-lead">
        Uma comunidade unida para encontrar animais desaparecidos e reuni-los com suas famílias.
        Publique alertas com fotos, compartilhe pistas e ajude um pet a voltar para casa.
      </p>

      <div class="stats-row">
        <div class="stat-card">
          <div class="stat-value orange"><?= $stats['perdidos'] ?></div>
          <div class="stat-label">Alertas ativos</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?= $stats['encontrados'] ?></div>
          <div class="stat-label">Pets encontrados</div>
        </div>
        <div class="stat-card">
          <div class="stat-value" style="color:var(--green-700);"><?= $stats['com_recompensa'] ?></div>
          <div class="stat-label">Com recompensa</div>
        </div>
      </div>
    </div>

    <div>
      <?php if ($featuredPost): ?>
        <div class="hero-showcase">
          <div class="pet-photo-frame hero-showcase-frame">
            <img class="pet-photo-bg" src="<?= e($featuredPost['foto_url']) ?>" alt="" aria-hidden="true">
            <img class="pet-photo-fg" src="<?= e($featuredPost['foto_url']) ?>" alt="Destaque: <?= e($featuredPost['animal_nome']) ?>">
          </div>
          <div class="hero-showcase-meta">
            <div>
              <div style="font-weight:800;font-size:1.05rem;">
                <?= e($featuredPost['animal_nome']) ?> • <?= e($featuredPost['especie']) ?>
              </div>
              <div style="font-size:0.84rem;color:var(--text-muted);">
                <?= e($featuredPost['localizacao']) ?> • <?= e(formatDateBr($featuredPost['data_desaparecimento'])) ?>
              </div>
            </div>
            <?php if ($featuredPost['status'] === 'encontrado'): ?>
              <span class="badge badge-found"><span class="badge-dot"></span>Encontrado</span>
            <?php else: ?>
              <span class="badge badge-lost"><span class="badge-dot"></span>Animal perdido</span>
            <?php endif; ?>
          </div>
          <div style="margin-top:12px;display:flex;justify-content:space-between;align-items:center;gap:10px;">
            <span style="font-size:0.84rem;color:var(--text-muted);">
              <?= e(formatCommentsLabel((int) $featuredPost['total_comentarios'])) ?>
            </span>
            <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('publicacao.php?id=' . (int) $featuredPost['id_publicacao'])) ?>">
              Ver publicação
            </a>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-header">
      <div>
        <h2 class="section-title">Como o PetFinder funciona</h2>
        <p class="section-subtitle">Em poucos passos você mobiliza vizinhos e protetores da sua cidade.</p>
      </div>
    </div>

    <div class="steps-grid">
      <div class="step-card">
        <div class="step-number">1</div>
        <h3>Publique sem burocracia</h3>
        <p>Não precisa criar conta para reportar um desaparecimento: informe seu nome, telefone, dados do pet e até 3 fotos.</p>
      </div>
      <div class="step-card">
        <div class="step-number">2</div>
        <h3>Destaque no feed e recompensas</h3>
        <p>O alerta aparece no feed da comunidade com fotos, bairro e opção de oferecer recompensa pelo reencontro.</p>
      </div>
      <div class="step-card">
        <div class="step-number">3</div>
        <h3>Comunidade conectada</h3>
        <p>As pessoas comentam pistas em tempo real, compartilham o link direto e entram em contato quando avistam o animal.</p>
      </div>
    </div>
  </div>
</section>

<section class="section" style="padding-top:10px;">
  <div class="container">
    <div class="section-header">
      <div>
        <h2 class="section-title">Publicações recentes</h2>
        <p class="section-subtitle">Ajude a compartilhar ou confira se algum desses animais foi visto perto de você.</p>
      </div>
      <a class="btn btn-outline" href="<?= e(baseUrl('feed.php')) ?>">Abrir feed completo</a>
    </div>

    <?php if (empty($recentPosts)): ?>
      <div class="empty-state">
        <p style="margin:0 0 12px;color:var(--text-muted);">Nenhuma publicação cadastrada ainda.</p>
        <a class="btn btn-primary" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">Criar primeira publicação</a>
      </div>
    <?php else: ?>
      <div class="preview-grid">
        <?php foreach ($recentPosts as $post): ?>
          <article class="preview-card">
            <div class="preview-card-img pet-photo-frame">
              <img class="pet-photo-bg" src="<?= e($post['foto_url']) ?>" alt="" aria-hidden="true" loading="lazy">
              <img class="pet-photo-fg" src="<?= e($post['foto_url']) ?>" alt="<?= e($post['animal_nome']) ?>" loading="lazy">
              <?php if ($post['status'] === 'encontrado'): ?>
                <span class="badge badge-found"><span class="badge-dot"></span>Encontrado</span>
              <?php else: ?>
                <span class="badge badge-lost"><span class="badge-dot"></span>Animal perdido</span>
              <?php endif; ?>
            </div>
            <div class="preview-card-body">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                <strong style="font-size:1.08rem;"><?= e($post['animal_nome']) ?></strong>
                <span style="font-size:0.8rem;color:var(--text-muted);"><?= e($post['especie']) ?></span>
              </div>
              <div style="font-size:0.84rem;color:var(--text-muted);">
                <?= e($post['localizacao']) ?> • <?= e(formatDateBr($post['data_desaparecimento'])) ?>
              </div>
              <p style="margin:0;font-size:0.88rem;color:#334155;flex:1;">
                <?= e(mb_strimwidth($post['descricao'], 0, 98, '...', 'UTF-8')) ?>
              </p>
              <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('publicacao.php?id=' . (int) $post['id_publicacao'])) ?>">
                Ver detalhes e ajudar
              </a>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
