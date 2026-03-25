<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// api/skydropx_functions.php - VERSIÓN CON CAJAS ESTÁNDAR

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/skydropx_config.php';


/**
 * ✅ Cargar configuración de cajas estándar
 */
function getCajasEstandar() {
    static $cajas = null;
    
    if ($cajas === null) {
        $config_path = __DIR__ . '/../config/cajas_estandar.php';
        
        if (!file_exists($config_path)) {
            error_log("[SKYDROPX ERROR] No se encontró cajas_estandar.php");
            // Fallback a cajas básicas
            $cajas = [
                'sobre' => [
                    'codigo_empaque' => '5H4',
                    'peso_max_kg' => 0.5,
                    'volumen_max_cm3' => 1000,
                    'dimensiones' => ['largo' => 30, 'ancho' => 20, 'alto' => 2]
                ],
                'caja_mediana' => [
                    'codigo_empaque' => '4G',
                    'peso_max_kg' => 5,
                    'volumen_max_cm3' => 36000,
                    'dimensiones' => ['largo' => 40, 'ancho' => 30, 'alto' => 30]
                ]
            ];
        } else {
            $cajas = require $config_path;
        }
    }
    
    return $cajas;
}

/**
 * ✅ Seleccionar la caja más apropiada según peso y volumen
 */
function seleccionarCajaOptima($peso_kg, $volumen_cm3, $productos_caja) {
    $cajas = getCajasEstandar();
    
    // Ordenar cajas por tamaño (de menor a mayor)
    uasort($cajas, function($a, $b) {
        return $a['volumen_max_cm3'] <=> $b['volumen_max_cm3'];
    });
    
    // Buscar la caja más pequeña que quepa
    foreach ($cajas as $key => $caja) {
        if ($peso_kg <= $caja['peso_max_kg'] && $volumen_cm3 <= $caja['volumen_max_cm3']) {
            error_log("[SKYDROPX] ✅ Caja seleccionada: {$caja['nombre']} ({$key}) - Peso: {$peso_kg}kg/{$caja['peso_max_kg']}kg, Vol: {$volumen_cm3}cm³/{$caja['volumen_max_cm3']}cm³");
            return [
                'key' => $key,
                'config' => $caja
            ];
        }
    }
    
    // Si no cabe en ninguna, usar la más grande
    $ultima_caja = end($cajas);
    $ultima_key = key($cajas);
    
    error_log("[SKYDROPX] ⚠️ Productos exceden cajas estándar. Usando: {$ultima_caja['nombre']}");
    
    return [
        'key' => $ultima_key,
        'config' => $ultima_caja
    ];
}

/**
 * ✅ NUEVA FUNCIÓN: Calcular cajas con configuración estándar
 */
