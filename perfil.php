<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

// Contas casuais foram desativadas; redireciona para o feed.
header('Location: ' . baseUrl('feed.php'));
exit;
