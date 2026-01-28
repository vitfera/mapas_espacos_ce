<?php
/**
 * Serviço de Sincronização com a API
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/redis.php';
require_once __DIR__ . '/MapaCulturalAPI.php';

class SyncService {
    private $db;
    private $cache;
    private $api;
    private $syncLogId;
    private $logFile;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        $this->cache = RedisCache::getInstance();
        $this->api = new MapaCulturalAPI();
        $this->logFile = __DIR__ . '/../logs/sync.log';
        
        // Criar diretório se não existir
        $logDir = dirname($this->logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
    }
    
    /**
     * Escreve mensagem no arquivo de log
     */
    private function log($message) {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] $message\n";
        file_put_contents($this->logFile, $logMessage, FILE_APPEND);
        error_log($logMessage);
    }
    
    /**
     * Sincroniza espaços da API para o banco
     */
    public function syncSpaces() {
        // Inicia log de sincronização
        $this->log('========================================');
        $this->log('INÍCIO DA SINCRONIZAÇÃO');
        $this->log('========================================');
        
        $this->syncLogId = $this->createSyncLog();
        
        try {
            $this->updateSyncLog('em_progresso');
            $this->log('Status atualizado para: em_progresso');
            
            $stats = [
                'total' => 0,
                'novos' => 0,
                'atualizados' => 0,
                'erros' => 0
            ];
            
            // Busca todos os espaços da API
            $this->log('Iniciando busca de espaços da API...');
            $spaces = $this->api->getAllSpaces(function($page, $pageCount, $total) {
                $this->log("Página $page: $pageCount espaços | Total: $total");
            });
            
            $stats['total'] = count($spaces);
            $this->log("Total de espaços encontrados: {$stats['total']}");
            
            // Processa cada espaço
            foreach ($spaces as $space) {
                try {
                    $resultado = $this->processSpace($space);
                    
                    if ($resultado === 'novo') {
                        $stats['novos']++;
                    } elseif ($resultado === 'atualizado') {
                        $stats['atualizados']++;
                    }
                    
                } catch (Exception $e) {
                    $stats['erros']++;
                    $this->log("ERRO ao processar espaço ID {$space['id']}: " . $e->getMessage());
                    error_log("Erro ao processar espaço ID {$space['id']}: " . $e->getMessage());
                }
            }
            
            // Log de resumó
            $this->log("====== RESUMO DA SINCRONIZAÇÃO ======");
            $this->log("Total de espaços: {$stats['total']}");
            $this->log("Novos: {$stats['novos']}");
            $this->log("Atualizados: {$stats['atualizados']}");
            $this->log("Erros: {$stats['erros']}");
            
            // Finaliza log
            $this->finalizeSyncLog('concluido', $stats);
            $this->log('Sincronização concluída com sucesso!');
            $this->log('========================================');
            
            // Limpa cache
            $this->invalidateCache();
            
            return $stats;
            
        } catch (Exception $e) {
            $this->log('ERRO NA SINCRONIZAÇÃO: ' . $e->getMessage());
            $this->finalizeSyncLog('erro', null, $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Processa um espaço individual
     */
    private function processSpace($apiSpace) {
        $externalId = $apiSpace['id'];
        $data = $this->extractSpaceData($apiSpace);

        // Ignora espaços sem nome válido
        if (empty($data['nome']) || trim($data['nome']) === '' || $data['nome'] === 'Sem nome') {
            return 'ignorado';
        }

        // Verifica se já existe
        $stmt = $this->db->prepare("SELECT id FROM espacos WHERE external_id = ?");
        $stmt->execute([$externalId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            // Atualiza
            $this->updateSpace($existing['id'], $data);
            $espacoId = $existing['id'];
            $resultado = 'atualizado';
        } else {
            // Insere novo
            $espacoId = $this->insertSpace($data);
            $resultado = 'novo';
        }

        // Processa áreas de atuação
        if (!empty($apiSpace['terms']['area'])) {
            $this->syncSpaceAreas($espacoId, $apiSpace['terms']['area']);
        }

        return $resultado;
    }
    
    /**
     * Limpa string removendo caracteres problemáticos e código malicioso
     */
    private function sanitizeString($str) {
        if ($str === null || $str === '') return null;
        
        // Remove tags HTML/XML completamente
        $str = strip_tags($str);
        
        // Remove aspas duplas extras no início e fim
        $str = preg_replace('/^"+|"+$/', '', $str);
        
        // Normaliza espaços em branco
        $str = preg_replace('/\s+/', ' ', $str);
        
        // Remove caracteres de controle exceto quebras de linha e tabs
        $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str);
        
        // Trim final
        $str = trim($str);
        
        return $str === '' ? null : $str;
    }
    
    /**
     * Extrai dados do espaço da API para formato do banco
     */
    private function extractSpaceData($apiSpace) {
        // Helper para truncar strings
        $truncate = function($str, $length) {
            if ($str === null) return null;
            return mb_substr($str, 0, $length);
        };
        
        // Helper para sanitizar e truncar
        $sanitizeAndTruncate = function($str, $length) use ($truncate) {
            return $truncate($this->sanitizeString($str), $length);
        };
        
        $nome = isset($apiSpace['name']) ? $this->sanitizeString($apiSpace['name']) : '';
        if ($nome === '' || $nome === null) {
            $nome = 'Sem nome';
        }
        
        $municipio = isset($apiSpace['En_Municipio']) ? $this->sanitizeString($apiSpace['En_Municipio']) : '';
        if ($municipio === '' || $municipio === null) {
            $municipio = 'Não informado';
        }
        
        // Monta endereço completo a partir dos campos separados
        $enderecoPartes = [];
        if (!empty($apiSpace['En_Endereco'])) {
            $enderecoPartes[] = $this->sanitizeString($apiSpace['En_Endereco']);
        }
        if (!empty($apiSpace['En_Num'])) {
            $enderecoPartes[] = $this->sanitizeString($apiSpace['En_Num']);
        }
        if (!empty($apiSpace['En_Bairro'])) {
            $enderecoPartes[] = $this->sanitizeString($apiSpace['En_Bairro']);
        }
        if (!empty($apiSpace['En_Complemento'])) {
            $enderecoPartes[] = $this->sanitizeString($apiSpace['En_Complemento']);
        }
        $endereco = !empty($enderecoPartes) ? implode(', ', $enderecoPartes) : null;
        
        // Pega primeiro telefone disponível
        $telefone = null;
        if (!empty($apiSpace['telefonePublico'])) {
            $telefone = $this->sanitizeString($apiSpace['telefonePublico']);
        } elseif (!empty($apiSpace['telefone1'])) {
            $telefone = $this->sanitizeString($apiSpace['telefone1']);
        } elseif (!empty($apiSpace['telefone2'])) {
            $telefone = $this->sanitizeString($apiSpace['telefone2']);
        }
        
        return [
            'external_id' => $apiSpace['id'],
            'parent_external_id' => !empty($apiSpace['parent']['id']) ? (int)$apiSpace['parent']['id'] : null,
            'nome' => $truncate($nome, 255),
            'descricao' => $sanitizeAndTruncate($apiSpace['shortDescription'] ?? $apiSpace['longDescription'] ?? null, 65535),
            'endereco' => $truncate($endereco, 255),
            'municipio' => $truncate($municipio, 100),
            'cep' => $sanitizeAndTruncate($apiSpace['En_CEP'] ?? null, 20),
            'latitude' => !empty($apiSpace['location']['latitude']) ? (float)$apiSpace['location']['latitude'] : null,
            'longitude' => !empty($apiSpace['location']['longitude']) ? (float)$apiSpace['location']['longitude'] : null,
            'telefone' => $truncate($telefone, 50),
            'email' => $sanitizeAndTruncate($apiSpace['emailPublico'] ?? null, 255),
            'site' => $sanitizeAndTruncate($apiSpace['site'] ?? null, 255),
            'acessibilidade' => !empty($apiSpace['acessibilidade']) ? 1 : 0
        ];
    }
    
    /**
     * Insere novo espaço
     */
    private function insertSpace($data) {
        // Remove chaves que não devem estar no INSERT
        unset($data['id']);
        
        $sql = "INSERT INTO espacos (external_id, parent_external_id, nome, descricao, endereco, municipio, cep, 
                latitude, longitude, telefone, email, site, acessibilidade, created_at, updated_at)
                VALUES (:external_id, :parent_external_id, :nome, :descricao, :endereco, :municipio, :cep,
                :latitude, :longitude, :telefone, :email, :site, :acessibilidade, NOW(), NOW())";
        
        $stmt = $this->db->prepare($sql);
        
        // Bind dos parâmetros explicitamente
        $stmt->bindValue(':external_id', $data['external_id'], PDO::PARAM_INT);
        $stmt->bindValue(':parent_external_id', $data['parent_external_id'], $data['parent_external_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':nome', $data['nome'], PDO::PARAM_STR);
        $stmt->bindValue(':descricao', $data['descricao'], $data['descricao'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':endereco', $data['endereco'], $data['endereco'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':municipio', $data['municipio'], $data['municipio'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':cep', $data['cep'], $data['cep'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':latitude', $data['latitude'], $data['latitude'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':longitude', $data['longitude'], $data['longitude'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':telefone', $data['telefone'], $data['telefone'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':email', $data['email'], $data['email'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':site', $data['site'], $data['site'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':acessibilidade', $data['acessibilidade'], PDO::PARAM_INT);
        
        $stmt->execute();
        
        return $this->db->lastInsertId();
    }
    
    /**
     * Atualiza espaço existente
     */
    private function updateSpace($id, $data) {
        $sql = "UPDATE espacos SET 
                parent_external_id = :parent_external_id,
                nome = :nome,
                descricao = :descricao,
                endereco = :endereco,
                municipio = :municipio,
                cep = :cep,
                latitude = :latitude,
                longitude = :longitude,
                telefone = :telefone,
                email = :email,
                site = :site,
                acessibilidade = :acessibilidade,
                updated_at = NOW()
                WHERE id = :id";
        
        $stmt = $this->db->prepare($sql);
        
        // Bind dos parâmetros explicitamente
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':parent_external_id', $data['parent_external_id'], $data['parent_external_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':nome', $data['nome'], PDO::PARAM_STR);
        $stmt->bindValue(':descricao', $data['descricao'], $data['descricao'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':endereco', $data['endereco'], $data['endereco'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':municipio', $data['municipio'], $data['municipio'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':cep', $data['cep'], $data['cep'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':latitude', $data['latitude'], $data['latitude'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':longitude', $data['longitude'], $data['longitude'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':telefone', $data['telefone'], $data['telefone'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':email', $data['email'], $data['email'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':site', $data['site'], $data['site'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':acessibilidade', $data['acessibilidade'], PDO::PARAM_INT);
        
        $stmt->execute();
    }
    
    /**
     * Sincroniza áreas de atuação de um espaço
     */
    private function syncSpaceAreas($espacoId, $areas) {
        // Remove áreas antigas
        $stmt = $this->db->prepare("DELETE FROM espacos_areas WHERE espaco_id = ?");
        $stmt->execute([$espacoId]);
        
        // Insere novas áreas
        foreach ($areas as $areaName) {
            // Busca ou cria área
            $areaId = $this->getOrCreateArea($areaName);
            
            if ($areaId) {
                $stmt = $this->db->prepare("INSERT IGNORE INTO espacos_areas (espaco_id, area_id) VALUES (?, ?)");
                $stmt->execute([$espacoId, $areaId]);
            }
        }
    }
    
    /**
     * Busca ou cria área de atuação
     */
    private function getOrCreateArea($nome) {
        $stmt = $this->db->prepare("SELECT id FROM areas_atuacao WHERE nome = ?");
        $stmt->execute([$nome]);
        $area = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($area) {
            return $area['id'];
        }
        
        // Cria nova área
        $stmt = $this->db->prepare("INSERT INTO areas_atuacao (nome) VALUES (?)");
        $stmt->execute([$nome]);
        
        return $this->db->lastInsertId();
    }
    
    /**
     * Cria registro de log de sincronização
     */
    private function createSyncLog() {
        $stmt = $this->db->prepare("INSERT INTO sync_logs (status, started_at) VALUES ('iniciado', NOW())");
        $stmt->execute();
        return $this->db->lastInsertId();
    }
    
    /**
     * Atualiza status do log
     */
    private function updateSyncLog($status) {
        $stmt = $this->db->prepare("UPDATE sync_logs SET status = ? WHERE id = ?");
        $stmt->execute([$status, $this->syncLogId]);
    }
    
    /**
     * Finaliza log de sincronização
     */
    private function finalizeSyncLog($status, $stats = null, $mensagem = null) {
        $sql = "UPDATE sync_logs SET 
                status = :status,
                total_espacos = :total,
                espacos_novos = :novos,
                espacos_atualizados = :atualizados,
                espacos_erro = :erros,
                mensagem = :mensagem,
                finished_at = NOW()
                WHERE id = :id";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'status' => $status,
            'total' => $stats['total'] ?? 0,
            'novos' => $stats['novos'] ?? 0,
            'atualizados' => $stats['atualizados'] ?? 0,
            'erros' => $stats['erros'] ?? 0,
            'mensagem' => $mensagem,
            'id' => $this->syncLogId
        ]);
    }
    
    /**
     * Invalida cache após sincronização
     */
    private function invalidateCache() {
        if ($this->cache->isConnected()) {
            $this->cache->deletePattern('espacos:*');
            $this->cache->deletePattern('stats:*');
            $this->cache->deletePattern('areas:*');
        }
    }
    
    /**
     * Obtém último log de sincronização
     */
    public function getLastSyncLog() {
        $stmt = $this->db->query("SELECT * FROM sync_logs ORDER BY started_at DESC LIMIT 1");
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
