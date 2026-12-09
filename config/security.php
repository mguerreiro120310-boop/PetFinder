<?php
declare(strict_types=1);

/**
 * Limites centralizados de caracteres para validação (HTML + PHP).
 */
const PF_LIMITS = [
    'user_name_min'      => 3,
    'user_name_max'      => 40,
    'user_email_min'     => 5,
    'user_email_max'     => 150,
    'user_phone_min'     => 10,
    'user_phone_max'     => 20,
    'user_pass_min'      => 6,
    'user_pass_max'      => 72,
    'pet_name_min'       => 2,
    'pet_name_max'       => 40,
    'pet_breed_max'      => 100,
    'pet_color_min'      => 2,
    'pet_color_max'      => 60,
    'pet_location_min'   => 4,
    'pet_location_max'   => 180,
    'pet_desc_min'       => 10,
    'pet_desc_max'       => 1000,
    'comment_min'        => 1,
    'comment_max'        => 500,
    'search_max'         => 100,
    'reward_value_min'   => 2,
    'reward_value_max'   => 60,
    'reward_details_max' => 200,
];

/**
 * Envia cabeçalhos HTTP de segurança para proteção contra XSS/clickjacking/MIME sniffing.
 */
function sendSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

/**
 * Valida tamanho mínimo e máximo (UTF-8) de um campo textual.
 */
function validateCharLength(string $value, int $min, int $max, string $fieldLabel): ?string
{
    $len = mb_strlen($value, 'UTF-8');
    if ($len < $min) {
        return "{$fieldLabel} deve ter pelo menos {$min} caracteres.";
    }
    if ($len > $max) {
        return "{$fieldLabel} deve ter no máximo {$max} caracteres (atual: {$len}).";
    }
    return null;
}

/**
 * Valida data real no formato YYYY-MM-DD e impede datas no futuro.
 */
function validatePastDate(string $date, string $fieldLabel = 'A data'): ?string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        return "{$fieldLabel} deve estar em um formato válido.";
    }
    if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return "{$fieldLabel} informada não é uma data válida.";
    }
    if ($date > date('Y-m-d')) {
        return "{$fieldLabel} não pode ser uma data futura.";
    }
    return null;
}

/**
 * Obtém ou gera a chave simétrica de 256 bits (AES-256-GCM) para criptografia em repouso.
 */
function getAppEncryptionKey(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }

    $envKey = getenv('PETFINDER_APP_KEY');
    if (is_string($envKey) && $envKey !== '') {
        $key = hash('sha256', $envKey, true);
        return $key;
    }

    $keyFile = __DIR__ . '/.app.key';
    if (is_file($keyFile)) {
        $raw = trim((string) file_get_contents($keyFile));
        $decoded = base64_decode($raw, true);
        if ($decoded !== false && strlen($decoded) === 32) {
            $key = $decoded;
            return $key;
        }
    }

    throw new RuntimeException('Configure PETFINDER_APP_KEY.');
}

/**
 * Criptografa dados sensíveis (ex.: telefone/contato) usando AES-256-GCM autenticado.
 */
function encryptSensitive(string $plaintext): string
{
    $plaintext = trim($plaintext);
    if ($plaintext === '') {
        return '';
    }
    if (str_starts_with($plaintext, 'enc:v1:')) {
        return $plaintext;
    }

    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $plaintext,
        'aes-256-gcm',
        getAppEncryptionKey(),
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16
    );

    if ($ciphertext === false) {
        throw new RuntimeException('Falha ao criptografar dado sensível.');
    }

    return 'enc:v1:' . base64_encode($iv . $tag . $ciphertext);
}

/**
 * Descriptografa dados armazenados com AES-256-GCM.
 */
function decryptSensitive(?string $stored): string
{
    if ($stored === null || $stored === '') {
        return '';
    }
    if (!str_starts_with($stored, 'enc:v1:')) {
        return $stored;
    }

    $blob = base64_decode(substr($stored, 7), true);
    if ($blob === false || strlen($blob) <= 28) {
        return '';
    }

    $iv = substr($blob, 0, 12);
    $tag = substr($blob, 12, 16);
    $ciphertext = substr($blob, 28);

    $plaintext = openssl_decrypt(
        $ciphertext,
        'aes-256-gcm',
        getAppEncryptionKey(),
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return $plaintext === false ? '' : $plaintext;
}

/**
 * Gera hash seguro de senha usando Argon2id (com fallback para PASSWORD_DEFAULT).
 */
function hashPassword(string $password): string
{
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    return password_hash($password, $algo);
}

/**
 * Verifica a senha e indica se o hash deve ser atualizado para Argon2id.
 */
function passwordNeedsUpgrade(string $hash): bool
{
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    return password_needs_rehash($hash, $algo);
}
