<?php
/**
 * backend/api/skydropx_webhook.php
 * Endpoint para recibir actualizaciones de estado de Skydropx (Radar Webhook).
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/notifications.php';

// 1. Obtener el cuerpo de la petición (JSON)
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON payload']);
    exit;
}

// Log para depuración (puedes ver esto en tus logs de PHP)
error_log("[SKYDROPX WEBHOOK] 📥 Recibido: " . $input);

/**
 * Payload esperado aproximado (Radar Webhook):
 * {
 *   "id": "shipment_id_888",
 *   "status": "DELIVERED",
 *   "tracking_number": "TRACK123456",
 *   "carrier": "FEDEX",
 *   "action": "SHIPMENT_UPDATED",
 *   "timestamp": "..."
 * }
 */

$skydropx_id = $data['id'] ?? null;
$raw_status = strtoupper($data['status'] ?? '');
$tracking = $data['tracking_number'] ?? null;

if (!$skydropx_id) {
    http_response_code(200); // Responder 200 para que Skydropx no reintente fallos por falta de datos irrelevantes
    echo json_encode(['status' => 'ignored', 'message' => 'No Shipment ID found']);
    exit;
}

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    // 2. Buscar el pedido correspondiente en BIDA
    $stmt = $conn->prepare("SELECT id, estado, numero_pedido FROM pedidos WHERE skydropx_shipment_id = ? OR skydropx_tracking_number = ? LIMIT 1");
    $stmt->execute([$skydropx_id, $tracking]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$pedido) {
        error_log("[SKYDROPX WEBHOOK] ⚠️ No se encontró pedido para Shipment ID: $skydropx_id o Tracking: $tracking");
        echo json_encode(['status' => 'ignored', 'message' => 'Order not found in BIDA']);
        exit;
    }
    
    $pedido_id = $pedido['id'];
    $estado_anterior = $pedido['estado'];
    $nuevo_estado_bida = null;
    $comentario = "Actualización automática via Skydropx: $raw_status";

    // 3. Mapeo de estados Skydropx -> BIDA
    switch ($raw_status) {
        case 'IN_TRANSIT':
        case 'PICKED_UP':
        case 'LAST_MILE':
        case 'EN_TRANSITO':
        case 'EN_RUTA':
            $nuevo_estado_bida = 'enviado';
            break;
            
        case 'DELIVERED':
        case 'ENTREGADO':
            $nuevo_estado_bida = 'entregado';
            break;
            
        case 'CANCELED':
        case 'CANCELADO':
            $nuevo_estado_bida = 'cancelado';
            break;
            
        case 'EXCEPTION':
        case 'INCIDENCIA':
            // Mantener estado pero registrar incidencia en el historial
            $comentario = "⚠️ INCIDENCIA reportada por Skydropx: " . ($data['message'] ?? 'Ver panel de Skydropx para detalles');
            break;
    }

    // 4. Si el estado cambia, actualizar BD y notificar
    if ($nuevo_estado_bida && $nuevo_estado_bida !== $estado_anterior) {
        $conn->beginTransaction();
        
        // Actualizar pedido
        $updateStmt = $conn->prepare("UPDATE pedidos SET estado = ?, updated_at = NOW() WHERE id = ?");
        $updateStmt->execute([$nuevo_estado_bida, $pedido_id]);
        
        // Registrar en historial
        $histStmt = $conn->prepare("
            INSERT INTO pedido_estados_historial (id_pedido, estado_anterior, estado_nuevo, comentarios, usuario_cambio) 
            VALUES (?, ?, ?, ?, 'Sistema-Skydropx')
        ");
        $histStmt->execute([$pedido_id, $estado_anterior, $nuevo_estado_bida, $comentario]);
        
        $conn->commit();
        error_log("[SKYDROPX WEBHOOK] ✅ Pedido #{$pedido['numero_pedido']} actualizado a: $nuevo_estado_bida");
        
        // 5. ENVIAR NOTIFICACIÓN AL CLIENTE (solo si cambia a estados clave)
        try {
            $notification_service = new OrderNotificationService($conn);
            $notification_service->sendOrderStatusUpdate($pedido_id, $estado_anterior, $nuevo_estado_bida, $tracking);
        } catch (Exception $e) {
            error_log("[SKYDROPX WEBHOOK] ❌ Error enviando email: " . $e->getMessage());
        }
        
        echo json_encode(['status' => 'success', 'updated_to' => $nuevo_estado_bida]);
    } else {
        // Solo registrar el comentario de la actualización o incidencia si no cambió el estado principal
        $histStmt = $conn->prepare("
            INSERT INTO pedido_estados_historial (id_pedido, estado_anterior, estado_nuevo, comentarios, usuario_cambio) 
            VALUES (?, ?, ?, ?, 'Sistema-Skydropx')
        ");
        $histStmt->execute([$pedido_id, $estado_anterior, $estado_anterior, $comentario]);
        
        echo json_encode(['status' => 'not_changed', 'current_status' => $estado_anterior]);
    }

} catch (Exception $e) {
    if (isset($conn) && $conn->inTransaction()) $conn->rollBack();
    error_log("[SKYDROPX WEBHOOK] ❌ Error procesando: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal Server Error']);
}
