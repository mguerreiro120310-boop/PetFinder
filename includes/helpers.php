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
        return 'Clique em "Tenho informações"';
    }
    $ddd = substr($digits, 0, 2);
    $last4 = substr($digits, -4);
    return "({$ddd}) *****-{$last4}";
}

/**
 * Formata rótulo de comentários com concordância singular/plural.
 */
function formatCommentsLabel(int $count): string
{
    return $count === 1 ? '1 comentário' : "{$count} comentários";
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
    $base = preg_replace('#/(api|includes|admin)$#', '', rtrim($scriptDir, '/'));
    $base = $base === '' ? '' : $base;
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? ($base ?: '/') : "{$base}/{$cleanPath}";
}

/**
 * Redimensiona e comprime imagem (quando GD está disponível) para ocupar
 * pouco espaço no banco de dados (ideal para Filess.io / Render).
 *
 * @return array{mime: string, data: string}
 */
function compressImageForDb(string $tmpPath, string $mime, int $maxDim = 1100, int $quality = 78): array
{
    $raw = (string) file_get_contents($tmpPath);
    if ($raw === '' || !function_exists('imagecreatefromstring')) {
        return ['mime' => $mime, 'data' => $raw];
    }

    $img = @imagecreatefromstring($raw);
    if ($img === false) {
        return ['mime' => $mime, 'data' => $raw];
    }

    $w = imagesx($img);
    $h = imagesy($img);
    $target = $img;

    if ($w > $maxDim || $h > $maxDim) {
        $ratio = min($maxDim / $w, $maxDim / $h);
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $resized = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($resized, 255, 255, 255);
        imagefilledrectangle($resized, 0, 0, $nw, $nh, $white);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $target = $resized;
    }

    ob_start();
    imagejpeg($target, null, $quality);
    $jpeg = (string) ob_get_clean();
    imagedestroy($target);

    if ($jpeg !== '' && strlen($jpeg) < strlen($raw)) {
        return ['mime' => 'image/jpeg', 'data' => $jpeg];
    }

    return ['mime' => $mime, 'data' => $raw];
}

/**
 * Resolve o caminho de uma foto (do banco via foto.php?id=... ou arquivo local existente).
 * Caso o arquivo legado não exista no disco (ex.: Render sem disco), usa fallback seguro.
 */
function resolvePhotoUrl(?string $photoPath): string
{
    $photoPath = trim((string) $photoPath);
    if ($photoPath === '') {
        return baseUrl('foto.php?id=0');
    }
    if (str_starts_with($photoPath, 'foto.php')) {
        return baseUrl($photoPath);
    }
    $localFile = dirname(__DIR__) . '/' . ltrim($photoPath, '/');
    if (is_file($localFile)) {
        return baseUrl($photoPath);
    }
    return baseUrl('foto.php?id=0');
}
