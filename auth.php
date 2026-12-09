<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

// O login agora é exclusivo para administradores.
header('Location: ' . baseUrl('admin.php'));
exit;
