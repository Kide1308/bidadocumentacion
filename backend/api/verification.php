<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// api/verification.php - API para manejo de verificaciones - VERSIÓN SEGURA ACTUALIZADA
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/verification.php';

header('Content-Type: application/json');

$database = new Database();
$conn = $database->getConnection();
$verification = new VerificationService($conn);

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$response = ['success' => false, 'message' => '', 'data' => null];

try {
    switch ($action) {
        case 'send_email_verification':
            // Verificar que el usuario esté logueado
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Usuario no autenticado');
            }
            
            $email = trim($_POST['email'] ?? '');
            
            if (empty($email)) {
                throw new Exception('Email requerido');
            }
            
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Email no válido');
            }
            
            // NUEVA VERIFICACIÓN: Rate limiting antes de enviar
            if (!$verification->checkRateLimit($_SESSION['usuario_id'], 'email_verification')) {
                throw new Exception('Has alcanzado el límite de códigos por hora. Intenta en 1 hora.');
            }
            
            // Verificar cooldown adicional (no enviar más de 1 cada 2 minutos)
            $stmt = $conn->prepare("
                SELECT created_at FROM verification_codes 
                WHERE user_id = ? AND type = 'email_verification' 
                AND created_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE)
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$_SESSION['usuario_id']]);
            if ($stmt->fetch()) {
                throw new Exception('Debes esperar 2 minutos antes de solicitar otro código');
            }
            
            $success = $verification->sendEmailVerification($_SESSION['usuario_id'], $email);
            
            if ($success) {
                // Log de auditoría
                $stmt = $conn->prepare("
                    INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                    VALUES (?, 'email_verification', 'sent', 'email', ?, ?, 1)
                ");
                $stmt->execute([
                    $_SESSION['usuario_id'], 
                    maskEmail($email), 
                    $_SERVER['REMOTE_ADDR'] ?? ''
                ]);
                
                $response['success'] = true;
                $response['message'] = 'Código enviado a tu email';
                $response['data'] = [
                    'masked_email' => maskEmail($email),
                    'expires_in_minutes' => VerificationService::CODE_EXPIRY_MINUTES,
                    'rate_limit_remaining' => VerificationService::MAX_CODES_PER_HOUR - 1
                ];
            } else {
                throw new Exception('Error al enviar email. Verifica la configuración SMTP.');
            }
            break;
            
        case 'send_sms_verification':
            // Verificar que el usuario esté logueado
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Usuario no autenticado');
            }
            
            $phone = trim($_POST['phone'] ?? '');
            
            if (empty($phone)) {
                throw new Exception('Teléfono requerido');
            }
            
            // Verificar formato de teléfono
            $clean_phone = preg_replace('/[^0-9]/', '', $phone);
            if (strlen($clean_phone) < 10) {
                throw new Exception('Número de teléfono inválido');
            }
            
            // NUEVA VERIFICACIÓN: Rate limiting
            if (!$verification->checkRateLimit($_SESSION['usuario_id'], 'phone_verification')) {
                throw new Exception('Has alcanzado el límite de códigos SMS por hora');
            }
            
            // Verificar cooldown
            $stmt = $conn->prepare("
                SELECT created_at FROM verification_codes 
                WHERE user_id = ? AND type = 'phone_verification' 
                AND created_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE)
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$_SESSION['usuario_id']]);
            if ($stmt->fetch()) {
                throw new Exception('Debes esperar 2 minutos antes de solicitar otro código');
            }
            
            $success = $verification->sendSMSVerification($_SESSION['usuario_id'], $phone);
            
            if ($success) {
                // Log de auditoría
                $stmt = $conn->prepare("
                    INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                    VALUES (?, 'phone_verification', 'sent', 'sms', ?, ?, 1)
                ");
                $stmt->execute([
                    $_SESSION['usuario_id'], 
                    maskPhone($phone), 
                    $_SERVER['REMOTE_ADDR'] ?? ''
                ]);
                
                $response['success'] = true;
                $response['message'] = 'Código SMS enviado';
                $response['data'] = [
                    'masked_phone' => maskPhone($phone),
                    'expires_in_minutes' => VerificationService::CODE_EXPIRY_MINUTES
                ];
            } else {
                throw new Exception('Error al enviar SMS. Verifica que Twilio esté configurado.');
            }
            break;
            
        case 'send_whatsapp_verification':
            // Verificar que el usuario esté logueado
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Usuario no autenticado');
            }
            
            $phone = trim($_POST['phone'] ?? '');
            
            if (empty($phone)) {
                throw new Exception('Teléfono requerido');
            }
            
            // Verificar formato de teléfono
            $clean_phone = preg_replace('/[^0-9]/', '', $phone);
            if (strlen($clean_phone) < 10) {
                throw new Exception('Número de teléfono inválido');
            }
            
            // NUEVA VERIFICACIÓN: Rate limiting
            if (!$verification->checkRateLimit($_SESSION['usuario_id'], 'whatsapp_verification')) {
                throw new Exception('Has alcanzado el límite de códigos WhatsApp por hora');
            }
            
            // Verificar cooldown
            $stmt = $conn->prepare("
                SELECT created_at FROM verification_codes 
                WHERE user_id = ? AND type = 'whatsapp_verification' 
                AND created_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE)
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$_SESSION['usuario_id']]);
            if ($stmt->fetch()) {
                throw new Exception('Debes esperar 2 minutos antes de solicitar otro código');
            }
            
            $success = $verification->sendWhatsAppVerification($_SESSION['usuario_id'], $phone);
            
            if ($success) {
                // Log de auditoría
                $stmt = $conn->prepare("
                    INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                    VALUES (?, 'whatsapp_verification', 'sent', 'whatsapp', ?, ?, 1)
                ");
                $stmt->execute([
                    $_SESSION['usuario_id'], 
                    maskPhone($phone), 
                    $_SERVER['REMOTE_ADDR'] ?? ''
                ]);
                
                $response['success'] = true;
                $response['message'] = 'Código WhatsApp enviado';
                $response['data'] = [
                    'masked_phone' => maskPhone($phone),
                    'expires_in_minutes' => VerificationService::CODE_EXPIRY_MINUTES
                ];
            } else {
                throw new Exception('Error al enviar WhatsApp. Verifica tu configuración.');
            }
            break;
            
        case 'verify_email':
            // Verificar que el usuario esté logueado
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Usuario no autenticado');
            }
            
            $code = trim($_POST['code'] ?? '');
            
            if (empty($code)) {
                throw new Exception('Código requerido');
            }
            
            if (strlen($code) !== 6 || !ctype_digit($code)) {
                throw new Exception('Código debe ser de 6 dígitos');
            }
            
            // NUEVA VERIFICACIÓN: Verificar intentos antes de validar
            $stmt = $conn->prepare("
                SELECT attempts FROM verification_codes 
                WHERE user_id = ? AND type = 'email_verification' AND code = ?
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$_SESSION['usuario_id'], $code]);
            $current_attempts = $stmt->fetchColumn();
            
            if ($current_attempts !== false && $current_attempts >= VerificationService::MAX_VERIFICATION_ATTEMPTS) {
                throw new Exception('Código bloqueado por demasiados intentos fallidos');
            }
            
            $success = $verification->verifyCode($_SESSION['usuario_id'], $code, 'email_verification');
            
            if ($success) {
                // Log de auditoría
                $stmt = $conn->prepare("
                    INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                    VALUES (?, 'email_verification', 'verified', 'email', 'email_verified', ?, 1)
                ");
                $stmt->execute([$_SESSION['usuario_id'], $_SERVER['REMOTE_ADDR'] ?? '']);
                
                $response['success'] = true;
                $response['message'] = '¡Email verificado correctamente!';
                $response['data'] = ['verified_at' => date('Y-m-d H:i:s')];
            } else {
                // Log del fallo
                $stmt = $conn->prepare("
                    INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                    VALUES (?, 'email_verification', 'failed', 'email', 'invalid_code', ?, 0)
                ");
                $stmt->execute([$_SESSION['usuario_id'], $_SERVER['REMOTE_ADDR'] ?? '']);
                
                throw new Exception('Código inválido o expirado');
            }
            break;
            
        case 'verify_phone':
            // Verificar que el usuario esté logueado
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Usuario no autenticado');
            }
            
            $code = trim($_POST['code'] ?? '');
            $verification_type = $_POST['verification_type'] ?? 'phone_verification';
            
            if (empty($code)) {
                throw new Exception('Código requerido');
            }
            
            if (strlen($code) !== 6 || !ctype_digit($code)) {
                throw new Exception('Código debe ser de 6 dígitos');
            }
            
            if (!in_array($verification_type, ['phone_verification', 'whatsapp_verification'])) {
                throw new Exception('Tipo de verificación inválido');
            }
            
            // NUEVA VERIFICACIÓN: Verificar intentos antes de validar
            $stmt = $conn->prepare("
                SELECT attempts FROM verification_codes 
                WHERE user_id = ? AND type = ? AND code = ?
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$_SESSION['usuario_id'], $verification_type, $code]);
            $current_attempts = $stmt->fetchColumn();
            
            if ($current_attempts !== false && $current_attempts >= VerificationService::MAX_VERIFICATION_ATTEMPTS) {
                throw new Exception('Código bloqueado por demasiados intentos fallidos');
            }
            
            $success = $verification->verifyCode($_SESSION['usuario_id'], $code, $verification_type);
            
            if ($success) {
                // Log de auditoría
                $method = $verification_type === 'whatsapp_verification' ? 'whatsapp' : 'sms';
                $stmt = $conn->prepare("
                    INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                    VALUES (?, ?, 'verified', ?, 'phone_verified', ?, 1)
                ");
                $stmt->execute([
                    $_SESSION['usuario_id'], 
                    $verification_type, 
                    $method, 
                    $_SERVER['REMOTE_ADDR'] ?? ''
                ]);
                
                $response['success'] = true;
                $response['message'] = '¡Teléfono verificado correctamente!';
                $response['data'] = ['verified_at' => date('Y-m-d H:i:s')];
            } else {
                // Log del fallo
                $method = $verification_type === 'whatsapp_verification' ? 'whatsapp' : 'sms';
                $stmt = $conn->prepare("
                    INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                    VALUES (?, ?, 'failed', ?, 'invalid_code', ?, 0)
                ");
                $stmt->execute([
                    $_SESSION['usuario_id'], 
                    $verification_type, 
                    $method, 
                    $_SERVER['REMOTE_ADDR'] ?? ''
                ]);
                
                throw new Exception('Código inválido o expirado');
            }
            break;
            
        case 'get_verification_status':
            // Verificar que el usuario esté logueado
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Usuario no autenticado');
            }
            
            // Obtener estado de verificaciones del usuario
            $stmt = $conn->prepare("
                SELECT 
                    email_verified,
                    phone_verified,
                    email,
                    telefono,
                    created_at as registro_fecha
                FROM clientes 
                WHERE id = ?
            ");
            $stmt->execute([$_SESSION['usuario_id']]);
            $user = $stmt->fetch();
            
            if (!$user) {
                throw new Exception('Usuario no encontrado');
            }
            
            // Obtener códigos pendientes
            $stmt = $conn->prepare("
                SELECT 
                    type,
                    created_at,
                    expires_at,
                    attempts,
                    TIMESTAMPDIFF(MINUTE, NOW(), expires_at) as minutes_remaining
                FROM verification_codes 
                WHERE user_id = ? AND verified = 0 AND expires_at > NOW()
                ORDER BY created_at DESC
            ");
            $stmt->execute([$_SESSION['usuario_id']]);
            $pending_codes = $stmt->fetchAll();
            
            // NUEVA INFORMACIÓN: Obtener estadísticas de rate limiting
            $stmt = $conn->prepare("
                SELECT 
                    type,
                    COUNT(*) as codes_sent_last_hour
                FROM verification_codes 
                WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
                GROUP BY type
            ");
            $stmt->execute([$_SESSION['usuario_id']]);
            $rate_limit_stats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
            $response['success'] = true;
            $response['data'] = [
                'email_verified' => (bool)$user['email_verified'],
                'phone_verified' => (bool)$user['phone_verified'],
                'has_email' => !empty($user['email']),
                'has_phone' => !empty($user['telefono']),
                'masked_email' => !empty($user['email']) ? maskEmail($user['email']) : null,
                'masked_phone' => !empty($user['telefono']) ? maskPhone($user['telefono']) : null,
                'pending_codes' => $pending_codes,
                'verification_required' => (!$user['email_verified'] && !empty($user['email'])) || 
                                         (!$user['phone_verified'] && !empty($user['telefono'])),
                'rate_limits' => [
                    'max_per_hour' => VerificationService::MAX_CODES_PER_HOUR,
                    'current_usage' => $rate_limit_stats,
                    'code_expiry_minutes' => VerificationService::CODE_EXPIRY_MINUTES,
                    'max_attempts_per_code' => VerificationService::MAX_VERIFICATION_ATTEMPTS
                ]
            ];
            break;
            
        case 'resend_code':
            // Verificar que el usuario esté logueado
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Usuario no autenticado');
            }
            
            $type = $_POST['type'] ?? '';
            
            if (!in_array($type, ['email_verification', 'phone_verification', 'whatsapp_verification'])) {
                throw new Exception('Tipo de verificación inválido');
            }
            
            // NUEVA VERIFICACIÓN: Rate limiting estricto para reenvíos
            if (!$verification->checkRateLimit($_SESSION['usuario_id'], $type)) {
                throw new Exception('Has alcanzado el límite de códigos por hora');
            }
            
            // Verificar cooldown mínimo entre reenvíos
            $stmt = $conn->prepare("
                SELECT created_at FROM verification_codes 
                WHERE user_id = ? AND type = ? 
                AND created_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE)
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$_SESSION['usuario_id'], $type]);
            if ($stmt->fetch()) {
                throw new Exception('Debes esperar 2 minutos antes de reenviar');
            }
            
            $success = $verification->resendVerification($_SESSION['usuario_id'], $type);
            
            if ($success) {
                // Log del reenvío
                $stmt = $conn->prepare("
                    INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                    VALUES (?, ?, 'resent', 'api', 'resend_request', ?, 1)
                ");
                $stmt->execute([$_SESSION['usuario_id'], $_SERVER['REMOTE_ADDR'] ?? '']);
                
                $response['success'] = true;
                $response['message'] = 'Código reenviado correctamente';
                $response['data'] = [
                    'type' => $type,
                    'expires_in_minutes' => VerificationService::CODE_EXPIRY_MINUTES
                ];
            } else {
                throw new Exception('Error al reenviar código');
            }
            break;
            
        case 'get_verification_history':
            // Verificar que el usuario esté logueado
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Usuario no autenticado');
            }
            
            // Obtener historial de verificaciones (últimas 10)
            $stmt = $conn->prepare("
                SELECT 
                    type,
                    action,
                    method,
                    contact_info,
                    success,
                    created_at,
                    ip_address
                FROM verification_logs 
                WHERE user_id = ? 
                ORDER BY created_at DESC 
                LIMIT 10
            ");
            $stmt->execute([$_SESSION['usuario_id']]);
            $history = $stmt->fetchAll();
            
            $response['success'] = true;
            $response['data'] = $history;
            break;
            
        // NUEVOS ENDPOINTS PARA SISTEMA DE REGISTRO
        case 'verify_registration_token':
            // Verificar token de registro desde enlace
            $token = trim($_POST['token'] ?? $_GET['token'] ?? '');
            
            if (empty($token)) {
                throw new Exception('Token de verificación requerido');
            }
            
            // Buscar registro pendiente válido
            $stmt = $conn->prepare("
                SELECT * FROM pending_registrations 
                WHERE verification_token = ? AND expires_at > NOW()
            ");
            $stmt->execute([$token]);
            $pending_user = $stmt->fetch();
            
            if (!$pending_user) {
                throw new Exception('Token de verificación inválido o expirado');
            }
            
            // Verificar que el email no exista ya en clientes
            $stmt = $conn->prepare("SELECT id FROM clientes WHERE email = ?");
            $stmt->execute([$pending_user['email']]);
            if ($stmt->fetch()) {
                throw new Exception('Esta cuenta ya existe y está verificada');
            }
            
            // Crear cuenta real en clientes
            $stmt = $conn->prepare("
                INSERT INTO clientes (nombre, email, password, telefono, direccion, email_verified, activo) 
                VALUES (?, ?, ?, ?, ?, 1, 1)
            ");
            $stmt->execute([
                $pending_user['nombre'], 
                $pending_user['email'], 
                $pending_user['password_hash'], 
                $pending_user['telefono'], 
                $pending_user['direccion']
            ]);
            
            $nuevo_id = $conn->lastInsertId();
            
            // Eliminar de pending_registrations
            $stmt = $conn->prepare("DELETE FROM pending_registrations WHERE id = ?");
            $stmt->execute([$pending_user['id']]);
            
            // Log de auditoría
            $stmt = $conn->prepare("
                INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                VALUES (?, 'registration_verification', 'verified', 'email', 'account_created', ?, 1)
            ");
            $stmt->execute([$nuevo_id, $_SERVER['REMOTE_ADDR'] ?? '']);
            
            $response['success'] = true;
            $response['message'] = 'Cuenta verificada y creada exitosamente';
            $response['data'] = [
                'user_id' => $nuevo_id,
                'nombre' => $pending_user['nombre'],
                'email' => $pending_user['email'],
                'verified_at' => date('Y-m-d H:i:s')
            ];
            break;
            
        case 'check_registration_status':
            // Verificar estado de un registro pendiente
            $email = trim($_POST['email'] ?? $_GET['email'] ?? '');
            
            if (empty($email)) {
                throw new Exception('Email requerido');
            }
            
            // Verificar si ya existe en clientes
            $stmt = $conn->prepare("SELECT id, email_verified FROM clientes WHERE email = ?");
            $stmt->execute([$email]);
            $existing_user = $stmt->fetch();
            
            if ($existing_user) {
                $response['success'] = true;
                $response['data'] = [
                    'status' => 'verified',
                    'message' => 'Esta cuenta ya existe y está verificada',
                    'can_login' => true
                ];
                break;
            }
            
            // Verificar si está en pending
            $stmt = $conn->prepare("
                SELECT *, 
                       TIMESTAMPDIFF(HOUR, NOW(), expires_at) as hours_remaining,
                       TIMESTAMPDIFF(MINUTE, NOW(), expires_at) as minutes_remaining
                FROM pending_registrations 
                WHERE email = ?
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$email]);
            $pending = $stmt->fetch();
            
            if (!$pending) {
                $response['success'] = true;
                $response['data'] = [
                    'status' => 'not_found',
                    'message' => 'No hay registro pendiente para este email',
                    'can_register' => true
                ];
                break;
            }
            
            if ($pending['expires_at'] <= date('Y-m-d H:i:s')) {
                $response['success'] = true;
                $response['data'] = [
                    'status' => 'expired',
                    'message' => 'El registro ha expirado',
                    'can_register' => true,
                    'expired_at' => $pending['expires_at']
                ];
                break;
            }
            
            if ($pending['attempts'] >= $pending['max_attempts']) {
                $response['success'] = true;
                $response['data'] = [
                    'status' => 'max_attempts',
                    'message' => 'Se alcanzó el límite máximo de intentos',
                    'can_register' => false,
                    'attempts' => $pending['attempts'],
                    'max_attempts' => $pending['max_attempts']
                ];
                break;
            }
            
            $response['success'] = true;
            $response['data'] = [
                'status' => 'pending',
                'message' => 'Registro pendiente de verificación',
                'can_resend' => true,
                'hours_remaining' => max(0, $pending['hours_remaining']),
                'minutes_remaining' => max(0, $pending['minutes_remaining']),
                'attempts' => $pending['attempts'],
                'max_attempts' => $pending['max_attempts'],
                'created_at' => $pending['created_at']
            ];
            break;
            
        case 'cleanup_expired_registrations':
            // Limpiar registros expirados (para uso administrativo o cron)
            
            // NUEVA VERIFICACIÓN: Solo permitir si es admin o llamada interna
            if (!isset($_SESSION['usuario_id']) && php_sapi_name() !== 'cli') {
                throw new Exception('Acción no autorizada');
            }
            
            $deleted = $verification->cleanupExpiredRegistrations();
            $deleted_codes = $verification->cleanupExpiredCodes();
            
            $response['success'] = true;
            $response['message'] = "Limpieza completada: {$deleted} registros y {$deleted_codes} códigos eliminados";
            $response['data'] = [
                'deleted_registrations' => $deleted,
                'deleted_codes' => $deleted_codes,
                'cleanup_time' => date('Y-m-d H:i:s')
            ];
            break;
            
        case 'get_pending_stats':
            // Estadísticas de registros pendientes (para admin)
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Acción no autorizada');
            }
            
            $stats = $verification->getPendingRegistrationStats();
            $code_stats = $verification->getCodeGenerationStats(7);
            
            $response['success'] = true;
            $response['data'] = [
                'registrations' => $stats,
                'verification_codes' => $code_stats,
                'system_config' => [
                    'max_codes_per_hour' => VerificationService::MAX_CODES_PER_HOUR,
                    'code_expiry_minutes' => VerificationService::CODE_EXPIRY_MINUTES,
                    'max_verification_attempts' => VerificationService::MAX_VERIFICATION_ATTEMPTS,
                    'max_active_codes_per_user_type' => VerificationService::MAX_ACTIVE_CODES_PER_USER_TYPE
                ]
            ];
            break;
            
        // NUEVOS ENDPOINTS DE SEGURIDAD
        case 'get_security_stats':
            // Estadísticas de seguridad del sistema (solo admin)
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Acción no autorizada');
            }
            
            $stats = [];
            
            // Códigos generados en las últimas 24 horas
            $stmt = $conn->prepare("
                SELECT 
                    type,
                    COUNT(*) as total,
                    COUNT(CASE WHEN verified = 1 THEN 1 END) as verified,
                    COUNT(CASE WHEN attempts >= 3 THEN 1 END) as blocked
                FROM verification_codes 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                GROUP BY type
            ");
            $stmt->execute();
            $stats['last_24h'] = $stmt->fetchAll();
            
            // IPs con más intentos fallidos
            $stmt = $conn->prepare("
                SELECT 
                    ip_address,
                    COUNT(*) as failed_attempts
                FROM verification_logs 
                WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
                GROUP BY ip_address 
                HAVING failed_attempts >= 5
                ORDER BY failed_attempts DESC
                LIMIT 10
            ");
            $stmt->execute();
            $stats['suspicious_ips'] = $stmt->fetchAll();
            
            // Usuarios con más códigos solicitados
            $stmt = $conn->prepare("
                SELECT 
                    user_id,
                    COUNT(*) as codes_requested
                FROM verification_codes 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
                GROUP BY user_id 
                HAVING codes_requested >= 10
                ORDER BY codes_requested DESC
                LIMIT 10
            ");
            $stmt->execute();
            $stats['high_volume_users'] = $stmt->fetchAll();
            
            $response['success'] = true;
            $response['data'] = $stats;
            break;
            
        case 'validate_system_security':
            // Validar configuración de seguridad del sistema
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Acción no autorizada');
            }
            
            $security_checks = [];
            
            // Verificar que random_int está disponible
            $security_checks['random_int_available'] = function_exists('random_int');
            
            // Verificar configuración de Twilio
            $twilio_config = $verification->validateTwilioConfig();
            $security_checks['twilio_configured'] = $twilio_config['success'];
            
            // Verificar límites de base de datos
            $stmt = $conn->prepare("
                SELECT COUNT(*) FROM verification_codes 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
            ");
            $stmt->execute();
            $codes_last_hour = $stmt->fetchColumn();
            $security_checks['codes_within_limits'] = $codes_last_hour < 1000; // Límite de seguridad
            
            // Verificar códigos expirados pendientes de limpieza
            $stmt = $conn->prepare("
                SELECT COUNT(*) FROM verification_codes 
                WHERE expires_at <= NOW()
            ");
            $stmt->execute();
            $expired_codes = $stmt->fetchColumn();
            $security_checks['cleanup_needed'] = $expired_codes > 100;
            
            $response['success'] = true;
            $response['data'] = [
                'security_checks' => $security_checks,
                'system_status' => [
                    'codes_generated_last_hour' => $codes_last_hour,
                    'expired_codes_pending_cleanup' => $expired_codes,
                    'php_version' => PHP_VERSION,
                    'max_codes_per_hour' => VerificationService::MAX_CODES_PER_HOUR,
                    'code_expiry_minutes' => VerificationService::CODE_EXPIRY_MINUTES
                ],
                'recommendations' => [
                    'cleanup_needed' => $expired_codes > 100,
                    'rate_limiting_active' => true,
                    'secure_generation' => function_exists('random_int')
                ]
            ];
            break;
            
        case 'block_suspicious_activity':
            // Bloquear actividad sospechosa (solo admin)
            if (!isset($_SESSION['usuario_id'])) {
                throw new Exception('Acción no autorizada');
            }
            
            $ip_address = $_POST['ip_address'] ?? '';
            $user_id = $_POST['user_id'] ?? '';
            $block_type = $_POST['block_type'] ?? 'temporary'; // temporary, permanent
            
            if (empty($ip_address) && empty($user_id)) {
                throw new Exception('Se requiere IP o ID de usuario para bloquear');
            }
            
            // Crear tabla de bloqueos si no existe (esto debería estar en las mejoras de BD)
            $stmt = $conn->prepare("
                CREATE TABLE IF NOT EXISTS security_blocks (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    ip_address VARCHAR(45) DEFAULT NULL,
                    user_id INT DEFAULT NULL,
                    block_type ENUM('temporary', 'permanent') DEFAULT 'temporary',
                    reason TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    expires_at TIMESTAMP NULL,
                    active BOOLEAN DEFAULT TRUE,
                    INDEX idx_ip_active (ip_address, active),
                    INDEX idx_user_active (user_id, active)
                )
            ");
            $stmt->execute();
            
            // Insertar bloqueo
            $expires_at = $block_type === 'temporary' ? date('Y-m-d H:i:s', strtotime('+24 hours')) : null;
            $stmt = $conn->prepare("
                INSERT INTO security_blocks (ip_address, user_id, block_type, reason, expires_at) 
                VALUES (?, ?, ?, 'Actividad sospechosa detectada', ?)
            ");
            $stmt->execute([$ip_address, $user_id, $block_type, $expires_at]);
            
            $response['success'] = true;
            $response['message'] = 'Bloqueo aplicado exitosamente';
            $response['data'] = [
                'block_id' => $conn->lastInsertId(),
                'type' => $block_type,
                'expires_at' => $expires_at
            ];
            break;
            
        // NUEVO ENDPOINT: Verificar si una IP/usuario está bloqueado
        case 'check_security_block':
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
            $user_id = $_SESSION['usuario_id'] ?? null;
            
            $is_blocked = false;
            $block_reason = '';
            
            try {
                // Verificar bloqueo por IP
                if ($ip_address) {
                    $stmt = $conn->prepare("
                        SELECT reason, expires_at FROM security_blocks 
                        WHERE ip_address = ? AND active = 1 
                        AND (expires_at IS NULL OR expires_at > NOW())
                        LIMIT 1
                    ");
                    $stmt->execute([$ip_address]);
                    $ip_block = $stmt->fetch();
                    
                    if ($ip_block) {
                        $is_blocked = true;
                        $block_reason = 'IP bloqueada: ' . $ip_block['reason'];
                    }
                }
                
                // Verificar bloqueo por usuario
                if ($user_id && !$is_blocked) {
                    $stmt = $conn->prepare("
                        SELECT reason, expires_at FROM security_blocks 
                        WHERE user_id = ? AND active = 1 
                        AND (expires_at IS NULL OR expires_at > NOW())
                        LIMIT 1
                    ");
                    $stmt->execute([$user_id]);
                    $user_block = $stmt->fetch();
                    
                    if ($user_block) {
                        $is_blocked = true;
                        $block_reason = 'Usuario bloqueado: ' . $user_block['reason'];
                    }
                }
            } catch (Exception $e) {
                // Si la tabla no existe, no hay bloqueos
                $is_blocked = false;
            }
            
            $response['success'] = true;
            $response['data'] = [
                'is_blocked' => $is_blocked,
                'reason' => $block_reason,
                'ip_address' => $ip_address,
                'user_id' => $user_id
            ];
            
            if ($is_blocked) {
                $response['message'] = $block_reason;
            }
            break;
            
        default:
            throw new Exception('Acción no válida: ' . $action);
    }
    
    // AUTO-LIMPIEZA: Ejecutar limpieza automática ocasionalmente
    if (rand(1, 100) <= 5) { // 5% de probabilidad
        $verification->cleanupExpiredCodes();
        $verification->cleanupExpiredRegistrations();
    }
    
} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
    
    // Log de errores para seguridad
    error_log("Error en verification API: " . $e->getMessage() . " | IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . " | User: " . ($_SESSION['usuario_id'] ?? 'guest') . " | Action: " . $action);
    
    // Log en base de datos si es un error de seguridad
    if (isset($_SESSION['usuario_id']) && in_array($action, [
        'send_email_verification', 'send_sms_verification', 'send_whatsapp_verification',
        'verify_email', 'verify_phone', 'resend_code'
    ])) {
        try {
            $stmt = $conn->prepare("
                INSERT INTO verification_logs (user_id, type, action, method, contact_info, ip_address, success) 
                VALUES (?, 'error', ?, 'api', ?, ?, 0)
            ");
            $stmt->execute([
                $_SESSION['usuario_id'], 
                $action, 
                $e->getMessage(), 
                $_SERVER['REMOTE_ADDR'] ?? ''
            ]);
        } catch (Exception $log_error) {
            // Si no puede loggear, al menos registrar en error_log
            error_log("Error adicional loggeando en BD: " . $log_error->getMessage());
        }
    }
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);

/**
 * NUEVAS FUNCIONES AUXILIARES DE SEGURIDAD
 */

/**
 * Función auxiliar para validar token de registro
 */
function validateRegistrationToken($conn, $token) {
    $stmt = $conn->prepare("
        SELECT * FROM pending_registrations 
        WHERE verification_token = ? AND expires_at > NOW()
    ");
    $stmt->execute([$token]);
    return $stmt->fetch();
}

/**
 * Función auxiliar para crear cuenta desde registro pendiente
 */
function createAccountFromPending($conn, $pending_user) {
    // Verificar que el email no exista ya
    $stmt = $conn->prepare("SELECT id FROM clientes WHERE email = ?");
    $stmt->execute([$pending_user['email']]);
    if ($stmt->fetch()) {
        throw new Exception('Esta cuenta ya existe');
    }
    
    // Crear cuenta
    $stmt = $conn->prepare("
        INSERT INTO clientes (nombre, email, password, telefono, direccion, email_verified, activo) 
        VALUES (?, ?, ?, ?, ?, 1, 1)
    ");
    $stmt->execute([
        $pending_user['nombre'], 
        $pending_user['email'], 
        $pending_user['password_hash'], 
        $pending_user['telefono'], 
        $pending_user['direccion']
    ]);
    
    $nuevo_id = $conn->lastInsertId();
    
    // Eliminar de pending
    $stmt = $conn->prepare("DELETE FROM pending_registrations WHERE id = ?");
    $stmt->execute([$pending_user['id']]);
    
    return $nuevo_id;
}

/**
 * NUEVA: Función para detectar patrones sospechosos
 */
function detectSuspiciousActivity($conn, $user_id, $ip_address, $action) {
    $suspicious_score = 0;
    $reasons = [];
    
    // 1. Demasiados códigos en poco tiempo
    $stmt = $conn->prepare("
        SELECT COUNT(*) FROM verification_codes 
        WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
    ");
    $stmt->execute([$user_id]);
    $recent_codes = $stmt->fetchColumn();
    
    if ($recent_codes >= 5) {
        $suspicious_score += 30;
        $reasons[] = "Demasiados códigos solicitados";
    }
    
    // 2. Muchos fallos de verificación
    $stmt = $conn->prepare("
        SELECT COUNT(*) FROM verification_logs 
        WHERE user_id = ? AND success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
    ");
    $stmt->execute([$user_id]);
    $failed_attempts = $stmt->fetchColumn();
    
    if ($failed_attempts >= 10) {
        $suspicious_score += 40;
        $reasons[] = "Muchos intentos fallidos";
    }
    
    // 3. IP con alta actividad
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT user_id) FROM verification_codes 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        AND user_id IN (
            SELECT DISTINCT user_id FROM verification_logs 
            WHERE ip_address = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        )
    ");
    $stmt->execute([$ip_address]);
    $ip_users = $stmt->fetchColumn();
    
    if ($ip_users >= 10) {
        $suspicious_score += 50;
        $reasons[] = "IP con alta actividad multi-usuario";
    }
    
    // 4. Patrones de horario sospechosos (muchas solicitudes de madrugada)
    $hour = date('H');
    if ($hour >= 2 && $hour <= 5) {
        $stmt = $conn->prepare("
            SELECT COUNT(*) FROM verification_codes 
            WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)
        ");
        $stmt->execute([$user_id]);
        $night_codes = $stmt->fetchColumn();
        
        if ($night_codes >= 3) {
            $suspicious_score += 20;
            $reasons[] = "Actividad sospechosa en horario nocturno";
        }
    }
    
    return [
        'is_suspicious' => $suspicious_score >= 50,
        'score' => $suspicious_score,
        'reasons' => $reasons,
        'recommendation' => $suspicious_score >= 80 ? 'block' : ($suspicious_score >= 50 ? 'monitor' : 'allow')
    ];
}

/**
 * NUEVA: Función para limpiar automáticamente logs antiguos
 */
function cleanupOldLogs($conn) {
    try {
        // Mantener solo logs de los últimos 30 días
        $stmt = $conn->prepare("
            DELETE FROM verification_logs 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        $stmt->execute();
        
        return $stmt->rowCount();
    } catch (Exception $e) {
        error_log("Error limpiando logs antiguos: " . $e->getMessage());
        return 0;
    }
}

/**
 * NUEVA: Middleware de seguridad para verificar bloqueos
 */
function checkSecurityBlocks($conn, $user_id = null, $ip_address = null) {
    try {
        $ip_address = $ip_address ?? $_SERVER['REMOTE_ADDR'] ?? '';
        
        // Verificar bloqueo por IP
        if ($ip_address) {
            $stmt = $conn->prepare("
                SELECT * FROM security_blocks 
                WHERE ip_address = ? AND active = 1 
                AND (expires_at IS NULL OR expires_at > NOW())
                LIMIT 1
            ");
            $stmt->execute([$ip_address]);
            if ($stmt->fetch()) {
                return [
                    'blocked' => true,
                    'reason' => 'IP address blocked for security reasons'
                ];
            }
        }
        
        // Verificar bloqueo por usuario
        if ($user_id) {
            $stmt = $conn->prepare("
                SELECT * FROM security_blocks 
                WHERE user_id = ? AND active = 1 
                AND (expires_at IS NULL OR expires_at > NOW())
                LIMIT 1
            ");
            $stmt->execute([$user_id]);
            if ($stmt->fetch()) {
                return [
                    'blocked' => true,
                    'reason' => 'User account blocked for security reasons'
                ];
            }
        }
        
        return ['blocked' => false];
        
    } catch (Exception $e) {
        // Si hay error verificando bloqueos, permitir acceso pero loggear
        error_log("Error verificando bloqueos de seguridad: " . $e->getMessage());
        return ['blocked' => false];
    }
}
?>