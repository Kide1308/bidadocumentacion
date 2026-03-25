<?php
// includes/tracking_pixels.php - VERSIÓN OPTIMIZADA Y CORREGIDA
require_once __DIR__ . '/../config/tracking.php';

// Verificar que el ID del pixel esté configurado
if (!defined('FACEBOOK_PIXEL_ID') || empty(FACEBOOK_PIXEL_ID) || FACEBOOK_PIXEL_ID === '123456789012345') {
    if (DEBUG_MODE) {
        echo "<!-- ADVERTENCIA: Facebook Pixel ID no configurado correctamente -->\n";
    }
    return;
}
?>

<!-- Meta Pixel (Facebook/Instagram) - VERSIÓN OPTIMIZADA -->
<script>
// Configuración global del pixel
window.FB_PIXEL_CONFIG = {
    pixelId: '<?= FACEBOOK_PIXEL_ID ?>',
    debug: <?= DEBUG_MODE ? 'true' : 'false' ?>,
    loaded: false,
    queue: []
};

// Cargar Facebook Pixel de forma asíncrona y segura
!function(f,b,e,v,n,t,s) {
    if(f.fbq) return;
    
    n = f.fbq = function() {
        n.callMethod ? n.callMethod.apply(n,arguments) : n.queue.push(arguments)
    };
    
    if(!f._fbq) f._fbq = n;
    n.push = n;
    n.loaded = !0;
    n.version = '2.0';
    n.queue = [];
    
    t = b.createElement(e);
    t.async = !0;
    t.src = v;
    t.onload = function() {
        window.FB_PIXEL_CONFIG.loaded = true;
        if (window.FB_PIXEL_CONFIG.debug) {
            console.log('✅ Facebook Pixel cargado exitosamente');
        }
        // Procesar eventos en cola
        window.FB_PIXEL_CONFIG.queue.forEach(function(eventData) {
            window.trackEvent(eventData.event, eventData.params);
        });
        window.FB_PIXEL_CONFIG.queue = [];
    };
    t.onerror = function() {
        console.error('❌ Error cargando Facebook Pixel');
    };
    
    s = b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s);
}(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');

// Inicializar pixel
try {
    fbq('init', '<?= FACEBOOK_PIXEL_ID ?>');
    fbq('track', 'PageView');
    
    if (window.FB_PIXEL_CONFIG.debug) {
        console.log('🎯 Facebook Pixel inicializado:', '<?= FACEBOOK_PIXEL_ID ?>');
        console.log('📄 PageView enviado automáticamente');
    }
} catch (error) {
    console.error('Error inicializando Facebook Pixel:', error);
}

// Función mejorada para tracking seguro con validación
window.trackEvent = function(eventName, parameters = {}) {
    // Validar parámetros
    if (!eventName || typeof eventName !== 'string') {
        console.error('Nombre de evento inválido:', eventName);
        return false;
    }
    
    // Si el pixel no está cargado, agregar a cola
    if (!window.FB_PIXEL_CONFIG.loaded && typeof fbq === 'undefined') {
        if (window.FB_PIXEL_CONFIG.debug) {
            console.log('📋 Pixel no cargado, agregando a cola:', eventName, parameters);
        }
        window.FB_PIXEL_CONFIG.queue.push({ event: eventName, params: parameters });
        return true;
    }
    
    try {
        if (typeof fbq !== 'undefined') {
            // Validar y limpiar parámetros
            const cleanParams = cleanTrackingParams(parameters);
            
            if (window.FB_PIXEL_CONFIG.debug) {
                console.log('📤 Enviando evento FB Pixel:', eventName, cleanParams);
            }
            
            fbq('track', eventName, cleanParams);
            return true;
        } else {
            if (window.FB_PIXEL_CONFIG.debug) {
                console.warn('⚠️ Facebook Pixel no disponible');
            }
            return false;
        }
    } catch (error) {
        console.error('❌ Error enviando evento FB Pixel:', error);
        return false;
    }
};

// Función para evitar eventos duplicados MEJORADA
window.trackEventOnce = function(eventName, parameters = {}, identifier = null) {
    if (!eventName) {
        console.error('Nombre de evento requerido para trackEventOnce');
        return false;
    }
    
    // Crear identificador único
    const eventKey = identifier || generateEventKey(eventName, parameters);
    
    // Inicializar storage si no existe
    if (!window.trackedEvents) {
        window.trackedEvents = new Set();
    }
    
    // Verificar si ya fue enviado
    if (window.trackedEvents.has(eventKey)) {
        if (window.FB_PIXEL_CONFIG.debug) {
            console.log('🔄 Evento ya enviado (evitando duplicado):', eventName, eventKey);
        }
        return false;
    }
    
    // Enviar evento
    const result = window.trackEvent(eventName, parameters);
    
    if (result) {
        window.trackedEvents.add(eventKey);
        if (window.FB_PIXEL_CONFIG.debug) {
            console.log('✅ Evento enviado y marcado como procesado:', eventName, eventKey);
        }
    }
    
    return result;
};

// Función para limpiar parámetros de tracking
function cleanTrackingParams(params) {
    const cleanParams = {};
    
    for (const [key, value] of Object.entries(params)) {
        if (value !== null && value !== undefined && value !== '') {
            // Limpiar valores numéricos
            if (key === 'value' || key.includes('price')) {
                cleanParams[key] = parseFloat(value) || 0;
            }
            // Limpiar arrays
            else if (Array.isArray(value)) {
                cleanParams[key] = value.filter(item => item !== null && item !== undefined);
            }
            // Mantener otros valores válidos
            else {
                cleanParams[key] = value;
            }
        }
    }
    
    return cleanParams;
}

// Función para generar clave única del evento
function generateEventKey(eventName, parameters) {
    try {
        const paramStr = JSON.stringify(parameters, Object.keys(parameters).sort());
        return eventName + '_' + btoa(paramStr).substring(0, 20);
    } catch (error) {
        return eventName + '_' + Date.now();
    }
}

// Función para resetear eventos (útil para testing)
window.resetTrackedEvents = function() {
    window.trackedEvents = new Set();
    console.log('🔄 Eventos rastreados reseteados');
};

// Funciones de conveniencia para eventos comunes
window.trackPurchase = function(orderData) {
    return window.trackEventOnce('Purchase', {
        value: orderData.value,
        currency: orderData.currency || 'MXN',
        content_type: 'product',
        content_ids: orderData.content_ids || [],
        contents: orderData.contents || [],
        num_items: orderData.num_items || 0
    }, 'purchase_' + (orderData.order_id || Date.now()));
};

window.trackAddToCart = function(productData) {
    return window.trackEvent('AddToCart', {
        content_ids: [productData.id],
        content_name: productData.name,
        content_type: 'product',
        value: productData.price * (productData.quantity || 1),
        currency: 'MXN'
    });
};

window.trackViewContent = function(productData) {
    return window.trackEventOnce('ViewContent', {
        content_ids: [productData.id],
        content_name: productData.name,
        content_type: 'product',
        value: productData.price,
        currency: 'MXN'
    }, 'view_product_' + productData.id);
};

window.trackInitiateCheckout = function(cartData) {
    return window.trackEventOnce('InitiateCheckout', {
        value: cartData.value,
        currency: cartData.currency || 'MXN',
        num_items: cartData.num_items,
        content_ids: cartData.content_ids || [],
        contents: cartData.contents || []
    }, 'checkout_' + (cartData.session_id || 'session'));
};

// Debug mode extendido
if (window.FB_PIXEL_CONFIG.debug) {
    console.log('🚀 Facebook Pixel Debug Mode ACTIVADO');
    console.log('🆔 Pixel ID:', '<?= FACEBOOK_PIXEL_ID ?>');
    console.log('🌍 URL actual:', window.location.href);
    console.log('📅 Timestamp:', new Date().toISOString());
    
    // Verificar disponibilidad después de un momento
    setTimeout(function() {
        if (typeof fbq !== 'undefined') {
            console.log('✅ Facebook Pixel disponible y funcionando');
        } else {
            console.error('❌ Facebook Pixel NO disponible después de la carga');
        }
    }, 2000);
}

// Función para verificar estado del pixel (para debugging)
window.checkPixelStatus = function() {
    return {
        pixelLoaded: typeof fbq !== 'undefined',
        pixelId: '<?= FACEBOOK_PIXEL_ID ?>',
        eventsTracked: window.trackedEvents ? window.trackedEvents.size : 0,
        debug: window.FB_PIXEL_CONFIG.debug,
        queueSize: window.FB_PIXEL_CONFIG.queue.length
    };
};
</script>

<!-- Noscript para usuarios sin JavaScript -->
<noscript>
    <img height="1" width="1" style="display:none"
         src="https://www.facebook.com/tr?id=<?= FACEBOOK_PIXEL_ID ?>&ev=PageView&noscript=1" />
</noscript>

<?php if (defined('GA_MEASUREMENT_ID') && GA_MEASUREMENT_ID && GA_MEASUREMENT_ID !== 'G-XXXXXXXXXX'): ?>
<!-- Google Analytics 4 -->
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= GA_MEASUREMENT_ID ?>"></script>
<script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());
    gtag('config', '<?= GA_MEASUREMENT_ID ?>', {
        page_title: document.title,
        page_location: window.location.href
    });
    
    // Función auxiliar para GA4
    window.trackGA4Event = function(eventName, parameters = {}) {
        try {
            if (typeof gtag !== 'undefined') {
                if (window.FB_PIXEL_CONFIG.debug) {
                    console.log('📊 Enviando evento GA4:', eventName, parameters);
                }
                gtag('event', eventName, parameters);
                return true;
            }
            return false;
        } catch (error) {
            console.error('Error enviando evento GA4:', error);
            return false;
        }
    };
    
    if (window.FB_PIXEL_CONFIG.debug) {
        console.log('📊 Google Analytics 4 inicializado:', '<?= GA_MEASUREMENT_ID ?>');
    }
</script>
<?php endif; ?>

<!-- Script de verificación (solo en modo debug) -->
<?php if (DEBUG_MODE): ?>
<script>
// Verificación automática después de 3 segundos
setTimeout(function() {
    const status = window.checkPixelStatus();
    console.log('🔍 Estado del pixel después de 3s:', status);
    
    if (!status.pixelLoaded) {
        console.warn('⚠️ PROBLEMA: Facebook Pixel no se cargó correctamente');
        console.log('🔧 Posibles soluciones:');
        console.log('  1. Verificar que el ID del pixel sea correcto');
        console.log('  2. Verificar conexión a internet');
        console.log('  3. Verificar que no haya bloqueadores de ads');
        console.log('  4. Revisar la consola por errores de CORS');
    }
}, 3000);

// Verificación de eventos al salir de la página
window.addEventListener('beforeunload', function() {
    const status = window.checkPixelStatus();
    console.log('📊 Resumen final de tracking:', status);
});
</script>
<?php endif; ?>