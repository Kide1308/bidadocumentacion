<?php
// config/stripe_config.php
// Las claves se configuran en: backend/config/app.php
require_once __DIR__ . '/app.php';

// ===================================
// SELECCIÓN AUTOMÁTICA SEGÚN MODO
// Para cambiar de test a live, edita STRIPE_MODE en app.php
// ===================================
// ===================================
// CREDENCIALES TEST MODE (Para pruebas)
// ===================================
$stripe_test_config = [
    'public_key'     => STRIPE_TEST_PUBLIC_KEY,
    'secret_key'     => STRIPE_TEST_SECRET_KEY,
    'webhook_secret' => STRIPE_TEST_WEBHOOK_SECRET
];

// ===================================
// CREDENCIALES LIVE MODE (Para producción)
// ===================================
$stripe_live_config = [
    'public_key'     => STRIPE_LIVE_PUBLIC_KEY,
    'secret_key'     => STRIPE_LIVE_SECRET_KEY,
    'webhook_secret' => STRIPE_LIVE_WEBHOOK_SECRET
];

// ===================================
// SELECCIÓN AUTOMÁTICA DE CONFIGURACIÓN
// ===================================
if (STRIPE_MODE === 'live') {
    $stripe_config = $stripe_live_config;
    define('STRIPE_ENVIRONMENT', 'PRODUCCION');
    define('IS_TEST_MODE', false);
} else {
    $stripe_config = $stripe_test_config;
    define('STRIPE_ENVIRONMENT', 'PRUEBAS');
    define('IS_TEST_MODE', true);
}

// ===================================
// CONFIGURACIÓN GENERAL
// ===================================
$stripe_general_config = [
    'currency' => 'mxn',
    'country' => 'MX',
    'payment_methods' => ['card'],
    'capture_method' => 'automatic',
    'confirmation_method' => 'automatic',
    'setup_future_usage' => 'off_session',
];

$stripe_config = array_merge($stripe_config, $stripe_general_config);

// ===================================
// CONFIGURACIÓN DE EMPRESA
// ===================================
$stripe_business_config = [
    'business_name' => BIDA_NOMBRE,
    'business_url' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]/bida",
    'support_email' => BIDA_EMAIL,
    'support_phone' => BIDA_TELEFONO,
    'statement_descriptor' => 'BIDA',
    'statement_descriptor_suffix' => 'COMPRA',
];

$stripe_config = array_merge($stripe_config, $stripe_business_config);

// ===================================
// CONFIGURACIÓN DE WEBHOOKS
// ===================================
$stripe_webhook_events = [
    'payment_intent.succeeded',
    'payment_intent.payment_failed', 
    'payment_intent.canceled',
    'charge.dispute.created',
    'invoice.payment_succeeded',
    'customer.subscription.created',
    'customer.subscription.updated',
    'customer.subscription.deleted'
];

$stripe_config['webhook_events'] = $stripe_webhook_events;

// ===================================
// RUTAS Y URLs
// ===================================
$base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "/bida";

$stripe_urls = [
    'success_url' => $base_url . '/checkout_confirmacion.php?session_id={CHECKOUT_SESSION_ID}',
    'cancel_url' => $base_url . '/checkout.php?canceled=true',
    'webhook_url' => $base_url . '/api/stripe_webhook.php'
];

$stripe_config = array_merge($stripe_config, $stripe_urls);

// ===================================
// FUNCIÓN PARA OBTENER CONFIGURACIÓN
// ===================================
function getStripeConfig() {
    global $stripe_config;
    return $stripe_config;
}

// ===================================
// FUNCIÓN PARA VALIDAR CONFIGURACIÓN
// ===================================
function validateStripeConfig() {
    global $stripe_config;
    
    $required_keys = ['public_key', 'secret_key', 'currency'];
    $missing_keys = [];
    
    foreach ($required_keys as $key) {
        if (empty($stripe_config[$key])) {
            $missing_keys[] = $key;
        }
    }
    
    if (!empty($missing_keys)) {
        $mode = STRIPE_MODE === 'live' ? 'PRODUCCION' : 'PRUEBAS';
        throw new Exception("Configuracion de Stripe incompleta en modo {$mode}. Faltan: " . implode(', ', $missing_keys));
    }
    
    return true;
}

