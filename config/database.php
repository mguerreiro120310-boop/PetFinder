<?php
declare(strict_types=1);

/**
 * Configuração de conexão com o banco MySQL (Filess.io).
 * A senha NÃO fica no código: defina PETFINDER_DB_PASS no Render
 * (ou no ambiente local). As demais variáveis PETFINDER_DB_* podem
 * sobrescrever os valores padrão abaixo.
 */
define('DB_HOST', getenv('PETFINDER_DB_HOST') ?: '8inuzy.h.filess.io');
define('DB_PORT', getenv('PETFINDER_DB_PORT') ?: '61032');
define('DB_NAME', getenv('PETFINDER_DB_NAME') ?: 'PetFinder_equipment');
define('DB_USER', getenv('PETFINDER_DB_USER') ?: 'PetFinder_equipment');
define('DB_PASS', (string) getenv('PETFINDER_DB_PASS'));

/**
 * Retorna instância singleton de PDO conectada ao banco.
 */
function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 10,
    ];

    // Só tenta portas alternativas quando o banco é local (XAMPP).
    $isLocal = in_array(DB_HOST, ['127.0.0.1', 'localhost', '::1'], true);
    $portsToTry = $isLocal
        ? array_values(array_unique([DB_PORT, '3308', '3306']))
        : [DB_PORT];

    $lastException = null;
    foreach ($portsToTry as $port) {
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                DB_HOST,
                $port,
                DB_NAME
            );
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            return $pdo;
        } catch (PDOException $e) {
            $lastException = $e;
        }
    }

    // Detalhes vão apenas para o log do servidor (não aparecem para o visitante).
    error_log('[PetFinder] Falha na conexão com o banco: ' . ($lastException ? $lastException->getMessage() : 'erro desconhecido'));
    throw new RuntimeException('Não foi possível conectar ao banco de dados.');
}
