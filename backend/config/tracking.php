<?php
// config/tracking.php - CONFIGURACIÓN OPTIMIZADA

// =============================================
// CONFIGURACIÓN DE FACEBOOK PIXEL
// =============================================

// 🔥 IMPORTANTE: Reemplaza con tu ID real de Facebook Pixel
// Puedes encontrarlo en: https://business.facebook.com/events_manager
define('FACEBOOK_PIXEL_ID', '123456789012345'); // ⚠️ CAMBIAR POR TU ID REAL

// =============================================
// CONFIGURACIÓN DE GOOGLE ANALYTICS (OPCIONAL)
// =============================================

// Si tienes Google Analytics, reemplaza con tu Measurement ID
// Formato: G-XXXXXXXXXX
define('GA_MEASUREMENT_ID', ''); // Dejar vacío si no usas GA4

// =============================================
// CONFIGURACIÓN DE AMBIENTE
// =============================================

// Cambiar a false en producción para mejor performance
define('DEBUG_MODE', true);

// =============================================
// VALIDACIONES AUTOMÁTICAS
// =============================================

// Verificar formato del Pixel ID
if (defined('FACEBOOK_PIXEL_ID') && FACEBOOK_PIXEL_ID !== '123456789012345') {
    $pixel_id = FACEBOOK_PIXEL_ID;
    
    // Validar formato (debe ser numérico y de longitud correcta)
    if (!preg_match('/^\d{15,16}$/', $pixel_id)) {
        if (DEBUG_MODE) {
            error_log("⚠️ ADVERTENCIA: Facebook Pixel ID parece tener formato incorrecto: " . $pixel_id);
        }
    }
}

// Verificar formato de GA4 si está configurado
if (defined('GA_MEASUREMENT_ID') && GA_MEASUREMENT_ID) {
    if (!preg_match('/^G-[A-Z0-9]{10}$/', GA_MEASUREMENT_ID)) {
        if (DEBUG_MODE) {
            error_log("⚠️ ADVERTENCIA: Google Analytics Measurement ID parece tener formato incorrecto: " . GA_MEASUREMENT_ID);
        }
    }
}

// =============================================
// CONFIGURACIÓN AVANZADA (OPCIONAL)
// =============================================

// Eventos que NO deben ser enviados múltiples veces por sesión
define('SINGLE_SESSION_EVENTS', [
    'CompleteRegistration',
    'Purchase',
    'StartTrial',
    'Subscribe'
]);

// Delay en milisegundos antes de enviar eventos (para asegurar que el pixel esté cargado)
define('TRACKING_DELAY', 1000);

// Intentos máximos para reenviar eventos fallidos
define('MAX_RETRY_ATTEMPTS', 3);

// =============================================
// FUNCIONES DE UTILIDAD
// =============================================

/**
 * Obtener configuración de tracking como array
 */
function getTrackingConfig() {
    return [
        'facebook_pixel_id' => FACEBOOK_PIXEL_ID,
        'ga_measurement_id' => GA_MEASUREMENT_ID,
        'debug_mode' => DEBUG_MODE,
        'tracking_delay' => TRACKING_DELAY,
        'max_retry_attempts' => MAX_RETRY_ATTEMPTS
    ];
}

/**
 * Verificar si el tracking está correctamente configurado
 */
function isTrackingConfigured() {
    return defined('FACEBOOK_PIXEL_ID') && 
           FACEBOOK_PIXEL_ID !== '123456789012345' && 
           !empty(FACEBOOK_PIXEL_ID);
}

/**
 * Logs para debugging
 */
if (DEBUG_MODE) {
    error_log("📊 Configuración de tracking cargada:");
    error_log("   - Facebook Pixel ID: " . (FACEBOOK_PIXEL_ID === '123456789012345' ? '⚠️ NO CONFIGURADO' : '✅ Configurado'));
    error_log("   - Google Analytics: " . (empty(GA_MEASUREMENT_ID) ? '❌ No configurado' : '✅ Configurado'));
    error_log("   - Debug Mode: " . (DEBUG_MODE ? '✅ Activado' : '❌ Desactivado'));
}

?>