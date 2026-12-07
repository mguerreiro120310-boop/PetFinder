<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/posts_repo.php';

$currentPage = 'index.php';
$pageTitle = 'PetFinder — Seu melhor amigo pode estar mais perto do que você imagina';

$user = currentUser();
$stats = fetchPlatformStats();
$recentPosts = fetchPublications(['limit' => 3], $user ? (int) $user['id_usuario'] : null);
$featuredPost = $recentPosts[0] ?? null;

require_once __DIR__ . '/includes/header.php';
?>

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

      <div class="hero-cta">
        <a class="btn btn-primary btn-lg" href="<?= e(baseUrl('feed.php')) ?>">
          Visualizar animais perdidos
        </a>
        <a class="btn btn-orange btn-lg" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">
          Publicar animal perdido
        </a>
        <?php if (!$user): ?>
          <a class="btn btn-outline btn-lg" href="<?= e(baseUrl('auth.php?tab=cadastro')) ?>">
            Cadastrar-se
          </a>
        <?php endif; ?>
      </div>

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
          <div class="stat-value"><?= $stats['comunidade'] ?></div>
          <div class="stat-label">Membros ativos</div>
        </div>
      </div>
    </div>

    <div>
      <?php if ($featuredPost): ?>
        <div class="hero-showcase">
          <img src="<?= e(baseUrl($featuredPost['foto'])) ?>" alt="Destaque: <?= e($featuredPost['animal_nome']) ?>">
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
              <?= (int) $featuredPost['total_curtidas'] ?> curtidas • <?= (int) $featuredPost['total_comentarios'] ?> comentários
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
        <h3>Crie sua conta gratuita</h3>
        <p>Cadastre-se com seu nome, e-mail e telefone. Seus dados de contato ficam protegidos contra exposição pública desnecessária.</p>
      </div>
      <div class="step-card">
        <div class="step-number">2</div>
        <h3>Publique o alerta do pet</h3>
        <p>Envie uma foto nítida, informe espécie, raça, porte, características e o bairro onde o animal desapareceu.</p>
      </div>
      <div class="step-card">
        <div class="step-number">3</div>
        <h3>Comunidade conectada</h3>
        <p>As pessoas curtem, comentam pistas em tempo real, compartilham e entram em contato quando avistam o animal.</p>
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
            <div class="preview-card-img">
              <img src="<?= e(baseUrl($post['foto'])) ?>" alt="<?= e($post['animal_nome']) ?>" loading="lazy">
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
