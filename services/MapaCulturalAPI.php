<?php
/**
 * Cliente para API do Mapa Cultural do Ceará
 */

class MapaCulturalAPI {
    private $baseUrl;
    private $timeout;
    private $cache;
    
    public function __construct() {
        $this->baseUrl = getenv('API_URL') ?: 'https://mapacultural.secult.ce.gov.br/api';
        $this->timeout = getenv('API_TIMEOUT') ?: 30;
        
        // Tenta usar cache Redis se disponível
        if (class_exists('RedisCache')) {
            $this->cache = RedisCache::getInstance();
        }
    }
    
    /**
     * Busca espaços da API
     */
    public function getSpaces($params = []) {
        $defaultParams = [
            '@select' => 'id,name,shortDescription,longDescription,location,En_Endereco,En_Num,En_Bairro,En_Complemento,En_Municipio,En_Estado,En_CEP,acessibilidade,site,emailPublico,telefonePublico,telefone1,telefone2,terms,parent',
            '@files' => '(avatar.avatarMedium,avatar.avatarBig):url',
            '@order' => 'name ASC'
        ];
        
        $params = array_merge($defaultParams, $params);
        
        return $this->makeRequest('/space/find', $params);
    }
    
    /**
     * Busca um espaço específico por ID
     */
    public function getSpace($id) {
        return $this->makeRequest("/space/findOne", ['@select' => 'id,name,shortDescription,longDescription,location,acessibilidade,terms']);
    }
    
    /**
     * Busca termos/taxonomias
     */
    public function getTerms($taxonomy = 'area') {
        $cacheKey = "api:terms:$taxonomy";
        
        if ($this->cache && $this->cache->isConnected()) {
            $cached = $this->cache->get($cacheKey);
            if ($cached) return $cached;
        }
        
        $result = $this->makeRequest('/term/list', ['taxonomy' => $taxonomy]);
        
        if ($this->cache && $this->cache->isConnected()) {
            $this->cache->set($cacheKey, $result, 86400); // 24h
        }
        
        return $result;
    }
    
    /**
     * Faz requisição à API
     */
    private function makeRequest($endpoint, $params = []) {
        $url = $this->baseUrl . $endpoint;
        
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'User-Agent: MapaEspacosCE/1.0'
            ],
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception("Erro cURL: $error");
        }
        
        if ($httpCode !== 200) {
            throw new Exception("API retornou código HTTP $httpCode");
        }
        
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Erro ao decodificar JSON: " . json_last_error_msg());
        }
        
        return $data;
    }
    
    /**
     * Busca com paginação
     */
    public function getSpacesPaginated($page = 1, $limit = 100, $filters = []) {
        $params = array_merge($filters, [
            '@page' => $page,
            '@limit' => $limit
        ]);
        
        return $this->getSpaces($params);
    }
    
    /**
     * Busca todos os espaços (com paginação automática)
     */
    public function getAllSpaces($onProgress = null) {
        $allSpaces = [];
        $page = 1;
        $limit = 100;
        
        do {
            try {
                $spaces = $this->getSpacesPaginated($page, $limit);
                
                if (empty($spaces)) {
                    break;
                }
                
                $allSpaces = array_merge($allSpaces, $spaces);
                
                if (is_callable($onProgress)) {
                    $onProgress($page, count($spaces), count($allSpaces));
                }
                
                $page++;
                
                // Pequeno delay para não sobrecarregar a API
                usleep(500000); // 0.5 segundos
                
            } catch (Exception $e) {
                error_log("Erro ao buscar página $page: " . $e->getMessage());
                break;
            }
            
        } while (count($spaces) === $limit);
        
        return $allSpaces;
    }
}
