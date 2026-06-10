<?php
/**
 * API Endpoint: Retorna logs de sincronização
 */

require_once __DIR__ . '/../config/app.php';

header('Content-Type: text/plain; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Cache-Control: no-cache, no-store, must-revalidate');

try {
    $logDir = __DIR__ . '/../logs';
    
    // Criar diretório de logs se não existir
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $logFile = $logDir . '/sync.log';
    
    // Se não existe, criar arquivo vazio
    if (!file_exists($logFile)) {
        file_put_contents($logFile, "=== Log de Sincronização ===\n" . date('Y-m-d H:i:s') . " - Sistema iniciado\n");
    }
    
    // Retornar últimas linhas do arquivo
    $lines = isset($_GET['lines']) ? max(1, min(1000, (int)$_GET['lines'])) : 50;
    
    $content = file_get_contents($logFile);
    $allLines = explode("\n", $content);
    $lastLines = array_slice($allLines, -$lines);
    
    echo implode("\n", $lastLines);
    
} catch (Exception $e) {
    http_response_code(500);
    echo "Erro ao ler logs: " . $e->getMessage();
}
