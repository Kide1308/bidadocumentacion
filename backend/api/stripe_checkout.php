<?php
// api/stripe_checkout.php - API integrada con Stripe para pagos reales + NOTIFICACIONES + MÉTODOS GUARDADOS + VARIANTES
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/stripe_config.php';
require_once __DIR__ . '/../config/notifications.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Permitir invitados en get_public_key, create_payment_intent, confirm_payment
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$is_public_action = in_array($action, ['get_public_key', 'create_payment_intent', 'confirm_payment']);

if (!isset($_SESSION['usuario_id']) && !$is_public_action) {
    echo json_encode(['success' => false, 'message' => 'Usuario no autenticado']);
    exit;
}

$database = new Database();
$conn = $database->getConnection();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$response = ['success' => false, 'message' => '', 'data' => null];

try {
    initializeStripe();
    $stripe_config = getStripeConfig();
    
    switch ($action) {
        case 'create_payment_intent':
            $amount = floatval($_POST['amount'] ?? 0);
            $currency = $_POST['currency'] ?? 'mxn';
            $order_data = json_decode($_POST['order_data'] ?? '{}', true);
            $payment_method_id = $_POST['payment_method_id'] ?? null;
            $address_id = intval($_POST['address_id'] ?? 0);
            $coupon_code = trim($_POST['coupon_code'] ?? '');
            
            if ($amount <= 0) {
                throw new Exception('Monto inválido');
            }
            
            error_log("Stripe Create Payment Intent - Amount: $amount, Order Data: " . print_r($order_data, true));
            
            $amount_cents = intval($amount * 100);
            
            $usuario_id = $_SESSION['usuario_id'] ?? null;
            $cliente = null;
            $customer_id = null;
            $cliente_nombre = 'Invitado';
            $cliente_email = $_POST['email'] ?? 'invitado@bida.mx';

            if ($usuario_id) {
                $stmt = $conn->prepare("SELECT * FROM clientes WHERE id = ?");
                $stmt->execute([$usuario_id]);
                $cliente = $stmt->fetch();
                if ($cliente) {
                    $stripe_customer = createOrGetStripeCustomer($cliente);
                    $customer_id = $stripe_customer->id;
                    $cliente_nombre = $cliente['nombre'];
                    $cliente_email = $cliente['email'];
                }
            }
            
            $metadata = [
                'user_id' => $usuario_id ? strval($usuario_id) : 'guest',
                'session_id' => session_id(),
                'user_email' => $cliente_email,
                'environment' => STRIPE_MODE,
                'order_type' => 'ecommerce',
                'source' => 'bida_eco',
                'has_combos' => isset($order_data['has_combos']) ? ($order_data['has_combos'] ? 'yes' : 'no') : 'no',
                'combo_count' => isset($order_data['combo_count']) ? strval($order_data['combo_count']) : '0',
                'address_id' => strval($address_id),
                'coupon_code' => $coupon_code
            ];
            
            if (!empty($order_data)) {
                $metadata['order_items'] = substr(json_encode($order_data), 0, 500);
            }
            
            $payment_intent_data = [
                'amount' => $amount_cents,
                'currency' => $currency,
                'metadata' => $metadata,
                'description' => "Compra en Bida - Usuario: {$cliente_nombre}",
                'statement_descriptor_suffix' => 'BIDA',
                'capture_method' => 'automatic'
            ];
            
            if ($customer_id) {
                $payment_intent_data['customer'] = $customer_id;
            }
            
            if ($payment_method_id) {
                $stmt = $conn->prepare("
                    SELECT stripe_payment_method_id, stripe_customer_id 
                    FROM metodos_pago 
                    WHERE id_cliente = ? AND stripe_payment_method_id = ? AND activo = 1 AND verified_with_stripe = 1
                ");
                $stmt->execute([$_SESSION['usuario_id'], $payment_method_id]);
                $saved_method = $stmt->fetch();
                
                if (!$saved_method) {
                    throw new Exception('Método de pago no válido o no pertenece al usuario');
                }
                
                if ($saved_method['stripe_customer_id'] !== $stripe_customer->id) {
                    throw new Exception('El método de pago no pertenece al customer correcto');
                }
                
                $payment_intent_data['payment_method'] = $payment_method_id;
                $payment_intent_data['confirmation_method'] = 'automatic';
                $payment_intent_data['confirm'] = false;
                $payment_intent_data['setup_future_usage'] = null;
                
                $metadata['using_saved_method'] = 'yes';
                $metadata['saved_method_id'] = $payment_method_id;
                
            } else {
                $payment_intent_data['payment_method_types'] = ['card'];
                $payment_intent_data['setup_future_usage'] = 'off_session';
                $metadata['using_saved_method'] = 'no';
            }
            
            $payment_intent_data['metadata'] = $metadata;
            
            $payment_intent = \Stripe\PaymentIntent::create($payment_intent_data);
            
            logStripeActivity('success', 'Payment Intent creado', [
                'payment_intent_id' => $payment_intent->id,
                'amount' => $amount,
                'customer_id' => $customer_id,
                'user_id' => $usuario_id,
                'using_saved_method' => !empty($payment_method_id),
                'payment_method_id' => $payment_method_id,
                'has_combos' => $metadata['has_combos']
            ]);
            
            $response['success'] = true;
            $response['data'] = [
                'client_secret' => $payment_intent->client_secret,
                'payment_intent_id' => $payment_intent->id,
                'amount' => $amount,
                'currency' => $currency,
                'customer_id' => $customer_id,
                'environment' => STRIPE_MODE,
                'using_saved_method' => !empty($payment_method_id)
            ];
            break;
            
        case 'confirm_payment':
    $payment_intent_id = $_POST['payment_intent_id'] ?? '';
    $address_id = intval($_POST['address_id'] ?? 0);
    $order_notes = trim($_POST['order_notes'] ?? '');
    $totals = json_decode($_POST['totals'] ?? '{}', true);
    $save_payment_method = ($_POST['save_payment_method'] ?? '0') === '1';
    $used_saved_method = ($_POST['used_saved_method'] ?? '0') === '1';
    
    // ✅ NUEVO: Recibir items_data del frontend (ya tiene variantes)
    $items_data = json_decode($_POST['items_data'] ?? '[]', true);
    
    $selected_rate_id = $_POST['selected_rate_id'] ?? null;
    $selected_carrier = $_POST['selected_carrier'] ?? null;
    $selected_shipping_cost = floatval($_POST['selected_shipping_cost'] ?? 0);
    
    error_log("🔵 Confirming payment - PI: $payment_intent_id | Items recibidos: " . count($items_data));
    
    if (empty($payment_intent_id)) {
        throw new Exception('Payment Intent ID requerido');
    }
    
    if (!$address_id) {
        throw new Exception('Dirección de envío requerida');
    }
    
    if (!$selected_rate_id) {
        $selected_rate_id = 'manual_rate';
        error_log("⚠️ No se especificó un método de envío válido. Usando 'manual_rate'.");
    }
    
    $payment_intent = \Stripe\PaymentIntent::retrieve($payment_intent_id);
    
    if ($payment_intent->status !== 'succeeded') {
        throw new Exception('El pago no ha sido confirmado por Stripe');
    }
    
    if ($payment_intent->metadata->user_id !== 'guest' && $payment_intent->metadata->user_id != $_SESSION['usuario_id']) {
        throw new Exception('Payment Intent no válido para este usuario');
    }
    
    $payment_method = \Stripe\PaymentMethod::retrieve($payment_intent->payment_method);
    $card_info = $payment_method->card;
    
    $new_method_id = null;
    if (!$used_saved_method && $save_payment_method && isset($_SESSION['usuario_id'])) {
        try {
            $stmt = $conn->prepare("
                INSERT INTO metodos_pago 
                (id_cliente, tipo, nombre_tarjeta, ultimos_4_digitos, mes_expiracion, ano_expiracion, 
                 nombre_titular, banco_emisor, stripe_payment_method_id, stripe_customer_id, 
                 stripe_card_fingerprint, stripe_card_brand, card_exp_month, card_exp_year, 
                 verified_with_stripe, es_principal, activo) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0, 1)
            ");
            
            $stmt->execute([
                $_SESSION['usuario_id'],
                'tarjeta_credito',
                ucfirst($card_info->brand),
                $card_info->last4,
                sprintf('%02d', $card_info->exp_month),
                $card_info->exp_year,
                'Nueva tarjeta guardada',
                ucfirst($card_info->brand),
                $payment_method->id,
                $payment_intent->customer,
                $card_info->fingerprint,
                $card_info->brand,
                $card_info->exp_month,
                $card_info->exp_year
            ]);
            
            $new_method_id = $conn->lastInsertId();
            
            logStripeActivity('success', 'Método de pago guardado durante checkout', [
                'payment_method_id' => $payment_method->id,
                'method_db_id' => $new_method_id
            ]);
            
        } catch (Exception $e) {
            logStripeActivity('warning', 'Error guardando método durante checkout', [
                'error' => $e->getMessage(),
                'payment_method_id' => $payment_method->id
            ]);
        }
    }
    
    if ($address_id > 1) {
        $stmt = $conn->prepare("
            SELECT * FROM direcciones_envio 
            WHERE id = ? AND id_cliente = ? AND activo = 1
        ");
        $stmt->execute([$address_id, $_SESSION['usuario_id']]);
        $direccion = $stmt->fetch();
    } else {
        // ✅ DIRECCIÓN MANUAL DESDE EL FORMULARIO (Checkout simplificado)
        $cliente_nombre = $_POST['name'] ?? 'Invitado';
        $cliente_telefono = $_POST['phone'] ?? '';
        $cliente_email = $_POST['email'] ?? 'invitado@bida.mx';
        
        $direccion_manual = [
            'nombre' => $cliente_nombre,
            'street' => $_POST['street'] ?? '',
            'colonia' => $_POST['colonia'] ?? '',
            'city' => $_POST['city'] ?? '',
            'state' => $_POST['state'] ?? 'Ciudad de México',
            'postal_code' => $_POST['postal_code'] ?? '',
            'phone' => $cliente_telefono,
            'email' => $cliente_email
        ];
        
        // La insertamos dentro de la transacción más adelante
        $direccion = [
            'id' => 0, // Temporal
            'manual_data' => $direccion_manual
        ];
        error_log("🏠 Preparada dirección manual del pedido.");
    }
    
    if (!$direccion && $address_id > 1) {
        throw new Exception('Dirección no válida');
    }
    
    // ✅ MODIFICADO: Usar items_data del frontend SI existe, sino consultar con variante_data
    $carrito_items = [];
    
    if (!empty($items_data)) {
        error_log("✅ Usando items_data del frontend (con variantes)");
        $carrito_items = $items_data;
        
    } else {
        error_log("⚠️ Fallback: Consultando carrito desde BD");
        
        // Consulta limpia a carrito (sin variantes)
        $stmt = $conn->prepare("
            SELECT 
                c.cantidad,
                c.es_mayoreo,
                'producto' as tipo_item,
                p.id as producto_id,
                p.nombre,
                p.descripcion,
                CASE 
                    WHEN c.precio_unitario IS NOT NULL THEN c.precio_unitario
                    ELSE p.precio
                END as precio,
                p.cantidad_etiquetas,
                p.clave_producto
            FROM carrito_compras c
            INNER JOIN productos p ON c.id_producto = p.id
            WHERE (c.id_cliente = ? OR (c.id_cliente IS NULL AND c.session_id = ?)) AND p.activo = 1
        ");
        $stmt->execute([$_SESSION['usuario_id'] ?? null, session_id()]);
        $carrito_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    }
    
    error_log("🛒 Items a procesar: " . count($carrito_items));
    
    if (empty($carrito_items)) {
        throw new Exception('El carrito está vacío');
    }
    
    // Verificar stock
    foreach ($carrito_items as $item) {
        $stock_key = isset($item['stock_disponible']) ? 'stock_disponible' : 'cantidad_etiquetas';
        $stock = $item[$stock_key] ?? 0;
        
        if ($item['cantidad'] > $stock) {
            throw new Exception("Stock insuficiente para: " . $item['nombre']);
        }
    }
    
    $metodo_pago_texto = "Stripe {$card_info->brand} ••••{$card_info->last4}";
    if ($used_saved_method) {
        $metodo_pago_texto .= " (Método guardado)";
    }
    
    // ✅ FIX: Consulta compatible con MySQL (sin LIMIT en subconsulta IN)
    $stmt = $conn->prepare("
        SELECT * FROM skydropx_quotations 
        WHERE (cliente_id = ? OR session_id = ?)
        AND expires_at > NOW()
        ORDER BY created_at DESC
        LIMIT 1
    ");
    $stmt->execute([$_SESSION['usuario_id'], session_id()]);
    $cotizacion_valida = $stmt->fetch();
    
    if (!$cotizacion_valida) {
        error_log("⚠️ No hay cotización válida para rate_id: $selected_rate_id");
        logStripeActivity('warning', 'Procesando pedido sin cotización válida en BD', [
            'rate_id' => $selected_rate_id,
            'user_id' => $_SESSION['usuario_id']
        ]);
    }
    
    $conn->beginTransaction();
    
    try {
        // Si es dirección manual, insertarla primero
        if ($address_id <= 1 && isset($direccion['manual_data'])) {
            $m = $direccion['manual_data'];
            $stmt_addr = $conn->prepare("
                INSERT INTO direcciones_envio 
                (id_cliente, nombre_destinatario, calle_numero, colonia, ciudad, estado_mex, codigo_postal, telefono_contacto, email_contacto, referencias)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt_addr->execute([
                $_SESSION['usuario_id'] ?? null,
                $m['nombre'],
                $m['street'],
                $m['colonia'],
                $m['city'],
                $m['state'],
                $m['postal_code'],
                $m['phone'],
                $m['email'],
                'Pedido vía Checkout Manual'
            ]);
            $address_id = $conn->lastInsertId();
            error_log("✅ Nueva dirección manual guardada ID: $address_id");
        }

        $stmt = $conn->prepare("
            INSERT INTO pedidos (
                id_cliente, email_contacto, id_direccion_envio, id_metodo_pago,
                subtotal, impuestos, costo_envio, descuentos, total,
                metodo_pago_usado, referencia_pago, notas_cliente,
                paqueteria, skydropx_rate_id, skydropx_carrier_name, skydropx_service_name,
                skydropx_shipping_cost,
                estado, created_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'confirmado', NOW())
        ");
        
        $stmt->execute([
            $_SESSION['usuario_id'] ?? null,
            trim($_POST['email'] ?? $direccion['manual_data']['email'] ?? ''),
            $address_id,
            $new_method_id,
            $totals['subtotal'] ?? 0,
            $totals['tax'] ?? 0,
            $totals['shipping'] ?? 0,
            $totals['discount'] ?? 0,
            $totals['total'] ?? 0,
            $metodo_pago_texto,
            $payment_intent_id,
            $order_notes,
            $selected_carrier,
            $selected_rate_id,
            $selected_carrier,
            $cotizacion_valida['mejor_tarifa_service'] ?? 'Servicio estándar',
            $selected_shipping_cost
        ]);
        
        $pedido_id = $conn->lastInsertId();
        
        $stmt = $conn->prepare("SELECT numero_pedido FROM pedidos WHERE id = ?");
        $stmt->execute([$pedido_id]);
        $numero_pedido = $stmt->fetchColumn();
        
        error_log("📦 Pedido creado: ID $pedido_id, Número: $numero_pedido");
        
        // Inserción simple de detalles de pedido
        $stmt_detalle = $conn->prepare("
            INSERT INTO pedido_detalles (
                id_pedido, id_producto, nombre_producto, descripcion_producto,
                cantidad, precio_unitario, subtotal
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        
        foreach ($carrito_items as $item) {
            $subtotal_item = $item['precio'] * $item['cantidad'];
            
            $stmt_detalle->execute([
                $pedido_id,
                $item['producto_id'] ?? null,
                $item['nombre'],
                substr($item['descripcion'] ?? $item['nombre'], 0, 100),
                $item['cantidad'],
                $item['precio'],
                $subtotal_item
            ]);
            
            error_log("✅ Detalle guardado - {$item['nombre']}");
            
            // Reducir stock del producto base
            $stmt_stock = $conn->prepare("
                UPDATE productos 
                SET cantidad_etiquetas = cantidad_etiquetas - ? 
                WHERE id = ?
            ");
            $stmt_stock->execute([$item['cantidad'], $item['producto_id']]);
        }
        
        // Limpiar carrito
        $stmt = $conn->prepare("DELETE FROM carrito_compras WHERE (id_cliente = ? OR (id_cliente IS NULL AND session_id = ?))");
        $stmt->execute([$_SESSION['usuario_id'] ?? null, session_id()]);
        
        // Registrar historial
        $stmt = $conn->prepare("
            INSERT INTO pedido_estados_historial (
                id_pedido, estado_anterior, estado_nuevo, 
                comentarios, usuario_cambio
            ) VALUES (?, NULL, 'confirmado', ?, 'Sistema-Stripe')
        ");
        
        $historial_comentario = 'Pedido creado y pagado con Stripe';
        if ($used_saved_method) {
            $historial_comentario .= ' (método guardado)';
        }
        if ($save_payment_method && $new_method_id) {
            $historial_comentario .= ' - Método guardado para futuras compras';
        }
        $historial_comentario .= ' - ' . count($carrito_items) . ' artículos procesados de manera directa';
        
        $stmt->execute([$pedido_id, $historial_comentario]);
        
        // Actualizar Payment Intent
        \Stripe\PaymentIntent::update($payment_intent_id, [
            'metadata' => array_merge($payment_intent->metadata->toArray(), [
                'order_id' => $pedido_id,
                'order_number' => $numero_pedido,
                'order_status' => 'confirmed',
                'method_saved' => $save_payment_method && $new_method_id ? 'yes' : 'no',
                'items_processed' => count($carrito_items)
            ])
        ]);
        
        // ✅ CONFIRMAR TRANSACCIÓN
        $conn->commit();
        error_log("✅ Transacción BD completada exitosamente para pedido $pedido_id");
        
        // Enviar notificación
        try {
            $notification_service = new OrderNotificationService($conn);
            $notification_sent = $notification_service->sendOrderConfirmation($pedido_id);
            
            if ($notification_sent) {
                logStripeActivity('success', 'Email de confirmación enviado', [
                    'order_id' => $pedido_id,
                    'numero_pedido' => $numero_pedido
                ]);
            }
        } catch (Exception $e) {
            logStripeActivity('error', 'Error en notificación automática', [
                'order_id' => $pedido_id,
                'error' => $e->getMessage()
            ]);
        }
        
        // Generar guía Skydropx
        $shipping_result = [
            'label_generated' => false,
            'tracking_number' => null,
            'label_url' => null,
            'carrier' => $selected_carrier,
            'error' => null
        ];
        
        if (!empty($selected_rate_id)) {
            try {
                error_log("🚀 Iniciando generación de guía Skydropx para pedido #$pedido_id");
                
                require_once __DIR__ . '/skydropx_functions.php';
                
                $guia_result = generarGuiaEnvio($conn, $pedido_id, $selected_rate_id);
                
                if ($guia_result['success'] && isset($guia_result['data'])) {
                    $shipping_result['label_generated'] = true;
                    $shipping_result['tracking_number'] = $guia_result['data']['tracking_number'] ?? null;
                    $shipping_result['label_url'] = $guia_result['data']['label_url'] ?? null;
                    $shipping_result['tracking_url'] = $guia_result['data']['tracking_url'] ?? null;
                    $shipping_result['carrier'] = $guia_result['data']['carrier'] ?? $selected_carrier;
                    $shipping_result['service'] = $guia_result['data']['service'] ?? null;
                    
                    error_log("✅ Guía Skydropx generada: " . ($shipping_result['tracking_number'] ?? 'N/A'));
                    
                    logStripeActivity('success', 'Guía Skydropx generada automáticamente', [
                        'order_id' => $pedido_id,
                        'tracking' => $shipping_result['tracking_number'],
                        'carrier' => $shipping_result['carrier']
                    ]);
                } else {
                    $shipping_result['error'] = $guia_result['message'] ?? 'Error desconocido al generar guía';
                    
                    error_log("❌ Error generando guía Skydropx: " . $shipping_result['error']);
                    
                    logStripeActivity('warning', 'No se pudo generar guía Skydropx', [
                        'order_id' => $pedido_id,
                        'rate_id' => $selected_rate_id,
                        'error' => $shipping_result['error']
                    ]);
                }
                
            } catch (Exception $e) {
                $shipping_result['error'] = $e->getMessage();
                
                error_log("❌ Excepción generando guía Skydropx: " . $e->getMessage());
                
                logStripeActivity('error', 'Excepción al generar guía Skydropx', [
                    'order_id' => $pedido_id,
                    'error' => $e->getMessage()
                ]);
            }
        }
        // Log
        logStripeActivity('success', 'Pedido creado exitosamente con Stripe', [
            'order_id' => $pedido_id,
            'numero_pedido' => $numero_pedido,
            'amount' => $totals['total'] ?? 0,
            'items_processed' => count($carrito_items)
        ]);
        
        $response['success'] = true;
        $response['message'] = 'Pedido creado exitosamente';
        $response['data'] = [
            'order_id' => $pedido_id,
            'numero_pedido' => $numero_pedido,
            'payment_intent_id' => $payment_intent_id,
            'total' => $totals['total'] ?? 0,
            'status' => 'confirmado',
            'method_saved' => $save_payment_method && $new_method_id,
            'new_method_id' => $new_method_id,
            'items_processed' => count($carrito_items),
            'shipping' => $shipping_result,
            'label_generated' => $shipping_result['label_generated'],
            'shipping_error' => $shipping_result['error']
        ];
        
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollback();
            error_log("🔴 Rollback ejecutado por error: " . $e->getMessage());
        }
        
        try {
            // Recuperar el estado actual del Payment Intent
            $pi = \Stripe\PaymentIntent::retrieve($payment_intent_id);
            
            if ($pi->status === 'succeeded') {
                // Si el pago ya se cobró, tenemos que REEMBOLSARLO
                \Stripe\Refund::create([
                    'payment_intent' => $payment_intent_id,
                    'reason' => 'requested_by_customer', // O 'fraudulent' o 'duplicate'
                    'metadata' => [
                        'error_original' => substr($e->getMessage(), 0, 100),
                        'auto_refund' => 'yes',
                        'reason_tecnica' => 'Fallo en registro de pedido post-cobro (Race Condition/DB Error)'
                    ]
                ]);
                
                logStripeActivity('warning', 'REEMBOLSO AUTOMÁTICO EJECUTADO', [
                    'payment_intent_id' => $payment_intent_id,
                    'motivo' => 'Pedido no pudo registrarse en BD tras cobro exitoso',
                    'error_db' => $e->getMessage()
                ]);
            } else {
                // Si aún no se cobra (está en requires_capture o similar), lo cancelamos
                \Stripe\PaymentIntent::cancel($payment_intent_id);
                logStripeActivity('info', 'Payment Intent cancelado por error en pedido (No cobrado)', [
                    'payment_intent_id' => $payment_intent_id,
                    'error' => $e->getMessage()
                ]);
            }
        } catch (Exception $stripe_error) {
            logStripeActivity('error', 'Error crítico en mitigación de fallo de pago', [
                'payment_intent_id' => $payment_intent_id,
                'error_stripe' => $stripe_error->getMessage(),
                'error_original' => $e->getMessage()
            ]);
            error_log("🚨 ERROR CRÍTICO: No se pudo reembolsar ni cancelar el pago $payment_intent_id. El cliente podría tener un cobro huérfano.");
        }
        
        throw $e;
    }
    
    break;
            
        case 'get_public_key':
            $response['success'] = true;
            $response['data'] = [
                'public_key' => $stripe_config['public_key'],
                'environment' => STRIPE_MODE,
                'currency' => $stripe_config['currency']
            ];
            break;
            
        case 'validate_setup':
            try {
                validateStripeConfig();
                
                $test_customer = \Stripe\Customer::all(['limit' => 1]);
                
                $response['success'] = true;
                $response['message'] = 'Stripe configurado correctamente';
                $response['data'] = [
                    'environment' => STRIPE_MODE,
                    'currency' => $stripe_config['currency'],
                    'api_working' => true
                ];
                
                logStripeActivity('success', 'Configuración Stripe validada');
                
            } catch (Exception $e) {
                throw new Exception('Error de configuración Stripe: ' . $e->getMessage());
            }
            break;
            
        default:
            throw new Exception('Acción no válida: ' . $action);
    }
    
} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
    
    logStripeActivity('error', 'Error en API Stripe', [
        'action' => $action,
        'error' => $e->getMessage(),
        'user_id' => $_SESSION['usuario_id'] ?? null,
        'trace' => $e->getTraceAsString()
    ]);
    
    error_log("Error en Stripe Checkout API: " . $e->getMessage() . "\nTrace: " . $e->getTraceAsString());
    
    if ($conn && $conn->inTransaction()) {
        $conn->rollback();
    }
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit;

// ===================================
// FUNCIONES AUXILIARES
// ===================================

function createOrGetStripeCustomer($cliente_data) {
    global $conn;
    
    try {
        if (!empty($cliente_data['stripe_customer_id'])) {
            try {
                $customer = \Stripe\Customer::retrieve($cliente_data['stripe_customer_id']);
                
                $updated_customer = \Stripe\Customer::update($customer->id, [
                    'name' => $cliente_data['nombre'],
                    'phone' => $cliente_data['telefono'] ?? null,
                    'metadata' => [
                        'user_id' => $cliente_data['id'],
                        'updated_at' => date('Y-m-d H:i:s')
                    ]
                ]);
                
                return $updated_customer;
                
            } catch (\Stripe\Exception\InvalidRequestException $e) {
                logStripeActivity('warning', 'Customer ID en BD no existe en Stripe, creando nuevo', [
                    'stored_customer_id' => $cliente_data['stripe_customer_id'],
                    'user_id' => $cliente_data['id']
                ]);
            }
        }
        
        $existing_customers = \Stripe\Customer::all([
            'email' => $cliente_data['email'],
            'limit' => 1
        ]);
        
        if (count($existing_customers->data) > 0) {
            $customer = $existing_customers->data[0];
            
            $updated_customer = \Stripe\Customer::update($customer->id, [
                'name' => $cliente_data['nombre'],
                'phone' => $cliente_data['telefono'] ?? null,
                'metadata' => [
                    'user_id' => $cliente_data['id'],
                    'updated_at' => date('Y-m-d H:i:s')
                ]
            ]);
            
            $stmt = $conn->prepare("UPDATE clientes SET stripe_customer_id = ? WHERE id = ?");
            $stmt->execute([$customer->id, $cliente_data['id']]);
            
            return $updated_customer;
        }
        
        $new_customer = \Stripe\Customer::create([
            'email' => $cliente_data['email'],
            'name' => $cliente_data['nombre'],
            'phone' => $cliente_data['telefono'] ?? null,
            'description' => "Cliente de Bida - ID: {$cliente_data['id']}",
            'metadata' => [
                'user_id' => $cliente_data['id'],
                'source' => 'bida_eco',
                'created_at' => date('Y-m-d H:i:s')
            ]
        ]);
        
        $stmt = $conn->prepare("UPDATE clientes SET stripe_customer_id = ? WHERE id = ?");
        $stmt->execute([$new_customer->id, $cliente_data['id']]);
        
        logStripeActivity('success', 'Nuevo customer creado en Stripe', [
            'stripe_customer_id' => $new_customer->id,
            'user_id' => $cliente_data['id'],
            'email' => $cliente_data['email']
        ]);
        
        return $new_customer;
        
    } catch (Exception $e) {
        logStripeActivity('error', 'Error creando/obteniendo customer', [
            'error' => $e->getMessage(),
            'user_id' => $cliente_data['id']
        ]);
        throw $e;
    }
}

function formatStripeAmount($amount, $currency = 'mxn') {
    $zero_decimal_currencies = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];
    
    if (in_array(strtolower($currency), $zero_decimal_currencies)) {
        return intval($amount);
    }
    
    return intval($amount * 100);
}

function parseStripeAmount($amount_cents, $currency = 'mxn') {
    $zero_decimal_currencies = ['bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'];
    
    if (in_array(strtolower($currency), $zero_decimal_currencies)) {
        return floatval($amount_cents);
    }
    
    return floatval($amount_cents / 100);
}
?>