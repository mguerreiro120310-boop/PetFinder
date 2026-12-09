<?php
declare(strict_types=1);

/**
 * Configuração de conexão com o banco MySQL (Filess.io / XAMPP).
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
            ensureSchemaUpgraded($pdo);
            return $pdo;
        } catch (PDOException $e) {
            $lastException = $e;
        }
    }

    // Detalhes vão apenas para o log do servidor (não aparecem para o visitante).
    error_log('[PetFinder] Falha na conexão com o banco: ' . ($lastException ? $lastException->getMessage() : 'erro desconhecido'));
    throw new RuntimeException('Não foi possível conectar ao banco de dados.');
}

/**
 * Garante de forma idempotente que bancos já existentes (ex.: Filess.io ou XAMPP)
 * recebam as colunas e tabelas da atualização (fotos no banco, publicação sem login e admin).
 */
function ensureSchemaUpgraded(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['pf_schema_v4'])) {
        return;
    }

    try {
        // 1. Tabela de fotos no banco (até 3 fotos por animal, persistem no Render)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `animal_fotos` (
              `id_foto` INT AUTO_INCREMENT PRIMARY KEY,
              `id_animal` INT NOT NULL,
              `ordem` TINYINT NOT NULL DEFAULT 1,
              `mime_type` VARCHAR(50) NOT NULL,
              `dados` MEDIUMBLOB NOT NULL,
              `data_upload` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              CONSTRAINT `fk_animal_fotos_animal`
                FOREIGN KEY (`id_animal`) REFERENCES `animais` (`id_animal`)
                ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 2. Coluna is_admin em usuarios
        $hasIsAdmin = (bool) $pdo->query("
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'is_admin'
            LIMIT 1
        ")->fetchColumn();
        if (!$hasIsAdmin) {
            $pdo->exec('ALTER TABLE `usuarios` ADD COLUMN `is_admin` TINYINT(1) NOT NULL DEFAULT 0 AFTER `telefone`');
        }

        // 3. Coluna tutor_nome em publicacoes (para publicações sem login)
        $hasTutorNome = (bool) $pdo->query("
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'publicacoes' AND COLUMN_NAME = 'tutor_nome'
            LIMIT 1
        ")->fetchColumn();
        if (!$hasTutorNome) {
            $pdo->exec('ALTER TABLE `publicacoes` ADD COLUMN `tutor_nome` VARCHAR(40) NULL DEFAULT NULL AFTER `id_animal`');
        }

        // 4. Permitir animais.id_usuario NULL (publicação sem conta)
        $nullable = (string) $pdo->query("
            SELECT IS_NULLABLE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'animais' AND COLUMN_NAME = 'id_usuario'
            LIMIT 1
        ")->fetchColumn();
        if ($nullable === 'NO') {
            $pdo->exec('ALTER TABLE `animais` MODIFY COLUMN `id_usuario` INT NULL DEFAULT NULL');
        }

        // 5. Permitir comentários sem login casual (autor_nome + id_usuario NULL)
        $hasAutorNome = (bool) $pdo->query("
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comentarios' AND COLUMN_NAME = 'autor_nome'
            LIMIT 1
        ")->fetchColumn();
        if (!$hasAutorNome) {
            $pdo->exec('ALTER TABLE `comentarios` ADD COLUMN `autor_nome` VARCHAR(40) NULL DEFAULT NULL AFTER `id_usuario`');
        }

        $cmNullable = (string) $pdo->query("
            SELECT IS_NULLABLE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comentarios' AND COLUMN_NAME = 'id_usuario'
            LIMIT 1
        ")->fetchColumn();
        if ($cmNullable === 'NO') {
            $pdo->exec('ALTER TABLE `comentarios` MODIFY COLUMN `id_usuario` INT NULL DEFAULT NULL');
        }

        // 6. Tabela dedicada de administradores e permissões (painel interno /admin)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `admin_usuarios` (
              `id_admin` INT AUTO_INCREMENT PRIMARY KEY,
              `nome` VARCHAR(40) NOT NULL,
              `usuario` VARCHAR(40) NOT NULL UNIQUE,
              `email` VARCHAR(150) NOT NULL UNIQUE,
              `senha` VARCHAR(255) NOT NULL,
              `papel` ENUM('super_admin', 'moderador', 'visualizador') NOT NULL DEFAULT 'moderador',
              `pode_editar` TINYINT(1) NOT NULL DEFAULT 1,
              `pode_excluir` TINYINT(1) NOT NULL DEFAULT 1,
              `pode_gerenciar_permissoes` TINYINT(1) NOT NULL DEFAULT 0,
              `ativo` TINYINT(1) NOT NULL DEFAULT 1,
              `ultimo_acesso` DATETIME NULL DEFAULT NULL,
              `data_cadastro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['pf_schema_v4'] = true;
        }
    } catch (Throwable $e) {
        error_log('[PetFinder] Aviso na migração automática de schema: ' . $e->getMessage());
    }
}
