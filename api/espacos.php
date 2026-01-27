<?php
/**
 * API Endpoint: Lista espaços do banco de dados
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/redis.php';

try {
    $db = Database::getInstance()->getConnection();
    $cache = RedisCache::getInstance();
    
    // Parâmetros
    $busca = $_GET['busca'] ?? null;
    $municipio = $_GET['municipio'] ?? null;
    $area = $_GET['area'] ?? null;
    $dataCriacao = $_GET['data_criacao'] ?? null;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(100, max(10, (int)($_GET['limit'] ?? 50)));
    $offset = ($page - 1) * $limit;
    
    // Chave de cache
    $cacheKey = "espacos:" . md5(json_encode(['busca' => $busca, 'municipio' => $municipio, 'area' => $area, 'data_criacao' => $dataCriacao, 'page' => $page, 'limit' => $limit]));
    
    // Tenta buscar do cache
    if ($cache->isConnected()) {
        $cached = $cache->get($cacheKey);
        if ($cached) {
            echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            exit;
        }
    }
    
    // Query base
    $sql = "SELECT 
                e.*,
                GROUP_CONCAT(DISTINCT a.nome SEPARATOR ', ') as areas,
                p.nome as parent_nome,
                p.external_id as parent_external_id
            FROM espacos e
            LEFT JOIN espacos_areas ea ON e.id = ea.espaco_id
            LEFT JOIN areas_atuacao a ON ea.area_id = a.id
            LEFT JOIN espacos p ON e.parent_external_id = p.external_id";
    
    $where = [];
    $params = [];
    
    // Filtro obrigatório: nome não vazio e não só espaços
    $where[] = "TRIM(e.nome) != ''";
    
    // Filtro de busca por nome ou ID
    if ($busca) {
        $buscaTrim = trim($busca);
        // Se for numérico, busca por ID, senão busca por nome
        if (is_numeric($buscaTrim)) {
            $where[] = "(e.external_id = :busca_id OR e.nome LIKE :busca_nome)";
            $params['busca_id'] = (int)$buscaTrim;
            $params['busca_nome'] = "%{$buscaTrim}%";
        } else {
            $where[] = "e.nome LIKE :busca_nome";
            $params['busca_nome'] = "%{$buscaTrim}%";
        }
    }
    
    // Filtros
    if ($municipio) {
        $where[] = "e.municipio = :municipio";
        $params['municipio'] = $municipio;
    }
    
    if ($area) {
        $where[] = "a.nome = :area";
        $params['area'] = $area;
    }
    
    if ($dataCriacao) {
        $where[] = "DATE(e.created_at) >= :data_criacao";
        $params['data_criacao'] = $dataCriacao;
    }
    
    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    
    $sql .= " GROUP BY e.id ORDER BY e.nome ASC LIMIT :limit OFFSET :offset";
    
    $stmt = $db->prepare($sql);
    
    foreach ($params as $key => $value) {
        $stmt->bindValue(":$key", $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    
    $stmt->execute();
    $espacos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Total de registros
    $countSql = "SELECT COUNT(DISTINCT e.id) as total FROM espacos e";
    if ($area) {
        $countSql .= " LEFT JOIN espacos_areas ea ON e.id = ea.espaco_id
                       LEFT JOIN areas_atuacao a ON ea.area_id = a.id";
    }
    if (!empty($where)) {
        $countSql .= " WHERE " . implode(" AND ", $where);
    }
    
    $countStmt = $db->prepare($countSql);
    foreach ($params as $key => $value) {
        $countStmt->bindValue(":$key", $value);
    }
    $countStmt->execute();
    $total = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Formata resposta
    $response = [
        'success' => true,
        'data' => $espacos,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => (int)$total,
            'pages' => ceil($total / $limit)
        ]
    ];
    
    // Salva no cache (1 hora)
    if ($cache->isConnected()) {
        $cache->set($cacheKey, $response, 3600);
    }
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
