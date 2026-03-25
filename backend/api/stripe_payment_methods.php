<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// api/stripe_payment_methods.php - API para gestionar métodos de pago con Stripe
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/stripe_config.php';

header('Content-Type: application/json');

// Verificar que el usuario esté logueado
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'Usuario no autenticado']);
    exit;
}

$database = new Database();
$conn = $database->getConnection();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$response = ['success' => false, 'message' => '', 'data' => null];

try {
    // Inicializar Stripe
    initializeStripe();
    
    switch ($action) {
        case 'create_setup_intent':
            // Crear Setup Intent para guardar método de pago
            $user_id = $_SESSION['usuario_id'];
            
            // Obtener datos del cliente
            $stmt = $conn->prepare("SELECT * FROM clientes WHERE id = ?");
            $stmt->execute([$user_id]);
            $cliente = $stmt->fetch();
            
            if (!$cliente) {
                throw new Exception('Cliente no encontrado');
            }
            
            // Crear o obtener customer de Stripe
            $stripe_customer = createOrGetStripeCustomer($cliente, $conn);
            
            // Crear Setup Intent
            $setup_intent = \Stripe\SetupIntent::create([
                'customer' => $stripe_customer->id,
                'payment_method_types' => ['card'],
                'usage' => 'off_session', // Para pagos futuros sin el cliente presente
                'metadata' => [
                    'user_id' => $user_id,
                    'environment' => STRIPE_MODE,
                    'source' => 'bida_profile'
                ]
            ]);
            
            // Guardar Setup Intent en BD
            $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
            $stmt = $conn->prepare("
                INSERT INTO stripe_setup_intents 
                (user_id, setup_intent_id, client_secret, status, expires_at, metadata) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $user_id,
                $setup_intent->id,
                $setup_intent->client_secret,
                $setup_intent->status,
                $expires_at,
                json_encode(['customer_id' => $stripe_customer->id])
            ]);
            
            // Log de actividad
            logStripePaymentActivity($user_id, 'setup_intent_created', 'setup_intent', $setup_intent->id, 'created', [
                'customer_id' => $stripe_customer->id
            ], $conn);
            
            $response['success'] = true;
            $response['data'] = [
                'client_secret' => $setup_intent->client_secret,
                'setup_intent_id' => $setup_intent->id,
                'customer_id' => $stripe_customer->id
            ];
            break;
            
        case 'confirm_setup_intent':
            // Confirmar Setup Intent y guardar método de pago
            $setup_intent_id = $_POST['setup_intent_id'] ?? '';
            $is_primary = isset($_POST['is_primary']) ? 1 : 0;
            $alias = trim($_POST['alias'] ?? '');
            
            if (empty($setup_intent_id)) {
                throw new Exception('Setup Intent ID requerido');
            }
            
            // Verificar Setup Intent en Stripe
            $setup_intent = \Stripe\SetupIntent::retrieve($setup_intent_id);
            
            if ($setup_intent->status !== 'succeeded') {
                throw new Exception('El método de pago no ha sido validado correctamente');
            }
            
            // Verificar que pertenece al usuario actual
            if ($setup_intent->metadata->user_id != $_SESSION['usuario_id']) {
                throw new Exception('Setup Intent no válido para este usuario');
            }
            
            // Obtener información del Payment Method
            $payment_method = \Stripe\PaymentMethod::retrieve($setup_intent->payment_method);
            $card = $payment_method->card;
            
            // Si es principal, desmarcar otros métodos
            if ($is_primary) {
                $stmt = $conn->prepare("UPDATE metodos_pago SET es_principal = 0 WHERE id_cliente = ?");
                $stmt->execute([$_SESSION['usuario_id']]);
            }
            
            // Guardar método de pago en BD
            $alias = $alias ?: ($card->brand . ' •••• ' . $card->last4);
            
            $stmt = $conn->prepare("
                INSERT INTO metodos_pago 
                (id_cliente, tipo, nombre_tarjeta, ultimos_4_digitos, mes_expiracion, ano_expiracion, 
                 nombre_titular, banco_emisor, stripe_payment_method_id, stripe_customer_id, 
                 stripe_card_fingerprint, stripe_card_brand, card_exp_month, card_exp_year, 
                 verified_with_stripe, setup_intent_id, es_principal, activo) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, 1)
            ");
            
            $stmt->execute([
                $_SESSION['usuario_id'],
                'tarjeta_credito', // Tipo genérico
                ucfirst($card->brand),
                $card->last4,
                sprintf('%02d', $card->exp_month),
                $card->exp_year,
                $alias, // Usar alias como nombre del titular
                $card->brand, // Banco emisor como marca
                $payment_method->id,
                $setup_intent->customer,
                $card->fingerprint,
                $card->brand,
                $card->exp_month,
                $card->exp_year,
                $setup_intent_id,
                $is_primary
            ]);
            
            $method_id = $conn->lastInsertId();
            
            // Actualizar Setup Intent en BD
            $stmt = $conn->prepare("
                UPDATE stripe_setup_intents 
                SET status = ?, payment_method_id = ?, updated_at = NOW() 
                WHERE setup_intent_id = ? AND user_id = ?
            ");
            $stmt->execute(['succeeded', $payment_method->id, $setup_intent_id, $_SESSION['usuario_id']]);
            
            // Log de actividad
            logStripePaymentActivity($_SESSION['usuario_id'], 'payment_method_saved', 'payment_method', $payment_method->id, 'saved', [
                'card_brand' => $card->brand,
                'last4' => $card->last4,
                'is_primary' => $is_primary
            ], $conn);
            
            $response['success'] = true;
            $response['message'] = 'Método de pago guardado exitosamente';
            $response['data'] = [
                'method_id' => $method_id,
                'payment_method_id' => $payment_method->id,
                'card_brand' => $card->brand,
                'last4' => $card->last4,
                'alias' => $alias
            ];
            break;
            
        case 'get_payment_methods':
            // Obtener métodos de pago del usuario
            $stmt = $conn->prepare("
                SELECT 
                    id, tipo, nombre_tarjeta, ultimos_4_digitos, 
                    mes_expiracion, ano_expiracion, nombre_titular, banco_emisor,
                    stripe_payment_method_id, stripe_card_brand, card_exp_month, card_exp_year,
                    verified_with_stripe, es_principal, created_at
                FROM metodos_pago 
                WHERE id_cliente = ? AND activo = 1 
                ORDER BY es_principal DESC, verified_with_stripe DESC, created_at DESC
            ");
            $stmt->execute([$_SESSION['usuario_id']]);
            $methods = $stmt->fetchAll();
            
            $response['success'] = true;
            $response['data'] = $methods;
            break;
            
        case 'delete_payment_method':
            // Eliminar método de pago (tanto local como de Stripe)
            $method_id = intval($_POST['method_id'] ?? 0);
            
            if (!$method_id) {
                throw new Exception('ID del método de pago requerido');
            }
            
            // Obtener información del método
            $stmt = $conn->prepare("
                SELECT * FROM metodos_pago 
                WHERE id = ? AND id_cliente = ? AND activo = 1
            ");
            $stmt->execute([$method_id, $_SESSION['usuario_id']]);
            $method = $stmt->fetch();
            
            if (!$method) {
                throw new Exception('Método de pago no encontrado');
            }
            
            // Si tiene stripe_payment_method_id, eliminarlo de Stripe también
            if ($method['stripe_payment_method_id']) {
                try {
                    $payment_method = \Stripe\PaymentMethod::retrieve($method['stripe_payment_method_id']);
                    $payment_method->detach(); // Separar del customer
                    
                    logStripePaymentActivity($_SESSION['usuario_id'], 'payment_method_detached', 'payment_method', $method['stripe_payment_method_id'], 'detached', null, $conn);
                } catch (Exception $e) {
                    // Log pero no fallar si Stripe da error
                    logStripePaymentActivity($_SESSION['usuario_id'], 'payment_method_detach_failed', 'payment_method', $method['stripe_payment_method_id'], 'error', ['error' => $e->getMessage()], $conn);
                }
            }
            
            // Marcar como inactivo en BD
            $stmt = $conn->prepare("UPDATE metodos_pago SET activo = 0 WHERE id = ? AND id_cliente = ?");
            $stmt->execute([$method_id, $_SESSION['usuario_id']]);
            
            $response['success'] = true;
            $response['message'] = 'Método de pago eliminado exitosamente';
            break;
            
        case 'set_primary':
            // Establecer método como principal
            $method_id = intval($_POST['method_id'] ?? 0);
            
            if (!$method_id) {
                throw new Exception('ID del método de pago requerido');
            }
            
            // Verificar que pertenece al usuario
            $stmt = $conn->prepare("
                SELECT id FROM metodos_pago 
                WHERE id = ? AND id_cliente = ? AND activo = 1
            ");
            $stmt->execute([$method_id, $_SESSION['usuario_id']]);
            
            if (!$stmt->fetch()) {
                throw new Exception('Método de pago no encontrado');
            }
            
            // Actualizar principal
            $conn->beginTransaction();
            
            $stmt = $conn->prepare("UPDATE metodos_pago SET es_principal = 0 WHERE id_cliente = ?");
            $stmt->execute([$_SESSION['usuario_id']]);
            
            $stmt = $conn->prepare("UPDATE metodos_pago SET es_principal = 1 WHERE id = ? AND id_cliente = ?");
            $stmt->execute([$method_id, $_SESSION['usuario_id']]);
            
            $conn->commit();
            
            $response['success'] = true;
            $response['message'] = 'Método principal actualizado';
            break;
            
        case 'validate_setup':
            // Validar configuración de Stripe
            try {
                validateStripeConfig();
                
                // Hacer una llamada simple a la API
                $test = \Stripe\Customer::all(['limit' => 1]);
                
                $response['success'] = true;
                $response['data'] = [
                    'environment' => STRIPE_MODE,
                    'configured' => true
                ];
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
    
    // Log del error
    if (isset($conn)) {
        logStripePaymentActivity($_SESSION['usuario_id'] ?? null, 'error', 'api', $action, 'error', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ], $conn);
    }
    
    error_log("Error en Stripe Payment Methods API: " . $e->getMessage());
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit;

// ===================================
// FUNCIONES AUXILIARES
// ===================================

function createOrGetStripeCustomer($cliente_data, $conn) {
    try {
        // Buscar customer existente en BD
        if (!empty($cliente_data['stripe_customer_id'])) {
            try {
                $customer = \Stripe\Customer::retrieve($cliente_data['stripe_customer_id']);
                if ($customer && !$customer->deleted) {
                    return $customer;
                }
            } catch (Exception $e) {
                // Customer no existe en Stripe, continuar creando uno nuevo
            }
        }
        
        // Buscar por email en Stripe
        $existing_customers = \Stripe\Customer::all([
            'email' => $cliente_data['email'],
            'limit' => 1
        ]);
        
        if (count($existing_customers->data) > 0) {
            $customer = $existing_customers->data[0];
            
            // Actualizar BD con el customer_id
            $stmt = $conn->prepare("UPDATE clientes SET stripe_customer_id = ? WHERE id = ?");
            $stmt->execute([$customer->id, $cliente_data['id']]);
            
            return $customer;
        }
        
        // Crear nuevo customer
        $customer = \Stripe\Customer::create([
            'email' => $cliente_data['email'],
            'name' => $cliente_data['nombre'],
            'phone' => $cliente_data['telefono'] ?? null,
            'description' => "Cliente Bida - ID: {$cliente_data['id']}",
            'metadata' => [
                'user_id' => $cliente_data['id'],
                'source' => 'bida_eco',
                'environment' => STRIPE_MODE
            ]
        ]);
        
        // Actualizar BD con el nuevo customer_id
        $stmt = $conn->prepare("UPDATE clientes SET stripe_customer_id = ? WHERE id = ?");
        $stmt->execute([$customer->id, $cliente_data['id']]);
        
        return $customer;
        
    } catch (Exception $e) {
        error_log("Error creando/obteniendo customer: " . $e->getMessage());
        throw $e;
    }
}

function logStripePaymentActivity($user_id, $action, $object_type, $object_id, $status, $data = null, $conn = null) {
    if (!$conn) return;
    
    try {
        $stmt = $conn->prepare("
            INSERT INTO stripe_payment_logs 
            (user_id, action, stripe_object_type, stripe_object_id, status, response_data, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $user_id,
            $action,
            $object_type,
            $object_id,
            $status,
            $data ? json_encode($data) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (Exception $e) {
        error_log("Error logging Stripe activity: " . $e->getMessage());
    }
}
?>