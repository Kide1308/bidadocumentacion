<?php
// includes/theme-loader.php - VERSIÓN CORREGIDA CON DECORACIONES FUNCIONALES

function obtenerTemaActivo($conn) {
    try {
        $stmt = $conn->prepare("SELECT * FROM temas_sitio WHERE es_tema_default = 1 AND activo = 1 LIMIT 1");
        $stmt->execute();
        $tema = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$tema) {
            return obtenerTemaBase();
        }
        
        return $tema;
    } catch (Exception $e) {
        error_log("Error obteniendo tema: " . $e->getMessage());
        return obtenerTemaBase();
    }
}

function obtenerTemaBase() {
    return [
        'id' => 0,
        'nombre' => 'Tema Base',
        'color_primario' => '#FFD43B',
        'color_secundario' => '#FF7EB9', 
        'color_terciario' => '#6BCBFF',
        'color_cuaternario' => '#7AE582',
        'color_texto' => '#5a5a7a',
        'color_fondo' => '#fafbff',
        'opacidad_banner' => 85,
        'opacidad_secciones' => 95,
        'opacidad_cards' => 98,
        'blur_effect' => 5,
        'imagen_fondo_principal' => null,
        'imagen_fondo_header' => null,
        'patron_fondo' => null,
        'decoracion_flotante' => '',
        'texto_banner' => null,
        'texto_emprendedores' => null
    ];
}

function esColorClaro($hex) {
    $hex = str_replace('#', '', $hex);
    
    if(strlen($hex) == 3) {
        $r = hexdec(substr($hex,0,1).substr($hex,0,1));
        $g = hexdec(substr($hex,1,1).substr($hex,1,1));
        $b = hexdec(substr($hex,2,1).substr($hex,2,1));
    } else {
        $r = hexdec(substr($hex,0,2));
        $g = hexdec(substr($hex,2,2));
        $b = hexdec(substr($hex,4,2));
    }
    
    $luminancia = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    
    return $luminancia > 0.5;
}

function obtenerColorPromedioGradiente($color1, $color2) {
    $rgb1 = hex2rgbArray($color1);
    $rgb2 = hex2rgbArray($color2);
    
    $r = ($rgb1[0] + $rgb2[0]) / 2;
    $g = ($rgb1[1] + $rgb2[1]) / 2;
    $b = ($rgb1[2] + $rgb2[2]) / 2;
    
    $luminancia = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    
    return $luminancia > 0.5;
}

function obtenerColorTextoOptimo($colorFondo1, $colorFondo2 = null) {
    if ($colorFondo2) {
        $esClaro = obtenerColorPromedioGradiente($colorFondo1, $colorFondo2);
    } else {
        $esClaro = esColorClaro($colorFondo1);
    }
    
    return $esClaro ? '#2d2d2d' : '#ffffff';
}

function hex2rgb($hex) {
    $hex = str_replace('#', '', $hex);
    
    if(strlen($hex) == 3) {
        $r = hexdec(substr($hex,0,1).substr($hex,0,1));
        $g = hexdec(substr($hex,1,1).substr($hex,1,1));
        $b = hexdec(substr($hex,2,1).substr($hex,2,1));
    } else {
        $r = hexdec(substr($hex,0,2));
        $g = hexdec(substr($hex,2,2));
        $b = hexdec(substr($hex,4,2));
    }
    
    return "$r, $g, $b";
}

function hex2rgbArray($hex) {
    $hex = str_replace('#', '', $hex);
    
    if(strlen($hex) == 3) {
        $r = hexdec(substr($hex,0,1).substr($hex,0,1));
        $g = hexdec(substr($hex,1,1).substr($hex,1,1));
        $b = hexdec(substr($hex,2,1).substr($hex,2,1));
    } else {
        $r = hexdec(substr($hex,0,2));
        $g = hexdec(substr($hex,2,2));
        $b = hexdec(substr($hex,4,2));
    }
    
    return [$r, $g, $b];
}