function calcularCajasOptimizadas($productos_pedido) {
    $cajas = [];
    $productos_restantes = $productos_pedido;
    
    // Ordenar productos por precio total descendente (más caros primero)
    usort($productos_restantes, function($a, $b) {
        $precio_a = ($a['precio_unitario'] ?? 0) * ($a['cantidad'] ?? 1);
        $precio_b = ($b['precio_unitario'] ?? 0) * ($b['cantidad'] ?? 1);
        return $precio_b <=> $precio_a;
    });
    
    while (!empty($productos_restantes)) {
        $caja_actual = [
            'productos' => [],
            'peso_kg' => 0,
            'volumen_cm3' => 0,
            'consignment_note' => null,
            'precio_max' => 0
        ];
        
        $productos_para_siguiente = [];
        
        foreach ($productos_restantes as $prod) {
            $peso_prod = (($prod['peso_gramos'] ?? 100) * $prod['cantidad']) / 1000;
            $largo = $prod['largo_cm'] ?? 20;
            $ancho = $prod['ancho_cm'] ?? 15;
            $alto = $prod['alto_cm'] ?? 10;
            $volumen_prod = $largo * $ancho * $alto * $prod['cantidad'];
            $precio_total = ($prod['precio_unitario'] ?? 0) * $prod['cantidad'];
            
            // Intentar agregar a la caja actual
            $peso_prueba = $caja_actual['peso_kg'] + $peso_prod;
            $volumen_prueba = $caja_actual['volumen_cm3'] + $volumen_prod;
            
            // Buscar caja que quepa con este producto agregado
            $cajas_disponibles = getCajasEstandar();
            $cabe_en_alguna = false;
            
            foreach ($cajas_disponibles as $caja_test) {
                if ($peso_prueba <= $caja_test['peso_max_kg'] && 
                    $volumen_prueba <= $caja_test['volumen_max_cm3']) {
                    $cabe_en_alguna = true;
                    break;
                }
            }
            
            if ($cabe_en_alguna || empty($caja_actual['productos'])) {
                // Agregar a caja actual
                $caja_actual['productos'][] = $prod;
                $caja_actual['peso_kg'] = $peso_prueba;
                $caja_actual['volumen_cm3'] = $volumen_prueba;
                
                // ✅ Consignment note del producto más caro
                if ($precio_total > $caja_actual['precio_max']) {
                    $caja_actual['precio_max'] = $precio_total;
                    $caja_actual['consignment_note'] = $prod['consignment_note'] ?? null;
                }
            } else {
                // No cabe, guardar para siguiente caja
                $productos_para_siguiente[] = $prod;
            }
        }
        
        // Seleccionar caja estándar apropiada
        $caja_seleccionada = seleccionarCajaOptima(
            $caja_actual['peso_kg'],
            $caja_actual['volumen_cm3'],
            $caja_actual['productos']
        );
        
        $caja_actual['caja_key'] = $caja_seleccionada['key'];
        $caja_actual['caja_config'] = $caja_seleccionada['config'];
        $caja_actual['dimensiones'] = $caja_seleccionada['config']['dimensiones'];
        $caja_actual['codigo_empaque'] = $caja_seleccionada['config']['codigo_empaque'];
        
        // Si no hay consignment note, usar default
        if (empty($caja_actual['consignment_note'])) {
            $caja_actual['consignment_note'] = SKYDROPX_DEFAULT_CONSIGNMENT_NOTE;
        }
        
        $cajas[] = $caja_actual;
        $productos_restantes = $productos_para_siguiente;
    }
    
    error_log("[SKYDROPX] 📦 Total de cajas generadas: " . count($cajas));
    foreach ($cajas as $i => $c) {
        error_log("[SKYDROPX] Caja #" . ($i+1) . ": {$c['caja_config']['nombre']} - {$c['peso_kg']}kg, {$c['volumen_cm3']}cm³, " . count($c['productos']) . " productos");
    }
    
    return $cajas;
}

/**
 * ✅ FUNCIÓN MEJORADA: Genera guía con cajas estándar
 */
