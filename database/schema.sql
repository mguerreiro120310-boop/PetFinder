-- Estrutura do banco PetFinder
-- Execute este arquivo DENTRO do banco já selecionado
-- (XAMPP: crie/selecione `petfinder`; Filess.io/Render: o banco já vem criado).
-- Selecione tudo (Ctrl+A) e execute de uma vez.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `usuarios` (
  `id_usuario` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(40) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `senha` VARCHAR(255) NOT NULL,
  `telefone` VARCHAR(255) NOT NULL,
  `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
  `data_cadastro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `animais` (
  `id_animal` INT AUTO_INCREMENT PRIMARY KEY,
  `id_usuario` INT NULL DEFAULT NULL,
  `nome` VARCHAR(40) NOT NULL,
  `especie` ENUM('Cachorro', 'Gato', 'Outro') NOT NULL,
  `raca` VARCHAR(100) NOT NULL,
  `cor` VARCHAR(60) NOT NULL,
  `porte` ENUM('Pequeno', 'Médio', 'Grande') NOT NULL,
  `foto` VARCHAR(255) NOT NULL,
  `descricao` TEXT NOT NULL,
  CONSTRAINT `fk_animais_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `publicacoes` (
  `id_publicacao` INT AUTO_INCREMENT PRIMARY KEY,
  `id_animal` INT NOT NULL,
  `tutor_nome` VARCHAR(40) NULL DEFAULT NULL,
  `localizacao` VARCHAR(180) NOT NULL,
  `contato` VARCHAR(255) NOT NULL,
  `data_desaparecimento` DATE NOT NULL,
  `status` ENUM('perdido', 'encontrado') NOT NULL DEFAULT 'perdido',
  `oferece_recompensa` TINYINT(1) NOT NULL DEFAULT 0,
  `recompensa_valor` VARCHAR(60) NULL DEFAULT NULL,
  `recompensa_detalhes` VARCHAR(200) NULL DEFAULT NULL,
  `data_publicacao` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_publicacoes_animal`
    FOREIGN KEY (`id_animal`) REFERENCES `animais` (`id_animal`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `comentarios` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `id_usuario` INT NULL DEFAULT NULL,
  `autor_nome` VARCHAR(40) NULL DEFAULT NULL,
  `id_publicacao` INT NOT NULL,
  `texto` TEXT NOT NULL,
  `data_comentario` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_comentarios_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`)
    ON DELETE SET NULL,
  CONSTRAINT `fk_comentarios_publicacao`
    FOREIGN KEY (`id_publicacao`) REFERENCES `publicacoes` (`id_publicacao`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
