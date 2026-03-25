<?php
// =============================================================
//  ██████╗ ██╗██████╗  █████╗
//  ██╔══██╗██║██╔══██╗██╔══██╗
//  ██████╔╝██║██║  ██║███████║
//  ██╔══██╗██║██║  ██║██╔══██║
//  ██████╔╝██║██████╔╝██║  ██║
//  ╚═════╝ ╚═╝╚═════╝ ╚═╝  ╚═╝
//
//  ARCHIVO DE CONFIGURACIÓN MAESTRA (EJEMPLO)
//  Copia este archivo como 'app.php' y configúralo.
// =============================================================

// INFORMACIÓN DEL NEGOCIO
define('BIDA_NOMBRE',       'Bida');
define('BIDA_SLOGAN',       'Lo mejor para tu tierra');
define('BIDA_EMAIL',        'contacto@ejemplo.mx');
define('BIDA_EMAIL_SOPORTE', 'soporte@ejemplo.mx');
define('BIDA_TELEFONO',     '0000000000');
define('BIDA_DIRECCION',    'Dirección de tu negocio');
define('BIDA_COLONIA',      'Colonia');
define('BIDA_CIUDAD',       'Ciudad');
define('BIDA_ESTADO',       'Estado');
define('BIDA_CP',           '00000');
define('BIDA_PAIS',         'MX');
define('BIDA_RFC',          'XAXX010101000');
define('BIDA_RAZON_SOCIAL', 'NOMBRE DE TU NEGOCIO');
define('BIDA_REGIMEN_FISCAL', '612');

// BASE DE DATOS
define('DB_HOST',    'localhost');
define('DB_NAME',    'nombre_base_datos');
define('DB_USER',    'usuario_bd');
define('DB_PASS',    'tu_contraseña_aqui');
define('DB_CHARSET', 'utf8mb4');

// URL DEL SITIO
define('SITE_URL', 'http://localhost/bida');

// EMAIL / SMTP
define('SMTP_HOST',       'smtp.gmail.com');
define('SMTP_PORT',       587);
define('SMTP_USERNAME',   'tu-email@gmail.com');
define('SMTP_PASSWORD',   'tu-contraseña-de-aplicacion');
define('SMTP_FROM_EMAIL', SMTP_USERNAME);
define('SMTP_FROM_NAME',  BIDA_NOMBRE);
define('SMTP_ENCRYPTION', 'tls');

// STRIPE — PAGOS
define('STRIPE_MODE', 'test'); // 'test' o 'live'

// Claves de prueba (modo TEST)
define('STRIPE_TEST_PUBLIC_KEY',     'pk_test_val');
define('STRIPE_TEST_SECRET_KEY',     'sk_test_val');
define('STRIPE_TEST_WEBHOOK_SECRET', 'whsec_val');

// Claves de producción (modo LIVE)
define('STRIPE_LIVE_PUBLIC_KEY',     'pk_live_val');
define('STRIPE_LIVE_SECRET_KEY',     'sk_live_val');
define('STRIPE_LIVE_WEBHOOK_SECRET', 'whsec_val');

// SKYDROPX — ENVÍOS
define('SKYDROPX_CLIENT_ID',     'TU_CLIENT_ID_AQUI');
define('SKYDROPX_CLIENT_SECRET', 'TU_CLIENT_SECRET_AQUI');

// Dirección de origen (desde donde envías los paquetes)
define('SKYDROPX_ORIGEN', [
    'country_code'     => BIDA_PAIS,
    'postal_code'      => BIDA_CP,
    'area_level1'      => BIDA_ESTADO,
    'area_level2'      => BIDA_COLONIA,
    'area_level3'      => 'Barrio / Fraccionamiento',
    'street1'          => BIDA_DIRECCION,
    'name'             => BIDA_NOMBRE,
    'company'          => BIDA_RAZON_SOCIAL,
    'phone'            => BIDA_TELEFONO,
    'email'            => BIDA_EMAIL,
    'reference'        => 'Referencia',
    'apartment_number' => '0'
]);

// GOOGLE MAPS
define('GOOGLE_MAPS_API_KEY', 'TU_API_KEY_AQUI');
?>