function generarGuiaEnvio($conn, $pedido_id, $rate_id) {
    if ($rate_id === 'manual_rate') {
        return [
            'success' => false,
            'message' => 'Envío manual (sin rate de Skydropx)'
        ];
    }
    // Obtener datos del pedido
    $stmt = $conn->prepare("
        SELECT 
            p.*, 
            d.*, 
            COALESCE(c.email, p.email_contacto, d.email_contacto) as email_final,
            COALESCE(c.nombre, d.nombre_destinatario) as nombre_final,
            COALESCE(c.telefono, d.telefono_contacto) as telefono_final
        FROM pedidos p
        JOIN direcciones_envio d ON p.id_direccion_envio = d.id
        LEFT JOIN clientes c ON p.id_cliente = c.id
        WHERE p.id = ?
    ");
    $stmt->execute([$pedido_id]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$pedido) {
        throw new Exception('Pedido no encontrado');
    }
    
    // Obtener TODOS los productos del pedido
    $stmt = $conn->prepare("
        SELECT 
            pd.id_producto,
            pd.tipo_item,
            pd.nombre_producto,
            pd.cantidad,
            pd.precio_unitario,
            pd.precio_unitario,
            COALESCE(p.peso_gramos, 100) as peso_gramos,
            COALESCE(p.largo_cm, 20) as largo_cm,
            COALESCE(p.ancho_cm, 15) as ancho_cm,
            COALESCE(p.alto_cm, 10) as alto_cm,
            p.consignment_note
        FROM pedido_detalles pd
        LEFT JOIN productos p ON pd.id_producto = p.id AND pd.tipo_item = 'producto'
        WHERE pd.id_pedido = ?
    ");
    $stmt->execute([$pedido_id]);
    $productos_pedido = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($productos_pedido)) {
        error_log("[SKYDROPX ERROR] No hay productos en el pedido #$pedido_id");
        throw new Exception('No hay productos en el pedido');
    }
    
    error_log("[SKYDROPX] 🛒 Procesando " . count($productos_pedido) . " productos del pedido #$pedido_id");
    
    // ✅ Calcular cajas con configuración estándar
    $cajas = calcularCajasOptimizadas($productos_pedido);
    
    // Preparar array de products (para toda la guía)
    $products = [];
    foreach ($productos_pedido as $item) {
        $nombre_completo = $item['nombre_producto'];
        
        $products[] = [
            'name' => substr($nombre_completo, 0, 50),
            'quantity' => (int)$item['cantidad'],
            'price' => (float)$item['precio_unitario']
        ];
    }
    
    // ✅ Crear packages según Skydropx API
    $packages = [];
    
    foreach ($cajas as $index => $caja) {
        $package_number = $index + 1;
        $dim = $caja['dimensiones'];
        
        $packages[] = [
            'package_number' => $package_number,
            'package_protected' => false,
            'consignment_note' => $caja['consignment_note'],
            'package_type' => $caja['codigo_empaque'],
            'weight' => round($caja['peso_kg'], 2),
            'length' => (int)$dim['largo'],
            'width' => (int)$dim['ancho'],
            'height' => (int)$dim['alto'],
            'products' => $products
        ];
        
        error_log("[SKYDROPX] 📦 Package #{$package_number}: {$caja['caja_config']['nombre']} ({$dim['largo']}x{$dim['ancho']}x{$dim['alto']}cm, {$caja['peso_kg']}kg) - CN: {$caja['consignment_note']}");
    }
    
    // Estructura para Skydropx
    $shipmentData = [
        'shipment' => [
            'rate_id' => $rate_id,
            'printing_format' => 'standard',
            'address_from' => [
                'street1' => SKYDROPX_ORIGIN_ADDRESS['street1'],
                'name' => SKYDROPX_ORIGIN_ADDRESS['name'],
                'company' => SKYDROPX_ORIGIN_ADDRESS['company'],
                'phone' => SKYDROPX_ORIGIN_ADDRESS['phone'],
                'email' => SKYDROPX_ORIGIN_ADDRESS['email'],
                'reference' => substr(SKYDROPX_ORIGIN_ADDRESS['reference'] ?? '', 0, 30)
            ],
            'address_to' => [
                'street1' => $pedido['calle_numero'],
                'name' => $pedido['nombre_final'],
                'company' => !empty($pedido['empresa']) ? $pedido['empresa'] : 'Particular',
                'phone' => $pedido['telefono_final'],
                'email' => $pedido['email_final'],
                'reference' => substr($pedido['referencias'] ?? 'Sin referencias', 0, 30),
                'postal_code' => $pedido['codigo_postal'],
                'area_level1' => $pedido['estado_mex'] ?? 'Edomex',
                'area_level2' => $pedido['ciudad'],
                'area_level3' => $pedido['colonia']
            ],
            'packages' => $packages
        ]
    ];
    
    error_log("[SKYDROPX] 🚀 Enviando a Skydropx: " . count($packages) . " paquete(s)");
    
    $ch = curl_init(SKYDROPX_API_URL . '/shipments');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($shipmentData),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => getSkydropxHeaders(),
        CURLOPT_TIMEOUT => 30
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    
    if ($curlError) {
        error_log("[SKYDROPX ERROR] CURL: " . $curlError);
        return [
            'success' => false,
            'message' => 'Error de conexion con Skydropx: ' . $curlError
        ];
    }
    
    error_log("[SKYDROPX] Respuesta HTTP {$httpCode}");
    
    if (!in_array($httpCode, [200, 201, 202])) {
        $errorData = json_decode($response, true);
        $errorMsg = $errorData['errors'] ?? $errorData['error'] ?? $errorData['message'] ?? 'Error desconocido';
        
        if (is_array($errorMsg)) {
            $errorMsg = json_encode($errorMsg, JSON_UNESCAPED_UNICODE);
        }
        
        error_log("[SKYDROPX ERROR] HTTP {$httpCode}: {$errorMsg}");
        
        return [
            'success' => false,
            'message' => "Error al crear envio (HTTP {$httpCode}): {$errorMsg}"
        ];
    }
    
    $result = json_decode($response, true);
    
    if (!$result || !isset($result['data'])) {
        return [
            'success' => false,
            'message' => 'Respuesta invalida de Skydropx'
        ];
    }
    
    $shipmentId = $result['data']['id'] ?? null;
    $carrier = $result['data']['attributes']['carrier_name'] ?? 'Skydropx';
    
    $trackingNumber = null;
    $labelUrl = null;
    $trackingUrl = null;
    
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
    
    if (!$trackingNumber && isset($result['data']['attributes']['master_tracking_number'])) {
        $trackingNumber = $result['data']['attributes']['master_tracking_number'];
    }
    
    error_log("[SKYDROPX] ✅ Envío creado exitosamente - ID: {$shipmentId}, Tracking: {$trackingNumber}");
    
    // Actualizar pedido en BD
    try {
        $stmt = $conn->prepare("
            UPDATE pedidos 
            SET 
                skydropx_rate_id = ?,
                skydropx_shipment_id = ?,
                skydropx_carrier_name = ?,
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
            $trackingNumber,
            $labelUrl,
            $trackingNumber,
            $carrier,
            $pedido_id
        ]);
    } catch (Exception $e) {
        error_log("[SKYDROPX ERROR] Error actualizando pedido: " . $e->getMessage());
    }
    
    // Guardar en skydropx_shipments
    try {
        $stmt = $conn->prepare("
            INSERT INTO skydropx_shipments 
            (shipment_id, pedido_id, rate_id, carrier_name, shipping_cost, 
             tracking_number, label_url, status, packages, api_response)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'success', ?, ?)
        ");
        
        $shippingCost = $_SESSION['skydropx_selected_rate']['costo'] ?? 0;
        
        $stmt->execute([
            $shipmentId,
            $pedido_id,
            $rate_id,
            $carrier,
            $shippingCost,
            $trackingNumber,
            $labelUrl,
            json_encode($packages),
            json_encode($result)
        ]);
    } catch (Exception $e) {
        error_log("[SKYDROPX WARNING] Error guardando shipment: " . $e->getMessage());
    }
    
    return [
        'success' => true,
        'data' => [
            'shipment_id' => $shipmentId,
            'tracking_number' => $trackingNumber,
            'tracking_url' => $trackingUrl,
            'label_url' => $labelUrl,
            'carrier' => $carrier,
            'packages_count' => count($packages)
        ]
    ];
}

/**
 * ✅ FUNCIÓN HELPER: GUARDAR LOG DE API SKYDROPX (Compartida)
 */
function logApiCall($action, $endpoint, $method, $requestData, $responseData, $success, $errorMsg = null, $pedido_id = null) {
    try {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        $database = new Database();
        $conn = $database->getConnection();
        
        $stmt = $conn->prepare("
            INSERT INTO skydropx_api_logs 
            (action, endpoint, method, request_data, response_code, response_data, 
             response_time_ms, success, error_message, pedido_id, cliente_id, session_id, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $action,
            $endpoint,
            $method,
            json_encode($requestData),
            $responseData['http_code'] ?? null,
            isset($responseData['response']) ? substr($responseData['response'], 0, 5000) : null,
            $responseData['response_time_ms'] ?? null,
            $success ? 1 : 0,
            $errorMsg,
            $pedido_id,
            $_SESSION['usuario_id'] ?? null,
            session_id(),
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Exception $e) {
        error_log("⚠️ Error guardando log API: " . $e->getMessage());
    }
}