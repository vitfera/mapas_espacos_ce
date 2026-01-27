-- Adiciona campo parent_id para suporte a subespaços
-- Migração criada em: 2026-01-26

-- Adiciona colunas parent_id e parent_external_id na tabela espacos
ALTER TABLE espacos 
ADD COLUMN parent_id INT NULL AFTER external_id,
ADD COLUMN parent_external_id INT NULL AFTER parent_id,
ADD INDEX idx_parent_id (parent_id),
ADD INDEX idx_parent_external_id (parent_external_id),
ADD FOREIGN KEY (parent_id) REFERENCES espacos(id) ON DELETE SET NULL;

-- Adiciona comentários nas colunas
ALTER TABLE espacos 
MODIFY COLUMN parent_id INT NULL COMMENT 'ID do espaço pai (se for subespaço)',
MODIFY COLUMN parent_external_id INT NULL COMMENT 'ID externo do espaço pai na API do Mapa Cultural';
