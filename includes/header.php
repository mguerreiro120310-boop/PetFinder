<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$currentUser = currentUser();
$currentPage = $currentPage ?? basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$pageTitle = $pageTitle ?? 'PetFinder — Encontre seu melhor amigo';
$flashes = getFlashes();
$base = rtrim(baseUrl(''), '/');
$csrf = csrfToken();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <meta name="base-url" content="<?= e($base) ?>">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <?php $cssVer = @filemtime(__DIR__ . '/../assets/css/style.css') ?: '20261209'; ?>
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/style.css')) ?>?v=<?= e((string) $cssVer) ?>">
</head>
<body>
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
        <?php if ($currentUser): ?>
          <a class="nav-link <?= $currentPage === 'perfil.php' ? 'active' : '' ?>" href="<?= e(baseUrl('perfil.php')) ?>">Meu Perfil</a>
        <?php endif; ?>
        <?php if (isAdmin()): ?>
          <a class="nav-link <?= $currentPage === 'admin.php' ? 'active' : '' ?>" href="<?= e(baseUrl('admin.php')) ?>">Admin</a>
        <?php endif; ?>
      </nav>

      <div class="nav-actions">
        <?php if ($currentUser): ?>
          <a class="nav-user-pill" href="<?= e(baseUrl('perfil.php')) ?>" title="Ver perfil">
            <span class="avatar avatar-sm"><?= e(initials($currentUser['nome'])) ?></span>
            <span><?= e(explode(' ', $currentUser['nome'])[0]) ?></span>
          </a>
          <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('logout.php')) ?>">Sair</a>
        <?php else: ?>
          <a class="btn btn-outline btn-sm" href="<?= e(baseUrl('auth.php?tab=login')) ?>">Entrar</a>
          <a class="btn btn-primary btn-sm" href="<?= e(baseUrl('auth.php?tab=cadastro')) ?>">Cadastrar-se</a>
        <?php endif; ?>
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
