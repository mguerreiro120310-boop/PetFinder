<?php
declare(strict_types=1);

/**
 * Configuração de conexão com o MariaDB/MySQL do XAMPP.
 * Porta padrão configurada neste ambiente XAMPP: 3308 (com fallback automático para 3306).
 */
define('PETFINDER_DB_HOST', getenv('PETFINDER_DB_HOST') ?: '8inuzy.h.filess.io');
define('PETFINDER_DB_PORT', getenv('PETFINDER_DB_PORT') ?: '61032');
define('PETFINDER_DB_NAME', getenv('PETFINDER_DB_NAME') ?: 'PetFinder_equipment');
define('PETFINDER_DB_USER', getenv('PETFINDER_DB_USER') ?: 'PetFinder_equipment');
define('PETFINDER_DB_PASS', getenv('PETFINDER_DB_PASS') ?: 'b55026e23110b7dfca5687ad6812815053b9278d');

/**
 * Retorna instância singleton de PDO conectada ao banco `petfinder`.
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
    ];

    $portsToTry = array_values(array_unique([DB_PORT, '3308', '3306']));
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

    throw new RuntimeException(
        'Não foi possível conectar ao banco de dados MariaDB/MySQL do XAMPP. Verifique se o serviço MySQL está ativo e o banco `petfinder` foi importado. Detalhe: '
        . ($lastException ? $lastException->getMessage() : 'Erro desconhecido')
    );
}
