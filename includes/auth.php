<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/helpers.php';

sendSecurityHeaders();

/**
 * Página amigável para erros inesperados (ex.: banco fora do ar),
 * sem expor caminhos, senhas ou detalhes técnicos ao visitante.
 */
set_exception_handler(static function (Throwable $e): void {
    error_log('[PetFinder] ' . get_class($e) . ': ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $isApi = str_contains(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/api/');
    if ($isApi) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => 'Serviço temporariamente indisponível. Tente novamente em instantes.'], JSON_UNESCAPED_UNICODE);
        return;
    }
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>PetFinder — Indisponível</title></head>'
        . '<body style="font-family:sans-serif;background:#f8fafc;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;">'
        . '<div style="max-width:440px;text-align:center;padding:24px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;">'
        . '<h1 style="color:#047857;margin-top:0;">PetFinder</h1>'
        . '<p>O serviço está temporariamente indisponível. Tente novamente em instantes.</p>'
        . '</div></body></html>';
});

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
