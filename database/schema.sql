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
  `data_cadastro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `animais` (
  `id_animal` INT AUTO_INCREMENT PRIMARY KEY,
  `id_usuario` INT NOT NULL,
  `nome` VARCHAR(40) NOT NULL,
  `especie` ENUM('Cachorro', 'Gato', 'Outro') NOT NULL,
  `raca` VARCHAR(100) NOT NULL,
  `cor` VARCHAR(60) NOT NULL,
  `porte` ENUM('Pequeno', 'Médio', 'Grande') NOT NULL,
  `foto` VARCHAR(255) NOT NULL,
  `descricao` TEXT NOT NULL,
  CONSTRAINT `fk_animais_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `publicacoes` (
  `id_publicacao` INT AUTO_INCREMENT PRIMARY KEY,
  `id_animal` INT NOT NULL,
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
  `id_usuario` INT NOT NULL,
  `id_publicacao` INT NOT NULL,
  `texto` TEXT NOT NULL,
  `data_comentario` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_comentarios_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`)
    ON DELETE CASCADE,
  CONSTRAINT `fk_comentarios_publicacao`
    FOREIGN KEY (`id_publicacao`) REFERENCES `publicacoes` (`id_publicacao`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `curtidas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `id_usuario` INT NOT NULL,
  `id_publicacao` INT NOT NULL,
  `data_curtida` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_curtida_usuario_pub` (`id_usuario`, `id_publicacao`),
  CONSTRAINT `fk_curtidas_usuario`
    FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`)
    ON DELETE CASCADE,
  CONSTRAINT `fk_curtidas_publicacao`
    FOREIGN KEY (`id_publicacao`) REFERENCES `publicacoes` (`id_publicacao`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