// ===================================
// FUNCIÓN PARA INICIALIZAR STRIPE
// ===================================
function initializeStripe() {
    $composer_autoload = __DIR__ . '/../vendor/autoload.php';
    
    if (!file_exists($composer_autoload)) {
        throw new Exception('Stripe SDK no encontrado. Ejecuta: composer require stripe/stripe-php');
    }
    
    require_once $composer_autoload;
    
    validateStripeConfig();
    
    $config = getStripeConfig();
    \Stripe\Stripe::setApiKey($config['secret_key']);
    \Stripe\Stripe::setApiVersion('2023-10-16');
    
    logStripeActivity('info', 'Stripe inicializado', [
        'mode' => STRIPE_ENVIRONMENT,
        'currency' => $config['currency']
    ]);
    
    return true;
}

// ===================================
// FUNCIÓN HELPER PARA VERIFICAR MODO
// ===================================
function isTestMode() {
    return IS_TEST_MODE;
}

function isLiveMode() {
    return !IS_TEST_MODE;
}

function getStripeMode() {
    return STRIPE_MODE;
}

// ===================================
// TARJETAS DE PRUEBA STRIPE (Solo para Test Mode)
// ===================================
$stripe_test_cards = [
    'visa_success' => '4242424242424242',
    'visa_declined' => '4000000000000002',
    'mastercard_success' => '5555555555554444',
    'amex_success' => '378282246310005',
    'mexico_visa' => '4000004840000008',
    'insufficient_funds' => '4000000000009995',
    'expired_card' => '4000000000000069',
    'incorrect_cvc' => '4000000000000127',
    'processing_error' => '4000000000000119',
    'disputed_charge' => '4000000000000259'
];

$stripe_config['test_cards'] = $stripe_test_cards;

// ===================================
// LOGGING Y DEBUG
// ===================================
function logStripeActivity($type, $message, $data = null) {
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'environment' => STRIPE_ENVIRONMENT,
        'mode' => STRIPE_MODE,
        'type' => $type,
        'message' => $message,
        'data' => $data
    ];
    
    $log_file = __DIR__ . '/../logs/stripe_' . date('Y-m-d') . '.log';
    
    $log_dir = dirname($log_file);
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    file_put_contents($log_file, json_encode($log_entry, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n", FILE_APPEND | LOCK_EX);
    
    if (IS_TEST_MODE) {
        error_log("Stripe [{$type}] {$message}");
    }
}

// ===================================
// BANNER DE MODO ACTUAL (Solo para CLI)
// ===================================
if (IS_TEST_MODE && php_sapi_name() === 'cli') {
    $banner = "
===============================================================
            STRIPE EN MODO TEST (PRUEBAS)
===============================================================

   - Puedes hacer todos los pagos de prueba que quieras
   - No se haran cargos reales
   - Usa las tarjetas de prueba de Stripe

   TARJETAS DE PRUEBA:
   -> Visa:       4242 4242 4242 4242
   -> Mastercard: 5555 5555 5555 4444
   -> CVV: cualquier 3 digitos
   -> Fecha: cualquier fecha futura

   Para activar pagos reales:
   -> Cambiar linea 11: STRIPE_MODE = 'live'
   -> Configurar credenciales LIVE (lineas 21-25)

===============================================================
    ";
    
    error_log($banner);
}

// Loggear modo de prueba
if (IS_TEST_MODE) {
    logStripeActivity('info', 'Configuracion cargada en modo TEST', [
        'public_key_configured' => !empty($stripe_config['public_key']),
        'secret_key_configured' => !empty($stripe_config['secret_key']),
        'webhook_configured' => !empty($stripe_config['webhook_secret'])
    ]);
}

// ===================================
// ADVERTENCIA SI ESTÁ EN LIVE MODE
// ===================================
if (isLiveMode()) {
    if (empty($stripe_live_config['secret_key'])) {
        throw new Exception('STRIPE EN MODO LIVE PERO SIN CREDENCIALES CONFIGURADAS. Configura las claves LIVE en lineas 21-25 o cambia a modo TEST.');
    }
    
    logStripeActivity('warning', 'Stripe configurado en MODO PRODUCCION (LIVE)', [
        'public_key' => substr($stripe_config['public_key'], 0, 20) . '...',
        'business_name' => $stripe_config['business_name']
    ]);
}

// ===================================
// EXPORTAR CONFIGURACIÓN
// ===================================
return $stripe_config;