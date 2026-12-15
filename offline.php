<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
$cssVer = @filemtime(__DIR__ . '/assets/css/style.css') ?: '20261215';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#3d6294">
  <link rel="icon" type="image/svg+xml" href="<?= e(baseUrl('assets/img/favicon.svg')) ?>">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/style.css')) ?>?v=<?= e((string) $cssVer) ?>">
  <title>Sem conexão — PetFinder</title>
</head>
<body class="page-gradient page-home" style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;">
  <main class="card" style="max-width:430px;text-align:center;padding:32px 24px;">
    <img src="<?= e(baseUrl('assets/img/icon-192.png')) ?>" alt="PetFinder" width="76" height="76" style="margin:0 auto 16px;border-radius:20px;box-shadow:var(--shadow-md);">
    <h1 style="margin:0 0 8px;font-size:1.45rem;">Você está sem internet</h1>
    <p style="margin:0 0 20px;color:var(--text-muted);font-size:0.95rem;">
      Verifique sua conexão Wi-Fi ou dados móveis para carregar os alertas mais recentes do PetFinder.
    </p>
    <button type="button" class="btn btn-primary btn-lg" style="width:100%;" onclick="window.location.reload()">
      Tentar novamente
    </button>
  </main>
</body>
</html>
