<?php
// backend/api/skydropx_checkout_quote.php
// Endpoint dedicado para cotizar envíos en tiempo real durante el Checkout sin guardar en DB.

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

if (ob_get_level()) ob_end_clean();
ob_start();
// Solo iniciamos sesión para leer el usuario, luego la cerramos para no bloquear
if (session_status() === PHP_SESSION_NONE) session_start();
$cliente_id_session = $_SESSION['usuario_id'] ?? null;
session_write_close(); // ← Liberar el bloqueo de sesión inmediatamente

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/skydropx_functions.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $cp      = trim($_POST['cp'] ?? '');
    $estado  = trim($_POST['estado'] ?? 'Ciudad de México');
    $ciudad  = trim($_POST['ciudad'] ?? '');
    $colonia = trim($_POST['colonia'] ?? '');
    
    // Normalizar para Skydropx (Title Case)
    $ciudad  = ucwords(strtolower($ciudad));
    $colonia = ucwords(strtolower($colonia));
    $estado  = ucwords(strtolower($estado));

    // Mapa de corrección de acentos comunes para México
    $accentMap = [
        'Chimalhuacan' => 'Chimalhuacán',
        'Leon'         => 'León',
        'Queretaro'    => 'Querétaro',
        'Mexico'       => 'México',
        'Estado De Mexico' => 'Estado de México',
        'Ciudad De Mexico' => 'Ciudad de México',
        'Naucalpan De Juarez' => 'Naucalpan de Juárez',
        'Ecatepec De Morelos' => 'Ecatepec de Morelos',
        'Alvaro Obregon' => 'Álvaro Obregón',
        'Coyoacan' => 'Coyoacán',
        'Cuauhtemoc' => 'Cuauhtémoc',
        'Iztapalapa' => 'Iztapalapa', // No lleva pero por si acaso
        'Merida' => 'Mérida',
        'Monterrey' => 'Monterrey',
        'Guadalajara' => 'Guadalajara',
        'Puebla' => 'Puebla',
        'Ticomán' => 'Ticomán',
        'Copale' => 'Copalera' // Caso específico reportado
    ];
    
    foreach ($accentMap as $search => $replace) {
        if (strpos($ciudad, $search) !== false) $ciudad = str_replace($search, $replace, $ciudad);
        if (strpos($colonia, $search) !== false) $colonia = str_replace($search, $replace, $colonia);
        if (strpos($estado, $search) !== false) $estado = str_replace($search, $replace, $estado);
    }
    
    // Casos especiales de partículas (de, la, del...)
    $estado = str_ireplace(' De ', ' de ', $estado);
    
    if (empty($cp) || strlen($cp) !== 5) {
        throw new Exception('Código postal inválido o incompleto.');
    }
    
    if (empty($colonia) || empty($ciudad) || empty($estado)) {
        throw new Exception('Dirección incompleta. Por favor llena todos los campos (Ciudad, Colonia y Estado).');
    }
    
    $database = new Database();
    $conn = $database->getConnection();
    
    $cliente_id = $cliente_id_session; // Usamos el ID de sesión guardado antes de cerrarla
    
    // Extraer carrito actual - Corregido para ser específico al usuario actual
    $query = "
        SELECT 
            c.cantidad,
            COALESCE(p.peso_gramos, 500) as peso_gramos,
            COALESCE(p.largo_cm, 20) as largo_cm,
            COALESCE(p.ancho_cm, 15) as ancho_cm,
            COALESCE(p.alto_cm, 10) as alto_cm
        FROM carrito_compras c
        JOIN productos p ON c.id_producto = p.id
        WHERE (c.id_cliente = ? OR (c.id_cliente IS NULL AND c.session_id = ?))
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->execute([$cliente_id, session_id()]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($items)) {
        throw new Exception('Tu carrito está vacío (o expiró la sesión). Agrega productos para cotizar.');
    }
    
    // ── ALGORITMO MULTI-CAJA ──────────────────────────────────────────
    $BOX_MAX_ALTO  = 60;    // cm máximo apilable por caja
    $BOX_MAX_PESO  = 25.0;  // kg máximo por caja
    $BOX_MIN_LARGO = 20;    // mínimos exigidos por paqueterías
    $BOX_MIN_ANCHO = 15;
    $BOX_MIN_ALTO  = 10;

    // Expandir por cantidad (3x mayonesa = 3 unidades individuales)
    $units = [];
    foreach ($items as $item) {
        for ($i = 0; $i < (int)$item['cantidad']; $i++) {
            $units[] = [
                'peso_kg' => max(0.01, round($item['peso_gramos'] / 1000, 3)),
                'largo'   => max(1, (int)$item['largo_cm']),
                'ancho'   => max(1, (int)$item['ancho_cm']),
                'alto'    => max(1, (int)$item['alto_cm']),
            ];
        }
    }

    // Ordenar por volumen descendente (el más grande primero)
    usort($units, fn($a, $b) =>
        ($b['largo'] * $b['ancho'] * $b['alto']) <=> ($a['largo'] * $a['ancho'] * $a['alto'])
    );

    // Column-stacking: apilar en caja hasta límite de alto/peso, luego abrir caja nueva
    $boxes = [];
    foreach ($units as $unit) {
        $placed = false;
        foreach ($boxes as &$box) {
            if (($box['alto'] + $unit['alto']) <= $BOX_MAX_ALTO &&
                ($box['peso']  + $unit['peso_kg']) <= $BOX_MAX_PESO) {
                $box['largo']  = max($box['largo'], $unit['largo']);
                $box['ancho']  = max($box['ancho'], $unit['ancho']);
                $box['alto']  += $unit['alto'];
                $box['peso']  += $unit['peso_kg'];
                $placed = true;
                break;
            }
        }
        unset($box);
        if (!$placed) {
            $boxes[] = ['largo' => $unit['largo'], 'ancho' => $unit['ancho'],
                        'alto'  => $unit['alto'],  'peso'  => $unit['peso_kg']];
        }
    }

    // Construir array parcels con mínimos garantizados
    $parcels = [];
    foreach ($boxes as $box) {
        $parcels[] = [
            'length' => max((int)$box['largo'], $BOX_MIN_LARGO),
            'width'  => max((int)$box['ancho'], $BOX_MIN_ANCHO),
            'height' => max((int)$box['alto'],  $BOX_MIN_ALTO),
            'weight' => max(round($box['peso'], 2), 1.0),
        ];
    }
    error_log('[SKYDROPX] Multi-caja: ' . count($units) . ' unid → ' . count($parcels) . ' cajas');
    // ────────────────────────────────────────────────────────────────────────────
    
    // Estructurar el JSON para Skydropx con multi-parcels
    $quotationData = [
        'quotation' => [
            'address_from' => [
                'country_code' => SKYDROPX_ORIGIN_ADDRESS['country_code'],
                'postal_code'  => SKYDROPX_ORIGIN_ADDRESS['postal_code'],
                'area_level1'  => SKYDROPX_ORIGIN_ADDRESS['area_level1'],
                'area_level2'  => SKYDROPX_ORIGIN_ADDRESS['area_level2'],
                'area_level3'  => SKYDROPX_ORIGIN_ADDRESS['area_level3']
            ],
            'address_to' => [
                'country_code' => 'MX',
                'postal_code'  => $cp,
                'area_level1'  => $estado,
                'area_level2'  => $ciudad,
                'area_level3'  => $colonia
            ],
            'parcels' => $parcels
        ]
    ];
    
    $skydropxHeaders = getSkydropxHeaders();
    
    // Función para realizar la petición a Skydropx
    $callSkydropx = function($data) use ($skydropxHeaders) {
        $ch = curl_init(SKYDROPX_API_URL . '/quotations');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $skydropxHeaders,
            CURLOPT_TIMEOUT => 45, // Aumentado de 25 a 45 para soportar el cold start de rutas nuevas de Skydropx
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        
        $startTime = microtime(true);
        $response = curl_exec($ch);
        $responseTime = round((microtime(true) - $startTime) * 1000);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        return [
            'response' => $response,
            'http_code' => $httpCode,
            'curl_error' => $curlError,
            'response_time_ms' => $responseTime
        ];
    };

    // Reintento automático: Skydropx puede tardar hasta 30s en "despertar" rutas nuevas (cold start)
    // o devolver 201 con rates vacíos mientras cotiza en segundo plano.
    $maxAttempts = 3;
    $attempt = 1;
    $result = null;
    $apiRes = null;

    while ($attempt <= $maxAttempts) {
        $apiRes = $callSkydropx($quotationData);
        $result = json_decode($apiRes['response'], true);
        
        // Buscar rates en todos los formatos posibles de la respuesta de Skydropx
        $rates = $result['data']['attributes']['rates'] ?? $result['attributes']['rates'] ?? $result['rates'] ?? [];
        $rateCount = count($rates);
        
        error_log("[SKYDROPX] Intento $attempt para $cp. Tarifas recibidas: $rateCount. HTTP: {$apiRes['http_code']}. Tiempo: {$apiRes['response_time_ms']}ms");

        // Condición de éxito (tenemos tarifas) o error definitivo (422 Validación, etc)
        if ($rateCount > 0 || ($apiRes['http_code'] !== 201 && $apiRes['http_code'] !== 200)) {
            break;
        }
        
        // HTTP 201 pero sin rates = Skydropx sigue cotizando en background o cold-start fallido.
        // Pausa larga para darle oportunidad de llenar el caché antes del siguiente intento.
        if ($attempt < $maxAttempts) {
            sleep(2); // Esperar 2 segundos completos antes de insistir
        }
        $attempt++;
    }

    // Registrar llamada final en el log (la que define el resultado)
    logApiCall(
        'checkout_quotation_final',
        SKYDROPX_API_URL . '/quotations',
        'POST',
        $quotationData,
        [
            'http_code' => $apiRes['http_code'],
            'response' => $apiRes['response'],
            'response_time_ms' => $apiRes['response_time_ms']
        ],
        ($apiRes['http_code'] === 200 || $apiRes['http_code'] === 201),
        $apiRes['curl_error']
    );
    
    if ($apiRes['curl_error']) {
        throw new Exception('Error de comunicación con el motor de envíos. Intenta de nuevo.');
    }
    
    if ($apiRes['http_code'] !== 201 && $apiRes['http_code'] !== 200) {
        if ($apiRes['http_code'] === 422) {
            throw new Exception("Dirección o CP no válido para Skydropx. Revisa los datos ingresados.");
        }
        $errorMsg = $result['message'] ?? 'Código Postal sin cobertura o inválido.';
        throw new Exception("Error de Paquetería: $errorMsg");
    }
    
    $opciones = [];
    if (!empty($result['rates'])) {
        foreach ($result['rates'] as $rate) {
            $costo = floatval($rate['total']);
            if ($costo > 0) {
                $opciones[] = [
                    'rate_id' => $rate['id'],
                    'carrier' => $rate['provider_name'] ?? 'Desconocido',
                    'service' => $rate['service_level_name'] ?? 'Estándar',
                    'costo' => $costo,
                    'dias' => intval($rate['days'] ?? 3)
                ];
            }
        }
    }
    
    if (empty($opciones)) {
        throw new Exception('No hay paqueterías disponibles para esta ruta.');
    }
    
    usort($opciones, function($a, $b) { return $a['costo'] <=> $b['costo']; });
    
    // Guardar cotización en la base de datos para recuperar el nombre del servicio durante el checkout
    try {
        $quotation_id = $result['data']['id'] ?? $result['id'] ?? uniqid('quot_');
        $stmt = $conn->prepare("
            INSERT INTO skydropx_quotations 
            (quotation_id, cliente_id, session_id, address_from, address_to, parcels, rates, is_completed, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, DATE_ADD(NOW(), INTERVAL 24 HOUR))
        ");
        $stmt->execute([
            $quotation_id,
            $cliente_id_session ?? null,
            session_id(),
            json_encode($quotationData['quotation']['address_from'] ?? []),
            json_encode($quotationData['quotation']['address_to'] ?? []),
            json_encode($quotationData['quotation']['parcels'] ?? []),
            json_encode($opciones) // Guardamos las opciones simplificadas
        ]);
    } catch (Exception $e) {
        error_log("Error guardando cotizacion en skydropx_checkout_quote.php: " . $e->getMessage());
    }
    
    echo json_encode([
        'success' => true,
        'rates' => $opciones
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
