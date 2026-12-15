<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$currentPage = $currentPage ?? basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$pageTitle = $pageTitle ?? 'PetFinder — Encontre seu melhor amigo';
$flashes = getFlashes();
$base = rtrim(baseUrl(''), '/');
$csrf = csrfToken();
$cssVer = @filemtime(__DIR__ . '/../assets/css/style.css') ?: '20261209';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <meta name="base-url" content="<?= e($base) ?>">
  <meta name="theme-color" content="#3d6294">
  <meta name="description" content="PetFinder — Comunidade unida para encontrar animais desaparecidos e reuni-los com suas famílias.">
  <?php
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
    $origin = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $ogImage = $origin . baseUrl('assets/img/banner-pet.jpg');
  ?>
  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= e($pageTitle) ?>">
  <meta property="og:description" content="Seu melhor amigo pode estar mais perto do que você imagina. Publique alertas e ajude a encontrar animais perdidos.">
  <meta property="og:image" content="<?= e($ogImage) ?>">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="PetFinder">
  <link rel="manifest" href="<?= e(baseUrl('manifest.php')) ?>">
  <link rel="icon" type="image/svg+xml" href="<?= e(baseUrl('assets/img/favicon.svg')) ?>">
  <link rel="apple-touch-icon" href="<?= e(baseUrl('assets/img/icon-192.png')) ?>">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/style.css')) ?>?v=<?= e((string) $cssVer) ?>">
</head>
<?php
$pageGradientClass = match ($currentPage) {
    'index.php' => 'page-gradient page-home',
    'feed.php' => 'page-gradient page-feed',
    'recompensas.php' => 'page-gradient page-recompensas',
    'cadastrar_animal.php' => 'page-gradient page-cadastrar',
    default => 'page-gradient page-publicacao',
};
?>
<body class="<?= e($pageGradientClass) ?>">
  <header class="navbar">
    <div class="container navbar-inner">
      <a class="brand" href="<?= e(baseUrl('index.php')) ?>">
        <span class="brand-icon" aria-hidden="true">
          <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="4" r="2"/><circle cx="18" cy="8" r="2"/><circle cx="20" cy="16" r="2"/><path d="M9 10a5 5 0 0 1 5 5v3.5a3.5 3.5 0 0 1-6.84 1.045Q6.52 17.48 4.46 16.84A3.5 3.5 0 0 1 5.5 10Z"/>
          </svg>
        </span>
        <span>Pet<span class="brand-accent">Finder</span></span>
      </a>

      <nav class="nav-links" aria-label="Navegação principal">
        <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="<?= e(baseUrl('index.php')) ?>">Início</a>
        <a class="nav-link <?= $currentPage === 'feed.php' ? 'active' : '' ?>" href="<?= e(baseUrl('feed.php')) ?>">Feed</a>
        <a class="nav-link <?= $currentPage === 'recompensas.php' ? 'active' : '' ?>" href="<?= e(baseUrl('recompensas.php')) ?>">Recompensas</a>
        <a class="nav-link <?= $currentPage === 'cadastrar_animal.php' ? 'active' : '' ?>" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">Reportar Perdido</a>
      </nav>

      <div class="nav-actions">
        <button type="button" id="pwa-install-btn" class="btn btn-outline btn-sm" style="display:none;" aria-label="Instalar aplicativo PetFinder">
          Instalar App
        </button>
        <a class="btn btn-orange btn-sm" href="<?= e(baseUrl('cadastrar_animal.php')) ?>">+ Reportar Perdido</a>
      </div>
    </div>
  </header>

  <?php if ($flashes): ?>
    <div class="container flash-stack">
      <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>">
          <span><?= e($flash['message']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
