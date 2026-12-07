<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/helpers.php';

sendSecurityHeaders();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => getenv('PETFINDER_COOKIE_SECURE') === '1',
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Retorna os dados do usuário autenticado (com telefone descriptografado) ou null.
 */
function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $cachedUser = false;
    if ($cachedUser !== false) {
        return $cachedUser;
    }

    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'SELECT id_usuario, nome, email, telefone, data_cadastro
         FROM usuarios
         WHERE id_usuario = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch() ?: null;

    if (!$user) {
        unset($_SESSION['user_id']);
        $cachedUser = null;
        return null;
    }

    $user['telefone'] = decryptSensitive($user['telefone']);
    $cachedUser = $user;
    return $user;
}

function isLoggedIn(): bool
{
    return currentUser() !== null;
}

function requireLogin(string $redirectTo = 'auth.php'): array
{
    $user = currentUser();
    if (!$user) {
        setFlash('warning', 'Entre na sua conta ou cadastre-se para continuar.');
        header('Location: ' . baseUrl($redirectTo));
        exit;
    }
    return $user;
}

function loginUser(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}

function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(?string $token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}
