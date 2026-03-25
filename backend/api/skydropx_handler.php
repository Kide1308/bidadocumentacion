<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// api/skydropx_handler.php - VERSIÓN CORREGIDA Y COMPLETA

if (ob_get_level()) {
    ob_end_clean();
}
ob_start();

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/skydropx_config.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Usuario no autenticado'
    ]);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    switch($action) {
        case 'cotizar':
            cotizarEnvio();
            break;
            
        case 'guardar_shipping_selection':
            guardarSeleccionEnvio();
            break;
            
        case 'crear_envio':
            crearEnvio();
            break;
            
        case 'rastrear':
            rastrearEnvio();
            break;
            
        default:
            throw new Exception('Acción no válida: ' . $action);
    }
} catch (Exception $e) {
    logApiCall('error', 'EXCEPTION', 'N/A', [], null, false, $e->getMessage());
    
    ob_end_clean();
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

// ============================================================================
// COTIZAR ENVÍO - VERSIÓN CORREGIDA
// ============================================================================
function cotizarEnvio() {
    $database = new Database();
    $conn = $database->getConnection();
    
    $direccion_id = $_POST['direccion_id'] ?? null;
    
    if (!$direccion_id) {
        throw new Exception('Dirección requerida');
    }
    
    // Obtener dirección del cliente
    $stmt = $conn->prepare("SELECT * FROM direcciones_envio WHERE id = ? AND id_cliente = ?");
    $stmt->execute([$direccion_id, $_SESSION['usuario_id']]);
    $direccion = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$direccion) {
        throw new Exception('Dirección no encontrada');
    }
    
    // ✅ CORRECCIÓN: Incluir variantes en la consulta
    $stmt = $conn->prepare("
        SELECT 
            c.cantidad,
            c.tipo_item,
            c.variante_data,
            COALESCE(
                CASE 
                    WHEN c.variante_data IS NOT NULL AND JSON_EXTRACT(c.variante_data, '$.variante_id') IS NOT NULL
                    THEN (SELECT pv.peso_gramos FROM producto_variantes pv 
                          WHERE pv.id = JSON_EXTRACT(c.variante_data, '$.variante_id'))
                    ELSE p.peso_gramos
                END, 
                100
            ) as peso_gramos,
            COALESCE(p.largo_cm, 20) as largo_cm,
            COALESCE(p.ancho_cm, 15) as ancho_cm,
            COALESCE(p.alto_cm, 10) as alto_cm,
            p.requiere_empaque_especial
        FROM carrito_compras c
        LEFT JOIN productos p ON c.id_producto = p.id AND c.tipo_item = 'producto'
        WHERE (c.id_cliente = ? OR (c.id_cliente IS NULL AND c.session_id = ?))
    ");
    $stmt->execute([$_SESSION['usuario_id'] ?? null, session_id()]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($items)) {
        throw new Exception('El carrito está vacío');
    }
    
    // Calcular dimensiones y peso
    $peso_total_kg = 0;
    $largo_max = 0;
    $ancho_max = 0;
    $alto_total = 0;
    $requiere_empaque_especial = false;
    
    foreach ($items as $item) {
        $peso_item = ($item['peso_gramos'] * $item['cantidad']) / 1000;
        $peso_total_kg += $peso_item;
        
        $largo_max = max($largo_max, $item['largo_cm']);
        $ancho_max = max($ancho_max, $item['ancho_cm']);
        $alto_total += ($item['alto_cm'] * $item['cantidad']);
        
        if ($item['requiere_empaque_especial']) {
            $requiere_empaque_especial = true;
        }
    }
    
    // Ajustes de empaque
    if ($requiere_empaque_especial) {
        $peso_total_kg += 0.2; // Material adicional
        $largo_max += 5;
        $ancho_max += 5;
        $alto_total += 5;
    }
    
    $peso_total_kg = max($peso_total_kg, 0.5);
    $largo_max = max($largo_max, 20);
    $ancho_max = max($ancho_max, 15);
    $alto_total = max($alto_total, 10);
    
    // Estructura de cotización
    $quotationData = [
        'quotation' => [
            'address_from' => [
                'country_code' => SKYDROPX_ORIGIN_ADDRESS['country_code'],
                'postal_code' => SKYDROPX_ORIGIN_ADDRESS['postal_code'],
                'area_level1' => SKYDROPX_ORIGIN_ADDRESS['area_level1'],
                'area_level2' => SKYDROPX_ORIGIN_ADDRESS['area_level2'],
                'area_level3' => SKYDROPX_ORIGIN_ADDRESS['area_level3']
            ],
            'address_to' => [
                'country_code' => 'MX',
                'postal_code' => $direccion['codigo_postal'],
                'area_level1' => $direccion['estado'],
                'area_level2' => $direccion['ciudad'],
                'area_level3' => $direccion['colonia'] ?? $direccion['ciudad']
            ],
            'parcels' => [[
                'length' => (int)$largo_max,
                'width' => (int)$ancho_max,
                'height' => (int)$alto_total,
                'weight' => round($peso_total_kg, 2)
            ]]
        ]
    ];
    
    error_log("📦 Cotizando envío Skydropx: " . json_encode($quotationData, JSON_UNESCAPED_UNICODE));
    
    $ch = curl_init(SKYDROPX_API_URL . '/quotations');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($quotationData),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => getSkydropxHeaders(),
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    
    $startTime = microtime(true);
    $response = curl_exec($ch);
    $responseTime = round((microtime(true) - $startTime) * 1000);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    
    // ✅ CORRECCIÓN: Guardar log de la llamada
    logApiCall(
        'quotation',
        SKYDROPX_API_URL . '/quotations',
        'POST',
        $quotationData,
        [
            'http_code' => $httpCode,
            'response' => $response,
            'response_time_ms' => $responseTime
        ],
        ($httpCode === 200 || $httpCode === 201),
        $curlError
    );
    
    if ($curlError) {
        error_log("❌ Error CURL Skydropx: " . $curlError);
        throw new Exception('Error de conexión con Skydropx: ' . $curlError);
    }
    
    if ($httpCode !== 201 && $httpCode !== 200) {
        $errorData = json_decode($response, true);
        $errorMsg = $errorData['message'] ?? $errorData['error'] ?? 'Error desconocido';
        
        error_log("❌ Error Skydropx HTTP $httpCode: " . $response);
        throw new Exception("Error al cotizar con Skydropx (HTTP $httpCode): $errorMsg");
    }
    
    $result = json_decode($response, true);
    
    if (!$result || !isset($result['id'])) {
        throw new Exception('Respuesta inválida de Skydropx');
    }
    
    // Procesar rates
    $quotation_id = $result['id'];
    $is_completed = $result['is_completed'] ?? false;
    $opciones = [];
    
    if (!empty($result['rates'])) {
        foreach ($result['rates'] as $rate) {
            if (isset($rate['success']) && $rate['success'] === true) {
                $opciones[] = [
                    'rate_id' => $rate['id'],
                    'carrier' => $rate['provider_name'] ?? 'Desconocido',
                    'carrier_display' => $rate['provider_display_name'] ?? $rate['provider_name'],
                    'product' => $rate['provider_service_name'] ?? 'Servicio',
                    'costo' => floatval($rate['total'] ?? $rate['amount'] ?? 0),
                    'dias_entrega' => intval($rate['days'] ?? 3),
                    'currency' => $rate['currency_code'] ?? 'MXN'
                ];
            }
        }
    }
    
    if (empty($opciones)) {
        throw new Exception('No se encontraron opciones de envío disponibles para esta dirección.');
    }
    
    usort($opciones, fn($a, $b) => $a['costo'] <=> $b['costo']);
    
    // ✅ CORRECCIÓN: Guardar en tabla correcta
    try {
        $stmt = $conn->prepare("
            INSERT INTO skydropx_quotations 
            (quotation_id, cliente_id, session_id, address_from, address_to, 
             parcels, rates, is_completed, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))
        ");
        
        $stmt->execute([
            $quotation_id,
            $_SESSION['usuario_id'],
            session_id(),
            json_encode($quotationData['quotation']['address_from']),
            json_encode($quotationData['quotation']['address_to']),
            json_encode($quotationData['quotation']['parcels']),
            json_encode($result['rates']),
            $is_completed ? 1 : 0
        ]);
        
        error_log("✅ Cotización guardada en BD: ID={$quotation_id}");
    } catch (Exception $e) {
        error_log("⚠️ Error guardando cotización en BD: " . $e->getMessage());
    }
    
    $_SESSION['skydropx_quotation_id'] = $quotation_id;
    $_SESSION['skydropx_rates'] = $opciones;
    
    ob_end_clean();
    echo json_encode([
        'success' => true,
        'data' => [
            'quotation_id' => $quotation_id,
            'is_completed' => $is_completed,
            'opciones' => $opciones
        ]
    ]);
}

// ============================================================================
// GUARDAR SELECCIÓN
// ============================================================================
function guardarSeleccionEnvio() {
    $rate_id = $_POST['rate_id'] ?? null;
    $carrier = $_POST['carrier'] ?? null;
    $service = $_POST['product'] ?? '';
    $costo = floatval($_POST['costo'] ?? 0);
    $dias_entrega = intval($_POST['dias_entrega'] ?? 0);
    
    if (!$rate_id || !$carrier) {
        throw new Exception('Datos incompletos');
    }
    
    $_SESSION['skydropx_selected_rate'] = [
        'rate_id' => $rate_id,
        'carrier' => $carrier,
        'service' => $service,
        'costo' => $costo,
        'dias_entrega' => $dias_entrega
    ];
    
    ob_end_clean();
    echo json_encode([
        'success' => true,
        'message' => 'Selección guardada',
        'data' => $_SESSION['skydropx_selected_rate']
    ]);
}

// ============================================================================
// CREAR ENVÍO (NUEVA FUNCIÓN PÚBLICA)
// ============================================================================
function crearEnvio() {
    $database = new Database();
    $conn = $database->getConnection();
    
    $pedido_id = $_POST['pedido_id'] ?? null;
    
    if (!$pedido_id) {
        throw new Exception('Pedido ID requerido');
    }
    
    // Verificar que el pedido pertenece al usuario
    $stmt = $conn->prepare("SELECT id FROM pedidos WHERE id = ? AND id_cliente = ?");
    $stmt->execute([$pedido_id, $_SESSION['usuario_id']]);
    
    if (!$stmt->fetch()) {
        throw new Exception('Pedido no encontrado');
    }
    
    $rate_id = $_SESSION['skydropx_selected_rate']['rate_id'] ?? null;
    
    if (!$rate_id) {
        throw new Exception('No hay rate seleccionado. Debe cotizar primero.');
    }
    
    $result = generarGuiaEnvio($conn, $pedido_id, $rate_id);
    
    ob_end_clean();
    echo json_encode($result);
}

// ============================================================================
// GENERAR GUÍA - VERSIÓN MEJORADA
// ============================================================================
function generarGuiaEnvio($conn, $pedido_id, $rate_id) {
    $stmt = $conn->prepare("
        SELECT p.*, d.*, c.email as cliente_email, c.nombre as cliente_nombre
        FROM pedidos p
        JOIN direcciones_envio d ON p.id_direccion_envio = d.id
        JOIN clientes c ON p.id_cliente = c.id
        WHERE p.id = ?
    ");
    $stmt->execute([$pedido_id]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$pedido) {
        throw new Exception('Pedido no encontrado');
    }
    
    // Obtener items del pedido
    $stmt = $conn->prepare("
        SELECT nombre_producto, cantidad 
        FROM pedido_detalles 
        WHERE id_pedido = ?
        LIMIT 3
    ");
    $stmt->execute([$pedido_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $descripcion_contenido = '';
    foreach ($items as $item) {
        $descripcion_contenido .= $item['cantidad'] . 'x ' . $item['nombre_producto'] . ', ';
    }
    $descripcion_contenido = rtrim($descripcion_contenido, ', ');
    
    if (empty($descripcion_contenido)) {
        $descripcion_contenido = 'Productos varios';
    }
    
    $shipmentData = [
        'shipment' => [
            'rate_id' => $rate_id,
            'address_from' => [
                'street1' => SKYDROPX_ORIGIN_ADDRESS['street1'],
                'name' => SKYDROPX_ORIGIN_ADDRESS['name'],
                'company' => SKYDROPX_ORIGIN_ADDRESS['company'],
                'phone' => SKYDROPX_ORIGIN_ADDRESS['phone'],
                'email' => SKYDROPX_ORIGIN_ADDRESS['email'],
                'reference' => SKYDROPX_ORIGIN_ADDRESS['reference']
            ],
            'address_to' => [
                'street1' => $pedido['calle_numero'],
                'name' => $pedido['nombre_destinatario'],
                'company' => '',
                'phone' => $pedido['telefono_contacto'],
                'email' => $pedido['cliente_email'],
                'reference' => $pedido['referencias'] ?? ''
            ],
            'packages' => [[
                'package_number' => 1,
                'package_type' => SKYDROPX_DEFAULT_PACKAGE_TYPE,
                'consignment_note' => SKYDROPX_DEFAULT_CONSIGNMENT_NOTE,
                'content' => substr($descripcion_contenido, 0, 100)
            ]]
        ]
    ];
    
    error_log("📦 Creando envío Skydropx para pedido #$pedido_id");
    
    $ch = curl_init(SKYDROPX_API_URL . '/shipments');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($shipmentData),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => getSkydropxHeaders(),
        CURLOPT_TIMEOUT => 30
    ]);
    
    $startTime = microtime(true);
    $response = curl_exec($ch);
    $responseTime = round((microtime(true) - $startTime) * 1000);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    
    // ✅ Guardar log
    logApiCall(
        'shipment_create',
        SKYDROPX_API_URL . '/shipments',
        'POST',
        $shipmentData,
        [
            'http_code' => $httpCode,
            'response' => $response,
            'response_time_ms' => $responseTime
        ],
        ($httpCode >= 200 && $httpCode < 300),
        $curlError,
        $pedido_id
    );
    
    if ($curlError) {
        error_log("❌ Error CURL: " . $curlError);
        throw new Exception('Error de conexión con Skydropx');
    }
    
    if ($httpCode !== 202 && $httpCode !== 201 && $httpCode !== 200) {
        error_log("❌ Error HTTP $httpCode: " . $response);
        $errorData = json_decode($response, true);
        $errorMsg = $errorData['message'] ?? $errorData['error'] ?? 'Error desconocido';
        throw new Exception("Error al crear envío (HTTP $httpCode): $errorMsg");
    }
    
    $result = json_decode($response, true);
    
    if (!$result || !isset($result['data'])) {
        throw new Exception('Respuesta inválida de Skydropx');
    }
    
    $shipmentId = $result['data']['id'] ?? null;
    $carrier = $result['data']['attributes']['carrier_name'] ?? 'Skydropx';
    $serviceName = $result['data']['attributes']['service_level_name'] ?? '';
    $trackingNumber = null;
    $labelUrl = null;
    $trackingUrl = null;
    
    // Buscar en included
    if (!empty($result['included'])) {
        foreach ($result['included'] as $included) {
            if ($included['type'] === 'packages') {
                $trackingNumber = $included['attributes']['tracking_number'] ?? null;
                $labelUrl = $included['attributes']['label_url'] ?? null;
                $trackingUrl = $included['attributes']['tracking_url_provider'] ?? null;
                break;
            }
        }
    }
    
    error_log("✅ Envío creado: ID={$shipmentId}, Tracking={$trackingNumber}");
    
    // ✅ CORRECCIÓN: Actualizar TODOS los campos necesarios
    $stmt = $conn->prepare("
        UPDATE pedidos 
        SET 
            skydropx_rate_id = ?,
            skydropx_shipment_id = ?,
            skydropx_carrier_name = ?,
            skydropx_service_name = ?,
            skydropx_tracking_number = ?,
            skydropx_label_url = ?,
            numero_seguimiento = ?,
            paqueteria = ?,
            estado = 'procesando'
        WHERE id = ?
    ");
    $stmt->execute([
        $rate_id,
        $shipmentId,
        $carrier,
        $serviceName,
        $trackingNumber,
        $labelUrl,
        $trackingNumber,
        $carrier,
        $pedido_id
    ]);
    
    // ✅ CORRECCIÓN: Guardar en tabla skydropx_shipments
    try {
        $stmt = $conn->prepare("
            INSERT INTO skydropx_shipments 
            (shipment_id, pedido_id, rate_id, carrier_name, service_name, 
             shipping_cost, tracking_number, label_url, status, packages, api_response)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'success', ?, ?)
        ");
        
        $shippingCost = $_SESSION['skydropx_selected_rate']['costo'] ?? 0;
        
        $stmt->execute([
            $shipmentId,
            $pedido_id,
            $rate_id,
            $carrier,
            $serviceName,
            $shippingCost,
            $trackingNumber,
            $labelUrl,
            json_encode($shipmentData['shipment']['packages']),
            json_encode($result)
        ]);
        
        error_log("✅ Shipment guardado en BD");
    } catch (Exception $e) {
        error_log("⚠️ Error guardando shipment: " . $e->getMessage());
    }
    
    return [
        'success' => true,
        'data' => [
            'shipment_id' => $shipmentId,
            'tracking_number' => $trackingNumber,
            'tracking_url' => $trackingUrl,
            'label_url' => $labelUrl,
            'carrier' => $carrier,
            'service' => $serviceName
        ]
    ];
}

// ============================================================================
// RASTREAR ENVÍO
// ============================================================================
function rastrearEnvio() {
    $tracking_number = $_POST['tracking_number'] ?? $_GET['tracking_number'] ?? null;
    $carrier = $_POST['carrier'] ?? $_GET['carrier'] ?? null;
    
    if (!$tracking_number) {
        throw new Exception('Número de rastreo requerido');
    }
    
    $url = SKYDROPX_API_URL . "/shipments/tracking";
    $url .= "?tracking_number=" . urlencode($tracking_number);
    if ($carrier) {
        $url .= "&carrier_name=" . urlencode($carrier);
    }
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => getSkydropxHeaders(),
        CURLOPT_TIMEOUT => 15
    ]);
    
    $startTime = microtime(true);
    $response = curl_exec($ch);
    $responseTime = round((microtime(true) - $startTime) * 1000);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    logApiCall(
        'tracking',
        $url,
        'GET',
        ['tracking_number' => $tracking_number, 'carrier' => $carrier],
        [
            'http_code' => $httpCode,
            'response' => $response,
            'response_time_ms' => $responseTime
        ],
        ($httpCode === 200)
    );
    
    if ($httpCode !== 200) {
        throw new Exception('Error al rastrear envío');
    }
    
    ob_end_clean();
    echo $response;
}

// logApiCall ahora está en skydropx_functions.php
?>