-- Criação das tabelas do Mapa Cultural do Ceará

-- Tabela de espaços culturais
CREATE TABLE IF NOT EXISTS espacos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    external_id INT UNIQUE COMMENT 'ID do espaço na API do Mapa Cultural',
    nome VARCHAR(255) NOT NULL,
    descricao TEXT,
    endereco VARCHAR(255),
    municipio VARCHAR(100),
    cep VARCHAR(10),
    latitude DECIMAL(10, 8),
    longitude DECIMAL(11, 8),
    telefone VARCHAR(50),
    email VARCHAR(100),
    site VARCHAR(255),
    acessibilidade BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_municipio (municipio),
    INDEX idx_external_id (external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de áreas de atuação
CREATE TABLE IF NOT EXISTS areas_atuacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE,
    descricao TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inserir áreas de atuação padrão
INSERT INTO areas_atuacao (nome, descricao) VALUES
('Artes Visuais', 'Pintura, escultura, fotografia, design'),
('Teatro', 'Teatro, performance, dramaturgia'),
('Música', 'Música erudita, popular, jazz'),
('Dança', 'Balé, dança contemporânea, danças populares'),
('Literatura', 'Poesia, prosa, literatura'),
('Cinema', 'Cinema, audiovisual, vídeo'),
('Fotografia', 'Fotografia artística e documental'),
('Artesanato', 'Artesanato tradicional e contemporâneo'),
('Cultura Popular', 'Folclore, tradições, manifestações populares'),
('Patrimônio Cultural', 'Preservação e valorização do patrimônio')
ON DUPLICATE KEY UPDATE nome=nome;

-- Tabela de relacionamento entre espaços e áreas
CREATE TABLE IF NOT EXISTS espacos_areas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    espaco_id INT NOT NULL,
    area_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (espaco_id) REFERENCES espacos(id) ON DELETE CASCADE,
    FOREIGN KEY (area_id) REFERENCES areas_atuacao(id) ON DELETE CASCADE,
    UNIQUE KEY unique_espaco_area (espaco_id, area_id),
    INDEX idx_espaco (espaco_id),
    INDEX idx_area (area_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de sincronização (log da API)
CREATE TABLE IF NOT EXISTS sync_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    total_espacos INT DEFAULT 0,
    espacos_novos INT DEFAULT 0,
    espacos_atualizados INT DEFAULT 0,
    espacos_erro INT DEFAULT 0,
    status ENUM('iniciado', 'em_progresso', 'concluido', 'erro') DEFAULT 'iniciado',
    mensagem TEXT,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    finished_at TIMESTAMP NULL,
    INDEX idx_status (status),
    INDEX idx_started_at (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de municípios do Ceará
CREATE TABLE IF NOT EXISTS municipios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE,
    codigo_ibge VARCHAR(7),
    populacao INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inserir principais municípios
INSERT INTO municipios (nome, codigo_ibge) VALUES
('Fortaleza', '2304400'),
('Juazeiro do Norte', '2307304'),
('Sobral', '2313500'),
('Crato', '2304103')
ON DUPLICATE KEY UPDATE nome=nome;

-- View para estatísticas rápidas
CREATE OR REPLACE VIEW vw_estatisticas AS
SELECT 
    COUNT(DISTINCT e.id) as total_espacos,
    COUNT(DISTINCT e.municipio) as total_municipios,
    COUNT(DISTINCT ea.area_id) as total_areas,
    SUM(CASE WHEN e.acessibilidade = TRUE THEN 1 ELSE 0 END) as total_acessibilidade
FROM espacos e
LEFT JOIN espacos_areas ea ON e.id = ea.espaco_id;

-- View para distribuição por área
CREATE OR REPLACE VIEW vw_distribuicao_areas AS
SELECT 
    a.nome as area,
    COUNT(ea.espaco_id) as total
FROM areas_atuacao a
LEFT JOIN espacos_areas ea ON a.id = ea.area_id
GROUP BY a.id, a.nome
ORDER BY total DESC;

-- View para distribuição por município
CREATE OR REPLACE VIEW vw_distribuicao_municipios AS
SELECT 
    COALESCE(e.municipio, 'Não informado') as municipio,
    COUNT(*) as total
FROM espacos e
GROUP BY e.municipio
ORDER BY total DESC;
