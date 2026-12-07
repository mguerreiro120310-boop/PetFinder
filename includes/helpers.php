<?php
declare(strict_types=1);

/**
 * Escapa texto para saída segura em HTML.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Formata data YYYY-MM-DD para DD/MM/YYYY.
 */
function formatDateBr(?string $date): string
{
    if (!$date) {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d', substr($date, 0, 10));
    return $dt ? $dt->format('d/m/Y') : $date;
}

/**
 * Formata data/hora YYYY-MM-DD HH:MM:SS para DD/MM/YYYY às HH:MM.
 */
function formatDateTimeBr(?string $datetime): string
{
    if (!$datetime) {
        return '';
    }
    try {
        $dt = new DateTime($datetime);
        return $dt->format('d/m/Y \à\s H:i');
    } catch (Exception $e) {
        return $datetime;
    }
}

/**
 * Retorna texto amigável de tempo decorrido.
 */
function timeAgoBr(string $datetime): string
{
    try {
        $now = new DateTime('now');
        $past = new DateTime($datetime);
        $diff = $now->diff($past);

        if ($diff->invert === 0) {
            return 'agora mesmo';
        }
        if ($diff->days >= 30) {
            return formatDateBr($datetime);
        }
        if ($diff->days >= 1) {
            return $diff->days === 1 ? 'há 1 dia' : "há {$diff->days} dias";
        }
        if ($diff->h >= 1) {
            return $diff->h === 1 ? 'há 1 hora' : "há {$diff->h} horas";
        }
        if ($diff->i >= 1) {
            return $diff->i === 1 ? 'há 1 min' : "há {$diff->i} min";
        }
        return 'agora mesmo';
    } catch (Exception $e) {
        return formatDateBr($datetime);
    }
}

/**
 * Gera iniciais do nome para avatar.
 */
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    if (count($parts) === 0 || $parts[0] === '') {
        return 'PF';
    }
    $first = mb_substr($parts[0], 0, 1, 'UTF-8');
    $second = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($first . $second, 'UTF-8');
}

/**
 * Mascara telefone para proteção contra exposição pública desnecessária.
 */
function maskPhone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) < 8) {
        return 'Disponível após entrar';
    }
    $ddd = substr($digits, 0, 2);
    $last4 = substr($digits, -4);
    return "({$ddd}) *****-{$last4}";
}

/**
 * Armazena mensagem flash na sessão.
 */
function setFlash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

/**
 * Obtém e limpa mensagens flash da sessão.
 * @return array<int, array{type: string, message: string}>
 */
function getFlashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

/**
 * Envia resposta JSON e encerra execução.
 */
function jsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Calcula URL base relativa do projeto para links consistentes.
 */
function baseUrl(string $path = ''): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = preg_replace('#/(api|includes)$#', '', rtrim($scriptDir, '/'));
    $base = $base === '' ? '' : $base;
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? ($base ?: '/') : "{$base}/{$cleanPath}";
}