// Función para generar CSS de decoraciones
function generarCSSDecoracion($tipo) {
    $css = '';
    
    switch($tipo) {
        case 'halloween':
            $css = '
            /* Decoración Halloween */
            .decoration-pumpkin {
                position: fixed;
                top: 10%;
                left: 5%;
                font-size: 30px;
                animation: float 6s ease-in-out infinite;
                z-index: 1;
                pointer-events: none;
            }
            .decoration-pumpkin::before {
                content: "🎃";
            }
            .decoration-ghost {
                position: fixed;
                top: 20%;
                right: 5%;
                font-size: 35px;
                animation: float 8s ease-in-out infinite reverse;
                z-index: 1;
                pointer-events: none;
            }
            .decoration-ghost::before {
                content: "👻";
            }
            .decoration-spider {
                position: fixed;
                font-size: 25px;
                animation: swing 4s ease-in-out infinite;
                z-index: 1;
                pointer-events: none;
            }
            .decoration-spider::before {
                content: "🕷️";
            }
            @keyframes swing {
                0%, 100% { transform: rotate(-5deg); }
                50% { transform: rotate(5deg); }
            }
            @keyframes float {
                0%, 100% { transform: translateY(0px); }
                50% { transform: translateY(-20px); }
            }';
            break;
            
        case 'navidad':
            $css = '
            /* Decoración Navidad */
            .snowflake {
                position: fixed;
                top: -10%;
                z-index: 1;
                user-select: none;
                pointer-events: none;
                animation: snowfall linear infinite;
            }
            .snowflake::before {
                content: "❄";
                color: white;
                font-size: 1em;
                text-shadow: 0 0 5px rgba(255,255,255,0.8);
            }
            @keyframes snowfall {
                to { transform: translateY(100vh) rotate(360deg); }
            }';
            break;
            
        case 'amor':
            $css = '
            /* Decoración San Valentín */
            .heart {
                position: fixed;
                z-index: 1;
                pointer-events: none;
                animation: heartFloat 6s ease-in-out infinite;
            }
            .heart::before {
                content: "💕";
                font-size: 25px;
            }
            @keyframes heartFloat {
                0%, 100% { transform: translateY(0) scale(1); }
                50% { transform: translateY(-20px) scale(1.1); }
            }';
            break;
            
        case 'pascua':
            $css = '
            /* Decoración Pascua */
            .easter-egg {
                position: fixed;
                z-index: 1;
                pointer-events: none;
                animation: eggBounce 4s ease-in-out infinite;
            }
            .easter-egg::before {
                content: "🥚";
                font-size: 28px;
            }
            .easter-bunny {
                position: fixed;
                z-index: 1;
                pointer-events: none;
                animation: bunnyHop 5s ease-in-out infinite;
            }
            .easter-bunny::before {
                content: "🐰";
                font-size: 32px;
            }
            @keyframes eggBounce {
                0%, 100% { transform: translateY(0) rotate(0deg); }
                50% { transform: translateY(-15px) rotate(10deg); }
            }
            @keyframes bunnyHop {
                0%, 100% { transform: translateY(0); }
                25% { transform: translateY(-10px); }
                50% { transform: translateY(0); }
                75% { transform: translateY(-8px); }
            }';
            break;
            
        case 'verano':
            $css = '
            /* Decoración Verano */
            .summer-sun {
                position: fixed;
                z-index: 1;
                pointer-events: none;
                animation: sunRotate 20s linear infinite;
            }
            .summer-sun::before {
                content: "☀️";
                font-size: 35px;
            }
            .summer-beach {
                position: fixed;
                z-index: 1;
                pointer-events: none;
                animation: float 6s ease-in-out infinite;
            }
            .summer-beach::before {
                content: "🏖️";
                font-size: 25px;
            }
            @keyframes sunRotate {
                from { transform: rotate(0deg); }
                to { transform: rotate(360deg); }
            }';
            break;
            
        case 'otoño':
        case 'otono':
            $css = '
            /* Decoración Otoño */
            .fall-leaf {
                position: fixed;
                top: -10%;
                z-index: 1;
                pointer-events: none;
                animation: leafFall linear infinite;
            }
            .fall-leaf::before {
                content: "🍂";
                font-size: 1.2em;
            }
            @keyframes leafFall {
                to { 
                    transform: translateY(100vh) translateX(50px) rotate(360deg); 
                }
            }';
            break;
            
        case 'primavera':
            $css = '
            /* Decoración Primavera */
            .flower {
                position: fixed;
                z-index: 1;
                pointer-events: none;
                animation: bloom 8s ease-in-out infinite;
            }
            .flower::before {
                content: "🌸";
                font-size: 30px;
            }
            @keyframes bloom {
                0%, 100% { transform: scale(0.8) rotate(0deg); opacity: 0.7; }
                50% { transform: scale(1.2) rotate(180deg); opacity: 1; }
            }';
            break;
            
        case 'patrio':
            $css = '
            /* Decoración Patrio (México) */
            .flag {
                position: fixed;
                z-index: 1;
                pointer-events: none;
                animation: flagWave 4s ease-in-out infinite;
            }
            .flag::before {
                content: "🇲🇽";
                font-size: 28px;
            }
            @keyframes flagWave {
                0%, 100% { transform: rotate(-5deg); }
                50% { transform: rotate(5deg); }
            }';
            break;
            
        case 'año_nuevo':
        case 'ano_nuevo':
            $css = '
            /* Decoración Año Nuevo */
            .firework {
                position: fixed;
                z-index: 1;
                pointer-events: none;
                animation: fireworkExplode 3s ease-out infinite;
            }
            .firework::before {
                content: "🎆";
                font-size: 30px;
            }
            @keyframes fireworkExplode {
                0% { transform: scale(0.5); opacity: 0; }
                50% { transform: scale(1.2); opacity: 1; }
                100% { transform: scale(1.5); opacity: 0; }
            }';
            break;
    }
    
    return $css;
}

