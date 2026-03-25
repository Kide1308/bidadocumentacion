<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// api/get_public_config.php - Entrega solo las llaves PÚBLICAS necesarias para el frontend
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/stripe_config.php';

$stripe_config = getStripeConfig();

$config = [
    'stripe_public_key' => $stripe_config['public_key'],
    'google_maps_key'   => defined('GOOGLE_MAPS_API_KEY') ? GOOGLE_MAPS_API_KEY : '',
    'bida_name'         => defined('BIDA_NOMBRE') ? BIDA_NOMBRE : 'Bida',
    'bida_support_email'=> defined('BIDA_EMAIL') ? BIDA_EMAIL : ''
];

echo json_encode($config);
exit;
