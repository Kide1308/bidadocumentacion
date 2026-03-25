<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// api/skydropx_checkout_integration.php
// Integración automática con el proceso de pago

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/skydropx_handler.php';

/**
 * Llamar DESPUÉS de crear el pedido con Stripe
 * 
 * @param int $pedido_id ID del pedido recién creado
 * @return array Resultado del envío
 */
function procesarEnvioAutomatico($pedido_id) {
    $database = new Database();
    $conn = $database->getConnection();
    
    // Verificar que hay un rate seleccionado
    if (!isset($_SESSION['skydropx_selected_rate'])) {
        error_log("⚠️ No hay rate de Skydropx seleccionado para pedido #$pedido_id");
        return [
            'success' => false,
            'message' => 'No se seleccionó método de envío'
        ];
    }
    
    $rate_id = $_SESSION['skydropx_selected_rate']['rate_id'];
    
    try {
        // Generar guía de envío
        $result = generarGuiaEnvio($conn, $pedido_id, $rate_id);
        
        error_log("✅ Envío procesado automáticamente para pedido #$pedido_id");
        
        // Limpiar sesión
        unset($_SESSION['skydropx_quotation_id']);
        unset($_SESSION['skydropx_rates']);
        unset($_SESSION['skydropx_selected_rate']);
        
        return $result;
        
    } catch (Exception $e) {
        error_log("❌ Error procesando envío automático para pedido #$pedido_id: " . $e->getMessage());
        
        // Marcar pedido como pendiente de guía
        $stmt = $conn->prepare("
            UPDATE pedidos 
            SET notas_internas = CONCAT(COALESCE(notas_internas, ''), '\n[ERROR SKYDROPX] ', ?)
            WHERE id = ?
        ");
        $stmt->execute([$e->getMessage(), $pedido_id]);
        
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

/**
 * Reintentar generación de guía manualmente
 */
function reintentarGeneracionGuia($pedido_id) {
    $database = new Database();
    $conn = $database->getConnection();
    
    // Buscar si hay una cotización previa
    $stmt = $conn->prepare("
        SELECT sq.* FROM skydropx_quotations sq
        JOIN pedidos p ON p.id_cliente = sq.cliente_id
        WHERE p.id = ? 
        ORDER BY sq.created_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$pedido_id]);
    $quotation = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$quotation) {
        throw new Exception('No hay cotización disponible. Debe cotizar de nuevo.');
    }
    
    $rates = json_decode($quotation['rates'], true);
    
    if (empty($rates)) {
        throw new Exception('No hay rates disponibles en la cotización');
    }
    
    // Usar el primer rate disponible
    $rate_id = $rates[0]['id'] ?? null;
    
    if (!$rate_id) {
        throw new Exception('Rate ID no encontrado');
    }
    
    return generarGuiaEnvio($conn, $pedido_id, $rate_id);
}
?>