function generarCSSDelTema($tema) {
    if (!$tema) {
        $tema = obtenerTemaBase();
    }
    
    // Convertir opacidades
    $opacidad_banner = ($tema['opacidad_banner'] ?? 85) / 100;
    $opacidad_secciones = ($tema['opacidad_secciones'] ?? 95) / 100;
    $opacidad_cards = ($tema['opacidad_cards'] ?? 98) / 100;
    $blur = $tema['blur_effect'] ?? 5;
    
    // Determinar colores de texto
    $colorTextoBanner = $tema['texto_banner'] ?? 
                       obtenerColorTextoOptimo($tema['color_primario'], $tema['color_secundario']);
    
    $colorTextoEmprendedores = $tema['texto_emprendedores'] ?? 
                              obtenerColorTextoOptimo($tema['color_terciario'], $tema['color_cuaternario']);
    
    $sombraTextoBanner = obtenerColorPromedioGradiente($tema['color_primario'], $tema['color_secundario']) 
                        ? '0 1px 3px rgba(0,0,0,0.2)' 
                        : '0 1px 3px rgba(255,255,255,0.2)';
                        
    $sombraTextoEmprendedores = obtenerColorPromedioGradiente($tema['color_terciario'], $tema['color_cuaternario']) 
                                ? '0 1px 3px rgba(0,0,0,0.2)' 
                                : '0 1px 3px rgba(255,255,255,0.2)';
    
    // Generar CSS de decoración si existe
    $cssDecoracion = !empty($tema['decoracion_flotante']) ? generarCSSDecoracion($tema['decoracion_flotante']) : '';
    
    ?>
    <style>
        /* ========================================
           VARIABLES CSS DEL TEMA
           ======================================== */
        :root {
            /* Colores del tema */
            --tema-primario: <?= $tema['color_primario'] ?>;
            --tema-secundario: <?= $tema['color_secundario'] ?>;
            --tema-terciario: <?= $tema['color_terciario'] ?>;
            --tema-cuaternario: <?= $tema['color_cuaternario'] ?>;
            --tema-texto: <?= $tema['color_texto'] ?>;
            --tema-fondo: <?= $tema['color_fondo'] ?>;
            
            /* Colores RGB para transparencias */
            --tema-primario-rgb: <?= hex2rgb($tema['color_primario']) ?>;
            --tema-secundario-rgb: <?= hex2rgb($tema['color_secundario']) ?>;
            --tema-terciario-rgb: <?= hex2rgb($tema['color_terciario']) ?>;
            --tema-cuaternario-rgb: <?= hex2rgb($tema['color_cuaternario']) ?>;
            
            /* Colores de texto automáticos/manuales */
            --texto-banner: <?= $colorTextoBanner ?>;
            --texto-emprendedores: <?= $colorTextoEmprendedores ?>;
            
            /* Sombras para mejorar legibilidad */
            --sombra-texto-banner: <?= $sombraTextoBanner ?>;
            --sombra-texto-emprendedores: <?= $sombraTextoEmprendedores ?>;
            
            /* Opacidades */
            --opacidad-banner: <?= $opacidad_banner ?>;
            --opacidad-secciones: <?= $opacidad_secciones ?>;
            --opacidad-cards: <?= $opacidad_cards ?>;
            --blur-effect: <?= $blur ?>px;
        }
        
        /* ========================================
           FONDO GENERAL
           ======================================== */
        <?php if (!empty($tema['imagen_fondo_principal'])): ?>
        body {
            background-image: url('assets/images/themes/<?= htmlspecialchars($tema['imagen_fondo_principal']) ?>');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            background-repeat: no-repeat;
        }
        <?php elseif (!empty($tema['patron_fondo'])): ?>
        body {
            background-image: url('assets/images/themes/<?= htmlspecialchars($tema['patron_fondo']) ?>');
            background-repeat: repeat;
        }
        <?php else: ?>
        body {
            background-color: var(--tema-fondo);
        }
        <?php endif; ?>
        
        /* ========================================
           BANNER PRINCIPAL CORREGIDO
           ======================================== */
        .banner-principal {
            position: relative;
            background: linear-gradient(135deg, 
                rgba(<?= hex2rgb($tema['color_primario']) ?>, var(--opacidad-banner)) 0%, 
                rgba(<?= hex2rgb($tema['color_secundario']) ?>, var(--opacidad-banner)) 100%) !important;
            backdrop-filter: blur(var(--blur-effect));
        }
        
        /* Textos del banner con color automático */
        .banner-principal h1,
        .banner-principal h2,
        .banner-principal h3,
        .banner-principal h4,
        .banner-principal h5,
        .banner-principal .display-4,
        .banner-principal .lead,
        .banner-principal p {
            color: var(--texto-banner) !important;
            text-shadow: var(--sombra-texto-banner);
        }
        
        /* ========================================
           SECCIÓN EMPRENDEDORES CORREGIDA
           ======================================== */
        .seccion-emprendedores {
            position: relative;
            background: linear-gradient(135deg, 
                rgba(<?= hex2rgb($tema['color_terciario']) ?>, var(--opacidad-secciones)) 0%, 
                rgba(<?= hex2rgb($tema['color_cuaternario']) ?>, var(--opacidad-secciones)) 100%) !important;
            backdrop-filter: blur(var(--blur-effect));
        }
        
        /* Textos de emprendedores con color automático */
        .seccion-emprendedores h2,
        .seccion-emprendedores h3,
        .seccion-emprendedores h4,
        .seccion-emprendedores h5,
        .seccion-emprendedores p:not(.card p),
        .seccion-emprendedores > .container > * {
            color: var(--texto-emprendedores) !important;
            text-shadow: var(--sombra-texto-emprendedores);
        }
        
        /* ========================================
           CALL TO ACTION FINAL
           ======================================== */
        section.py-5[style*="linear-gradient(135deg, #667eea"] {
            background: linear-gradient(135deg, 
                rgba(<?= hex2rgb($tema['color_terciario']) ?>, var(--opacidad-secciones)) 0%, 
                rgba(<?= hex2rgb($tema['color_cuaternario']) ?>, var(--opacidad-secciones)) 100%) !important;
            backdrop-filter: blur(var(--blur-effect));
        }
        
        /* Texto del CTA con color automático */
        section.py-5[style*="linear-gradient"] h2,
        section.py-5[style*="linear-gradient"] p {
            color: var(--texto-emprendedores) !important;
            text-shadow: var(--sombra-texto-emprendedores);
        }
        
        /* ========================================
           ÍCONOS - Adaptación al tema
           ======================================== */
        .banner-principal .fas {
            opacity: 0.9;
            filter: drop-shadow(2px 2px 4px rgba(0,0,0,0.2));
        }
        
        /* ========================================
           KIT CARDS EN SECCIÓN EMPRENDEDORES
           ======================================== */
        .seccion-emprendedores .kit-card {
            background: rgba(255, 255, 255, var(--opacidad-cards)) !important;
            color: var(--text-soft) !important;
            backdrop-filter: blur(calc(var(--blur-effect) / 2));
        }
        
        .seccion-emprendedores .kit-card h4,
        .seccion-emprendedores .kit-card p {
            color: var(--text-soft) !important;
            text-shadow: none !important;
        }
        
        /* ========================================
           SECCIONES DE PRODUCTOS
           ======================================== */
        section.py-5 {
            position: relative;
        }
        
        <?php if (!empty($tema['imagen_fondo_principal'])): ?>
        section.py-5:not(.banner-principal):not(.seccion-emprendedores) {
            background: rgba(<?= hex2rgb($tema['color_fondo']) ?>, var(--opacidad-secciones)) !important;
            backdrop-filter: blur(var(--blur-effect));
        }
        <?php endif; ?>
        
        /* ========================================
           CARDS CON TRANSPARENCIA
           ======================================== */
        .product-card,
        .theme-card,
        .section-container {
            background: rgba(255, 255, 255, var(--opacidad-cards)) !important;
            backdrop-filter: blur(calc(var(--blur-effect) / 2));
        }
        
        .testimonio-card {
            background: rgba(255, 255, 255, calc(var(--opacidad-cards) - 0.03)) !important;
            backdrop-filter: blur(calc(var(--blur-effect) / 2));
        }
        
        /* ========================================
           TEXTOS GENERALES
           ======================================== */
        h1, h2, h3, h4, h5, h6 {
            color: var(--tema-texto);
        }
        
        /* ========================================
           DECORACIONES ESPECIALES
           ======================================== */
        <?= $cssDecoracion ?>
        
        /* ========================================
           CSS PERSONALIZADO
           ======================================== */
        <?php if (!empty($tema['css_personalizado'])): ?>
        <?= $tema['css_personalizado'] ?>
        <?php endif; ?>
        
        <?php if (!empty($tema['css_transparencias'])): ?>
        <?= $tema['css_transparencias'] ?>
        <?php endif; ?>
    </style>
    
    <!-- Script de decoraciones (se ejecuta cuando el DOM esté listo) -->
    <?php if (!empty($tema['decoracion_flotante'])): ?>
    <script>
        // ✅ SOLUCIÓN: Esperar a que el DOM esté completamente cargado
        document.addEventListener('DOMContentLoaded', function() {
            console.log('🎨 Iniciando decoraciones:', '<?= $tema['decoracion_flotante'] ?>');
            
            <?php if ($tema['decoracion_flotante'] === 'halloween'): ?>
                // Decoración Halloween
                const decoraciones = [
                    { class: 'decoration-pumpkin', top: '10%', left: '5%' },
                    { class: 'decoration-ghost', top: '20%', right: '5%' },
                    { class: 'decoration-spider', top: '15%', left: '50%' }
                ];
                
                decoraciones.forEach(dec => {
                    const elem = document.createElement('div');
                    elem.className = dec.class;
                    if (dec.top) elem.style.top = dec.top;
                    if (dec.left) elem.style.left = dec.left;
                    if (dec.right) elem.style.right = dec.right;
                    document.body.appendChild(elem);
                });
                
            <?php elseif ($tema['decoracion_flotante'] === 'navidad'): ?>
                // Copos de nieve
                for(let i = 0; i < 15; i++) {
                    let snowflake = document.createElement('div');
                    snowflake.className = 'snowflake';
                    snowflake.style.left = Math.random() * 100 + '%';
                    snowflake.style.animationDuration = (Math.random() * 3 + 5) + 's';
                    snowflake.style.opacity = Math.random();
                    snowflake.style.fontSize = (Math.random() * 10 + 10) + 'px';
                    snowflake.style.animationDelay = Math.random() * 5 + 's';
                    document.body.appendChild(snowflake);
                }
                console.log('❄️ Copos de nieve generados');
                
            <?php elseif ($tema['decoracion_flotante'] === 'amor'): ?>
                // Corazones flotantes
                for(let i = 0; i < 8; i++) {
                    let heart = document.createElement('div');
                    heart.className = 'heart';
                    heart.style.left = (Math.random() * 90 + 5) + '%';
                    heart.style.top = (Math.random() * 80 + 10) + '%';
                    heart.style.animationDelay = Math.random() * 3 + 's';
                    document.body.appendChild(heart);
                }
                console.log('💕 Corazones generados');
                
            <?php elseif ($tema['decoracion_flotante'] === 'pascua'): ?>
                // Huevos y conejos de Pascua
                for(let i = 0; i < 5; i++) {
                    let egg = document.createElement('div');
                    egg.className = 'easter-egg';
                    egg.style.left = (Math.random() * 90 + 5) + '%';
                    egg.style.top = (Math.random() * 80 + 10) + '%';
                    egg.style.animationDelay = Math.random() * 2 + 's';
                    document.body.appendChild(egg);
                }
                for(let i = 0; i < 3; i++) {
                    let bunny = document.createElement('div');
                    bunny.className = 'easter-bunny';
                    bunny.style.left = (Math.random() * 90 + 5) + '%';
                    bunny.style.bottom = (Math.random() * 20 + 10) + '%';
                    bunny.style.animationDelay = Math.random() * 3 + 's';
                    document.body.appendChild(bunny);
                }
                console.log('🐰 Decoración de Pascua generada');
                
            <?php elseif ($tema['decoracion_flotante'] === 'verano'): ?>
                // Soles y elementos de playa
                const sun = document.createElement('div');
                sun.className = 'summer-sun';
                sun.style.top = '5%';
                sun.style.right = '10%';
                document.body.appendChild(sun);
                
                for(let i = 0; i < 4; i++) {
                    let beach = document.createElement('div');
                    beach.className = 'summer-beach';
                    beach.style.left = (Math.random() * 80 + 10) + '%';
                    beach.style.bottom = (Math.random() * 30 + 10) + '%';
                    beach.style.animationDelay = Math.random() * 4 + 's';
                    document.body.appendChild(beach);
                }
                console.log('☀️ Decoración de verano generada');
                
            <?php elseif ($tema['decoracion_flotante'] === 'otoño' || $tema['decoracion_flotante'] === 'otono'): ?>
                // Hojas cayendo
                for(let i = 0; i < 12; i++) {
                    let leaf = document.createElement('div');
                    leaf.className = 'fall-leaf';
                    leaf.style.left = Math.random() * 100 + '%';
                    leaf.style.animationDuration = (Math.random() * 5 + 8) + 's';
                    leaf.style.opacity = Math.random() * 0.5 + 0.3;
                    leaf.style.fontSize = (Math.random() * 10 + 15) + 'px';
                    leaf.style.animationDelay = Math.random() * 5 + 's';
                    document.body.appendChild(leaf);
                }
                console.log('🍂 Hojas de otoño generadas');
                
            <?php elseif ($tema['decoracion_flotante'] === 'primavera'): ?>
                // Flores
                for(let i = 0; i < 6; i++) {
                    let flower = document.createElement('div');
                    flower.className = 'flower';
                    flower.style.left = (Math.random() * 90 + 5) + '%';
                    flower.style.top = (Math.random() * 80 + 10) + '%';
                    flower.style.animationDelay = Math.random() * 4 + 's';
                    document.body.appendChild(flower);
                }
                console.log('🌸 Flores de primavera generadas');
                
            <?php elseif ($tema['decoracion_flotante'] === 'patrio'): ?>
                // Banderas mexicanas
                for(let i = 0; i < 6; i++) {
                    let flag = document.createElement('div');
                    flag.className = 'flag';
                    flag.style.left = (i * 18 + 5) + '%';
                    flag.style.top = (Math.random() * 60 + 10) + '%';
                    flag.style.animationDelay = (i * 0.5) + 's';
                    document.body.appendChild(flag);
                }
                console.log('🇲🇽 Banderas patrióticas generadas');
                
            <?php elseif ($tema['decoracion_flotante'] === 'año_nuevo' || $tema['decoracion_flotante'] === 'ano_nuevo'): ?>
                // Fuegos artificiales
                for(let i = 0; i < 10; i++) {
                    let firework = document.createElement('div');
                    firework.className = 'firework';
                    firework.style.left = (Math.random() * 90 + 5) + '%';
                    firework.style.top = (Math.random() * 70 + 10) + '%';
                    firework.style.animationDelay = Math.random() * 3 + 's';
                    document.body.appendChild(firework);
                }
                console.log('🎆 Fuegos artificiales generados');
                
            <?php endif; ?>
            
            console.log('✅ Decoraciones aplicadas correctamente');
        });
    </script>
    <?php endif; ?>
    
    <!-- Script para debug -->
    <script>
        console.log('🎨 Tema aplicado:', {
            nombre: '<?= $tema['nombre'] ?? 'Tema Base' ?>',
            banner: {
                fondo: ['<?= $tema['color_primario'] ?>', '<?= $tema['color_secundario'] ?>'],
                texto: '<?= $colorTextoBanner ?>',
                opacidad: <?= $opacidad_banner ?>
            },
            emprendedores: {
                fondo: ['<?= $tema['color_terciario'] ?>', '<?= $tema['color_cuaternario'] ?>'],
                texto: '<?= $colorTextoEmprendedores ?>',
                opacidad: <?= $opacidad_secciones ?>
            },
            decoracion: '<?= $tema['decoracion_flotante'] ?? 'ninguna' ?>',
            transparencias: {
                banner: <?= $opacidad_banner ?>,
                secciones: <?= $opacidad_secciones ?>,
                cards: <?= $opacidad_cards ?>,
                blur: <?= $blur ?>
            }
        });
    </script>
    <?php
}
?>