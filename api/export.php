<?php
/**
 * API Endpoint: Exporta espaços em CSV
 */

require_once __DIR__ . '/../config/app.php';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="espacos-culturais-' . date('Y-m-d') . '.csv"');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');

require_once __DIR__ . '/../config/database.php';

try {
    $db = Database::getInstance()->getConnection();
    
    // Parâmetros
    $busca = $_GET['busca'] ?? null;
    $municipio = $_GET['municipio'] ?? null;
    $area = $_GET['area'] ?? null;
    $dataCriacao = $_GET['data_criacao'] ?? null;
    
    // Query base
    $sql = "SELECT 
                e.id,
                e.external_id,
                e.nome,
                e.descricao,
                e.endereco,
                e.municipio,
                e.cep,
                e.telefone,
                e.email,
                e.site,
                e.acessibilidade,
                GROUP_CONCAT(DISTINCT a.nome SEPARATOR ', ') as areas,
                p.nome as parent_nome
            FROM espacos e
            LEFT JOIN espacos_areas ea ON e.id = ea.espaco_id
            LEFT JOIN areas_atuacao a ON ea.area_id = a.id
            LEFT JOIN espacos p ON e.parent_external_id = p.external_id";
    
    $where = [];
    $params = [];
    
    // Filtro obrigatório: nome não vazio
    $where[] = "TRIM(e.nome) != ''";
    
    // Filtro de busca
    if ($busca) {
        // Se for numérico, busca por ID ou nome
        if (is_numeric($busca)) {
            $where[] = "(e.external_id = :busca_id OR e.nome LIKE :busca_nome)";
            $params['busca_id'] = (int)$busca;
            $params['busca_nome'] = "%$busca%";
        } else {
            // Se for texto, busca apenas no nome
            $where[] = "e.nome LIKE :busca_nome";
            $params['busca_nome'] = "%$busca%";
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
    
    $sql .= " GROUP BY e.id ORDER BY e.nome ASC";
    
    $stmt = $db->prepare($sql);
    
    foreach ($params as $key => $value) {
        $stmt->bindValue(":$key", $value);
    }
    
    $stmt->execute();
    $espacos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Cabeçalho do CSV
    $headers = ['ID Mapas', 'Nome', 'Descrição', 'Endereço', 'Cidade', 'CEP', 'Telefone', 'Email', 'Site', 'Acessibilidade', 'Áreas de Atuação', 'Espaço Pai'];
    
    // Escrever cabeçalho
    echo "\xEF\xBB\xBF"; // BOM para UTF-8
    echo implode(',', $headers) . "\n";
    
    // Escrever dados
    foreach ($espacos as $space) {
        $row = [
            $space['external_id'] ?? $space['id'],
            '"' . addslashes($space['nome'] ?? '') . '"',
            '"' . addslashes($space['descricao'] ?? '') . '"',
            '"' . addslashes($space['endereco'] ?? '') . '"',
            '"' . addslashes($space['municipio'] ?? '') . '"',
            $space['cep'] ?? '',
            $space['telefone'] ?? '',
            $space['email'] ?? '',
            '"' . addslashes($space['site'] ?? '') . '"',
            ($space['acessibilidade'] == 1) ? 'Sim' : 'Não',
            '"' . addslashes($space['areas'] ?? '') . '"',
            '"' . addslashes($space['parent_nome'] ?? '') . '"'
        ];
        echo implode(',', $row) . "\n";
    }
    
    exit;
    
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
