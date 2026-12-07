<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

logoutUser();
session_start();
setFlash('success', 'Você saiu da sua conta.');
header('Location: ' . baseUrl('index.php'));
exit;
