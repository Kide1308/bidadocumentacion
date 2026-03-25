<?php
// config/skydropx_config.php
// Las credenciales se configuran en: backend/config/app.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/app.php';

define('SKYDROPX_MODE', 'production');

// Las siguientes constantes vienen de app.php:
// SKYDROPX_CLIENT_ID, SKYDROPX_CLIENT_SECRET

// Dirección de origen (configurada en app.php como array SKYDROPX_ORIGEN)
define('SKYDROPX_ORIGIN_ADDRESS', SKYDROPX_ORIGEN);

// URLs de la API (no cambiar)
define('SKYDROPX_API_URL',      'https://pro.skydropx.com/api/v1');
define('SKYDROPX_OAUTH_URL',    'https://pro.skydropx.com/api/v1/oauth/token');
define('SKYDROPX_REDIRECT_URI', 'urn:ietf:wg:oauth:2.0:oob');
define('SKYDROPX_SCOPE',        'default orders.create');

// Parámetros de paquetes por defecto
define('SKYDROPX_QUOTATION_EXPIRY',         24);
define('SKYDROPX_PREFERRED_CARRIERS',       []);
define('SKYDROPX_DEFAULT_WEIGHT_KG',        0.5);
define('SKYDROPX_DEFAULT_LENGTH_CM',        20);
define('SKYDROPX_DEFAULT_WIDTH_CM',         15);
define('SKYDROPX_DEFAULT_HEIGHT_CM',        10);
define('SKYDROPX_DEFAULT_PACKAGE_TYPE',     '4G');
define('SKYDROPX_DEFAULT_CONSIGNMENT_NOTE', '53102400');

/**
 * ✅ FUNCIÓN CON TODOS LOS PARÁMETROS Y URL CORRECTA
 */
function getSkydropxBearerToken() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Cache del token
    if (isset($_SESSION['skydropx_bearer_token']) && 
        isset($_SESSION['skydropx_token_expires']) && 
        time() < $_SESSION['skydropx_token_expires']) {
        error_log("✅ Usando token OAuth en cache");
        return $_SESSION['skydropx_bearer_token'];
    }
    
    error_log("🔑 Solicitando nuevo token OAuth...");
    error_log("🔑 URL: " . SKYDROPX_OAUTH_URL);
    
    // Parámetros completos según documentación
    $params = [
        'grant_type' => 'client_credentials',
        'client_id' => SKYDROPX_CLIENT_ID,
        'client_secret' => SKYDROPX_CLIENT_SECRET,
        'redirect_uri' => SKYDROPX_REDIRECT_URI,
        'scope' => SKYDROPX_SCOPE
    ];
    
    // Probar ambos métodos de envío
    $methods = [
        'json' => [
            'data' => json_encode($params),
            'header' => 'Content-Type: application/json'
        ],
        'form' => [
            'data' => http_build_query($params),
            'header' => 'Content-Type: application/x-www-form-urlencoded'
        ]
    ];
    
    foreach ($methods as $method => $config) {
        error_log("🔑 Probando método: $method");
        
        $ch = curl_init(SKYDROPX_OAUTH_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $config['data'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [$config['header']],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => true
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        error_log("📥 HTTP Code: $httpCode (método: $method)");
        
        if ($curlError) {
            error_log("❌ Error CURL ($method): $curlError");
            continue;
        }
        
        if ($httpCode === 200) {
            $data = json_decode($response, true);
            
            if (isset($data['access_token'])) {
                $expiresIn = $data['expires_in'] ?? 7200;
                $_SESSION['skydropx_bearer_token'] = $data['access_token'];
                $_SESSION['skydropx_token_expires'] = time() + $expiresIn - 300;
                
                error_log("✅ Token OAuth obtenido exitosamente con método: $method");
                error_log("✅ Expira en: {$expiresIn} segundos");
                
                return $data['access_token'];
            }
        } else {
            error_log("❌ Falló método $method - HTTP $httpCode");
            error_log("Response: " . substr($response, 0, 200));
        }
    }
    
    throw new Exception(
        "No se pudo obtener token de Skydropx.\n" .
        "Verifica tus credenciales en: https://app.skydropx.com/conexiones/api"
    );
}

/**
 * Obtener headers con Bearer Token
 */
function getSkydropxHeaders() {
    $bearerToken = getSkydropxBearerToken();
    
    return [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $bearerToken
    ];
}

/**
 * Validar configuración
 */
function validateSkydropxConfig() {
    if (empty(SKYDROPX_CLIENT_ID) || SKYDROPX_CLIENT_ID === 'TU_CLIENT_ID_AQUI') {
        throw new Exception('Skydropx Client ID no configurado');
    }
    
    if (empty(SKYDROPX_CLIENT_SECRET) || SKYDROPX_CLIENT_SECRET === 'TU_CLIENT_SECRET_AQUI') {
        throw new Exception('Skydropx Client Secret no configurado');
    }
    
    if (empty(SKYDROPX_ORIGIN_ADDRESS['postal_code'])) {
        throw new Exception('Dirección de origen no configurada');
    }
    
    return true;
}

/**
 * Logging de actividad
 */
function logSkydropxActivity($level, $message, $data = []) {
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'level' => $level,
        'message' => $message,
        'mode' => SKYDROPX_MODE,
        'data' => $data
    ];
    
    $log_file = __DIR__ . '/../logs/skydropx_' . date('Y-m-d') . '.log';
    $log_dir = dirname($log_file);
    
    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0755, true);
    }
    
    @file_put_contents(
        $log_file,
        json_encode($log_entry, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n",
        FILE_APPEND
    );
}

/**
 * Nombres de paqueterías
 */
function getCarrierDisplayName($carrier_code) {
    $carriers = [
        'FEDEX' => 'FedEx',
        'DHL' => 'DHL Express',
        'ESTAFETA' => 'Estafeta',
        'REDPACK' => 'Redpack',
        'PAQUETEXPRESS' => 'Paquetexpress',
        'SENDEX' => 'Sendex',
        'TRESGUERRAS' => '99 Minutos',
        'CARSSA' => 'Carssa',
        'IVOY' => 'iVoy',
        'JET_VAN' => 'JetVan'
    ];
    
    return $carriers[strtoupper($carrier_code)] ?? ucfirst(strtolower($carrier_code));
}

// Validar configuración al cargar
if (php_sapi_name() !== 'cli') {
    try {
        validateSkydropxConfig();
        error_log("✅ Configuración Skydropx válida - Modo: " . SKYDROPX_MODE);
    } catch (Exception $e) {
        error_log("❌ Skydropx Config Error: " . $e->getMessage());
    }
}
?>