<?php
// config/verification.php - Sistema de Verificación COMPLETO
// Las credenciales SMTP se configuran en: backend/config/app.php
require_once __DIR__ . '/app.php';
// require_once __DIR__ . '/twilio_service.php'; // 👈 Removido por el usuario

class VerificationService {
    private $conn;
    private $twilio = null; // Removido por el usuario
    
    // Configuración SMTP — viene de app.php
    private $smtp_config = [
        'host'       => SMTP_HOST,
        'port'       => SMTP_PORT,
        'username'   => SMTP_USERNAME,
        'password'   => SMTP_PASSWORD,
        'encryption' => SMTP_ENCRYPTION,
        'from_email' => SMTP_FROM_EMAIL,
        'from_name'  => SMTP_FROM_NAME,
    ];
    
    // Configuración de seguridad
    const MAX_CODES_PER_HOUR = 5;
    const MAX_VERIFICATION_ATTEMPTS = 3;
    const CODE_EXPIRY_MINUTES = 15;
    const MAX_ACTIVE_CODES_PER_USER_TYPE = 2;
    
    public function __construct($database_connection) {
        $this->conn = $database_connection;
        // Twilio removido por el usuario
        $this->twilio = null;
    }
    
    /**
     * NUEVO: Generar código seguro y único garantizado
     */
    private function generateUniqueSecureCode($user_id, $type, $length = 6) {
        $max_attempts = 15; // Aumentamos intentos para garantizar unicidad
        
        // Limpiar códigos antiguos primero
        $this->cleanupOldCodes($user_id, $type);
        
        for ($attempt = 0; $attempt < $max_attempts; $attempt++) {
            // Usar random_int (PHP 7+) que es criptográficamente seguro
            if (function_exists('random_int')) {
                $min = pow(10, $length - 1); // 100000 para 6 dígitos
                $max = pow(10, $length) - 1; // 999999 para 6 dígitos
                $code = random_int($min, $max);
            } else {
                // Fallback más seguro para PHP < 7
                $bytes = openssl_random_pseudo_bytes(4);
                $code = abs(unpack('l', $bytes)[1]) % 900000 + 100000;
            }
            
            $code_string = str_pad($code, $length, '0', STR_PAD_LEFT);
            
            // Verificar unicidad GLOBAL (no solo por usuario)
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) FROM verification_codes 
                WHERE code = ? AND expires_at > NOW() AND verified = 0
            ");
            $stmt->execute([$code_string]);
            
            if ($stmt->fetchColumn() == 0) {
                return $code_string; // Código único encontrado
            }
            
            // Log de colisión para monitoreo
            error_log("Colisión de código detectada: {$code_string} (intento {$attempt})");
        }
        
        // Fallback con timestamp + microsegundos si no encuentra único
        $timestamp = substr(microtime(true) * 1000000, -6);
        return str_pad($timestamp, $length, '0', STR_PAD_LEFT);
    }
    
    /**
     * NUEVO: Limpiar códigos antiguos para evitar acumulación
     */
    private function cleanupOldCodes($user_id, $type) {
        try {
            // Eliminar códigos expirados o verificados
            $stmt = $this->conn->prepare("
                DELETE FROM verification_codes 
                WHERE user_id = ? AND type = ? 
                AND (expires_at <= NOW() OR verified = 1)
            ");
            $stmt->execute([$user_id, $type]);
            
            // Limitar códigos activos por usuario/tipo (máximo 2)
            $stmt = $this->conn->prepare("
                DELETE FROM verification_codes 
                WHERE user_id = ? AND type = ? AND verified = 0 
                AND id NOT IN (
                    SELECT * FROM (
                        SELECT id FROM verification_codes 
                        WHERE user_id = ? AND type = ? AND verified = 0 
                        ORDER BY created_at DESC 
                        LIMIT 2
                    ) AS latest_codes
                )
            ");
            $stmt->execute([$user_id, $type, $user_id, $type]);
            
        } catch (Exception $e) {
            error_log("Error limpiando códigos: " . $e->getMessage());
        }
    }
    
    /**
     * NUEVO: Verificar rate limiting para evitar spam
     */
    private function checkRateLimit($user_id, $type, $max_per_hour = self::MAX_CODES_PER_HOUR) {
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) FROM verification_codes 
            WHERE user_id = ? AND type = ? 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        $stmt->execute([$user_id, $type]);
        
        return $stmt->fetchColumn() < $max_per_hour;
    }
    
    /**
     * ACTUALIZADO: Enviar código de verificación por email
     */
    public function sendEmailVerification($user_id, $email) {
        try {
            // Verificar rate limiting
            if (!$this->checkRateLimit($user_id, 'email_verification')) {
                throw new Exception('Has alcanzado el límite de códigos por hora.');
            }
            
            // Generar código único y seguro
            $codigo = $this->generateUniqueSecureCode($user_id, 'email_verification');
            $expires_at = date('Y-m-d H:i:s', strtotime('+' . self::CODE_EXPIRY_MINUTES . ' minutes'));
            
            // Guardar código
            $stmt = $this->conn->prepare("
                INSERT INTO verification_codes (user_id, type, code, email, expires_at, created_at) 
                VALUES (?, 'email_verification', ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                code = VALUES(code), 
                expires_at = VALUES(expires_at), 
                attempts = 0,
                created_at = NOW()
            ");
            $stmt->execute([$user_id, $codigo, $email, $expires_at]);
            
            // Log de auditoría
            error_log("Código de verificación email generado para usuario {$user_id}: " . maskEmail($email));
            
            // Enviar email REAL
            return $this->sendEmail($email, $codigo, 'email_verification');
            
        } catch (Exception $e) {
            error_log("Error enviando verificación email: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * NUEVO: Enviar email de verificación para registro
     */
    public function sendRegistrationVerificationEmail($email, $name, $verification_token) {
        try {
            $subject = 'Verifica tu cuenta - <?php echo BIDA_NOMBRE; ?>';
            $message = $this->getRegistrationVerificationTemplate($verification_token, $name);
            
            return $this->sendEmailWithPHPMailer($email, $subject, $message);
            
        } catch (Exception $e) {
            error_log("Error enviando verificación de registro: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * NUEVO: Enviar código de 6 dígitos para registro pendiente
     */
    public function sendPendingRegistrationCode($pending_id, $email, $nombre) {
        try {
            // Generar código de 6 dígitos seguro
            $codigo = $this->generateUniqueRegistrationCode();
            
            // Actualizar el registro pendiente con el código
            $stmt = $this->conn->prepare("
                UPDATE pending_registrations 
                SET verification_token = ? 
                WHERE id = ?
            ");
            $stmt->execute([$codigo, $pending_id]);
            
            // Enviar email con el código
            return $this->sendRegistrationVerificationCode($email, $nombre, $codigo);
            
        } catch (Exception $e) {
            error_log("Error enviando código de registro pendiente: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * NUEVO: Generar código único para registros pendientes
     */
    private function generateUniqueRegistrationCode($length = 6) {
        $max_attempts = 10;
        
        for ($attempt = 0; $attempt < $max_attempts; $attempt++) {
            if (function_exists('random_int')) {
                $min = pow(10, $length - 1);
                $max = pow(10, $length) - 1;
                $code = random_int($min, $max);
            } else {
                $code = mt_rand(100000, 999999);
            }
            
            $code_string = str_pad($code, $length, '0', STR_PAD_LEFT);
            
            // Verificar que no existe en pending_registrations
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) FROM pending_registrations 
                WHERE verification_token = ? AND expires_at > NOW()
            ");
            $stmt->execute([$code_string]);
            
            if ($stmt->fetchColumn() == 0) {
                return $code_string;
            }
        }
        
        // Fallback
        return substr(time(), -6);
    }
    
    /**
     * NUEVO: Enviar email con código de 6 dígitos para registro
     */
    public function sendRegistrationVerificationCode($email, $nombre, $codigo) {
        try {
            $subject = 'Código de verificación - <?php echo BIDA_NOMBRE; ?>';
            $message = $this->getRegistrationCodeTemplate($codigo, $nombre);
            
            return $this->sendEmailWithPHPMailer($email, $subject, $message);
            
        } catch (Exception $e) {
            error_log("Error enviando código de verificación de registro: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * ACTUALIZADO: Enviar código de recuperación de contraseña por email
     */
    public function sendPasswordResetEmail($user_id, $email, $user_name = '') {
        try {
            // Verificar rate limiting
            if (!$this->checkRateLimit($user_id, 'password_reset')) {
                throw new Exception('Has alcanzado el límite de códigos por hora. Intenta más tarde.');
            }
            
            // Generar código único y seguro
            $codigo = $this->generateUniqueSecureCode($user_id, 'password_reset');
            $expires_at = date('Y-m-d H:i:s', strtotime('+' . self::CODE_EXPIRY_MINUTES . ' minutes'));
            
            // Guardar código en base de datos
            $stmt = $this->conn->prepare("
                INSERT INTO verification_codes (user_id, type, code, email, expires_at, created_at) 
                VALUES (?, 'password_reset', ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                code = VALUES(code), 
                expires_at = VALUES(expires_at), 
                attempts = 0,
                created_at = NOW()
            ");
            $stmt->execute([$user_id, $codigo, $email, $expires_at]);
            
            // Log de auditoría
            error_log("Código de recuperación generado para usuario {$user_id}: " . maskEmail($email));
            
            // Enviar email de recuperación
            return $this->sendEmail($email, $codigo, 'password_reset', $user_name);
            
        } catch (Exception $e) {
            error_log("Error enviando recuperación de contraseña: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Enviar email de confirmación de reset exitoso
     */
    public function sendPasswordResetConfirmation($email, $user_name = '') {
        try {
            return $this->sendEmail($email, '', 'password_reset_confirmation', $user_name);
        } catch (Exception $e) {
            error_log("Error enviando confirmación de reset: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * ACTUALIZADO: Enviar código por SMS usando TwilioService
     */
    public function sendSMSVerification($user_id, $phone) {
        // Twilio removido por el usuario
        error_log("SMS no disponible - Twilio removido");
        return false;
    }
    
    /**
     * ACTUALIZADO: Enviar código de recuperación de contraseña por SMS
     */
    public function sendPasswordResetSMS($user_id, $phone) {
        // Twilio removido por el usuario
        return false;
    }
    
    /**
     * ACTUALIZADO: Enviar código por WhatsApp usando TwilioService
     */
    public function sendWhatsAppVerification($user_id, $phone) {
        // Twilio removido por el usuario
        return false;
    }
    
    /**
     * ACTUALIZADO: Enviar código de recuperación de contraseña por WhatsApp
     */
    public function sendPasswordResetWhatsApp($user_id, $phone) {
        // Twilio removido por el usuario
        return false;
    }
    
    /**
     * Verificar código ingresado
     */
    public function verifyCode($user_id, $code, $type) {
        try {
            // Buscar código válido
            $stmt = $this->conn->prepare("
                SELECT * FROM verification_codes 
                WHERE user_id = ? AND type = ? AND code = ? 
                AND expires_at > NOW() AND verified = 0 AND attempts < ?
            ");
            $stmt->execute([$user_id, $type, $code, self::MAX_VERIFICATION_ATTEMPTS]);
            $verification = $stmt->fetch();
            
            if (!$verification) {
                // Incrementar intentos fallidos
                $stmt = $this->conn->prepare("
                    UPDATE verification_codes 
                    SET attempts = attempts + 1 
                    WHERE user_id = ? AND type = ? AND code = ?
                ");
                $stmt->execute([$user_id, $type, $code]);
                return false;
            }
            
            // Marcar como verificado
            $stmt = $this->conn->prepare("
                UPDATE verification_codes 
                SET verified = 1, verified_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$verification['id']]);
            
            // Actualizar estado del usuario según el tipo
            if ($type === 'email_verification') {
                $stmt = $this->conn->prepare("UPDATE clientes SET email_verified = 1 WHERE id = ?");
                $stmt->execute([$user_id]);
            } elseif (in_array($type, ['phone_verification', 'whatsapp_verification'])) {
                $stmt = $this->conn->prepare("UPDATE clientes SET phone_verified = 1 WHERE id = ?");
                $stmt->execute([$user_id]);
            }
            // Para password_reset no actualizamos estado del usuario, solo validamos el código
            
            return true;
            
        } catch (Exception $e) {
            error_log("Error verificando código: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Validar token de verificación de registro
     */
    public function validateRegistrationToken($token) {
        try {
            $stmt = $this->conn->prepare("
                SELECT * FROM pending_registrations 
                WHERE verification_token = ? AND expires_at > NOW()
            ");
            $stmt->execute([$token]);
            return $stmt->fetch();
        } catch (Exception $e) {
            error_log("Error validando token: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * NUEVO: Función para limpiar códigos expirados (ejecutar periódicamente)
     */
    public function cleanupExpiredCodes() {
        try {
            $stmt = $this->conn->prepare("
                DELETE FROM verification_codes 
                WHERE expires_at <= NOW() 
                OR (verified = 1 AND verified_at < DATE_SUB(NOW(), INTERVAL 1 HOUR))
                OR created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $stmt->execute();
            
            $deleted = $stmt->rowCount();
            if ($deleted > 0) {
                error_log("Limpieza automática: {$deleted} códigos eliminados");
            }
            
            return $deleted;
        } catch (Exception $e) {
            error_log("Error en limpieza automática: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Limpiar registros expirados
     */
    public function cleanupExpiredRegistrations() {
        try {
            $stmt = $this->conn->prepare("
                DELETE FROM pending_registrations 
                WHERE expires_at <= NOW() OR created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $result = $stmt->execute();
            $deleted = $stmt->rowCount();
            
            error_log("Limpieza de registros expirados: {$deleted} registros eliminados");
            return $deleted;
            
        } catch (Exception $e) {
            error_log("Error limpiando registros expirados: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Obtener estadísticas de registros pendientes
     */
    public function getPendingRegistrationStats() {
        try {
            $stats = [];
            
            // Total pendientes
            $stmt = $this->conn->prepare("SELECT COUNT(*) as total FROM pending_registrations WHERE expires_at > NOW()");
            $stmt->execute();
            $stats['total_pending'] = $stmt->fetchColumn();
            
            // Pendientes por día
            $stmt = $this->conn->prepare("
                SELECT DATE(created_at) as fecha, COUNT(*) as cantidad 
                FROM pending_registrations 
                WHERE expires_at > NOW() AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                GROUP BY DATE(created_at) 
                ORDER BY fecha DESC
            ");
            $stmt->execute();
            $stats['by_day'] = $stmt->fetchAll();
            
            // Expirados hoy
            $stmt = $this->conn->prepare("
                SELECT COUNT(*) as total 
                FROM pending_registrations 
                WHERE DATE(expires_at) = CURDATE() AND expires_at <= NOW()
            ");
            $stmt->execute();
            $stats['expired_today'] = $stmt->fetchColumn();
            
            return $stats;
            
        } catch (Exception $e) {
            error_log("Error obteniendo estadísticas: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * NUEVO: Obtener estadísticas de códigos generados
     */
    public function getCodeGenerationStats($days = 7) {
        try {
            $stmt = $this->conn->prepare("
                SELECT 
                    type,
                    COUNT(*) as total_generated,
                    COUNT(CASE WHEN verified = 1 THEN 1 END) as verified_count,
                    COUNT(CASE WHEN attempts >= 3 THEN 1 END) as blocked_count,
                    AVG(attempts) as avg_attempts,
                    DATE(created_at) as date
                FROM verification_codes 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY type, DATE(created_at)
                ORDER BY date DESC, type
            ");
            $stmt->execute([$days]);
            
            return $stmt->fetchAll();
        } catch (Exception $e) {
            error_log("Error obteniendo estadísticas: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * ACTUALIZADO: Reenviar código (genera uno nuevo)
     */
    public function resendVerification($user_id, $type) {
        try {
            // Obtener información del usuario
            $stmt = $this->conn->prepare("SELECT email, telefono FROM clientes WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
            
            if (!$user) {
                return false;
            }
            
            // Reenviar según el tipo
            switch ($type) {
                case 'email_verification':
                    return $this->sendEmailVerification($user_id, $user['email']);
                    
                case 'phone_verification':
                    return $this->sendSMSVerification($user_id, $user['telefono']);
                    
                case 'whatsapp_verification':
                    return $this->sendWhatsAppVerification($user_id, $user['telefono']);
                    
                case 'password_reset':
                    // Para password reset, necesitamos saber si es email, SMS o WhatsApp
                    // Por defecto intentamos email
                    return $this->sendPasswordResetEmail($user_id, $user['email']);
                    
                default:
                    return false;
            }
            
        } catch (Exception $e) {
            error_log("Error reenviando código: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * NUEVO: Obtener estadísticas de Twilio
     */
    public function getTwilioStats($start_date = null, $end_date = null) {
        return ['success' => false, 'error' => 'Twilio removido'];
    }
    
    /**
     * NUEVO: Validar configuración de Twilio
     */
    public function validateTwilioConfig() {
        return ['success' => false, 'error' => 'Twilio removido'];
    }
    
    /**
     * NUEVO: Obtener estado de mensaje SMS/WhatsApp
     */
    public function getMessageStatus($message_sid) {
        return ['success' => false, 'error' => 'Twilio removido'];
    }
    
    /**
     * NUEVO: Método público para verificar rate limiting
     */
    public function checkRateLimitPublic($user_id, $type, $max_per_hour = self::MAX_CODES_PER_HOUR) {
        return $this->checkRateLimit($user_id, $type, $max_per_hour);
    }
    
    // ================================
    // MÉTODOS PRIVADOS PARA EMAILS
    // ================================
    
    /**
     * Enviar email usando Gmail SMTP
     */
    private function sendEmail($to_email, $codigo, $type, $user_name = '') {
        $subject = '';
        $message = '';
        
        switch ($type) {
            case 'email_verification':
                $subject = 'Verificar tu correo - <?php echo BIDA_NOMBRE; ?>';
                $message = $this->getEmailVerificationTemplate($codigo);
                break;
                
            case 'email_change':
                $subject = 'Confirmar cambio de correo - <?php echo BIDA_NOMBRE; ?>';
                $message = $this->getEmailChangeTemplate($codigo);
                break;
                
            case 'password_reset':
                $subject = 'Recuperar tu contraseña - <?php echo BIDA_NOMBRE; ?>';
                $message = $this->getPasswordResetTemplate($codigo, $user_name);
                break;
                
            case 'password_reset_confirmation':
                $subject = 'Contraseña actualizada - <?php echo BIDA_NOMBRE; ?>';
                $message = $this->getPasswordResetConfirmationTemplate($user_name);
                break;
        }
        
        return $this->sendEmailWithPHPMailer($to_email, $subject, $message);
    }
    
    /**
     * Enviar email con PHPMailer
     */
    private function sendEmailWithPHPMailer($to_email, $subject, $message) {
        try {
            require_once __DIR__ . '/../vendor/autoload.php';
            
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            
            // Configuración SMTP
            $mail->isSMTP();
            $mail->Host = $this->smtp_config['host'];
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtp_config['username'];
            $mail->Password = $this->smtp_config['password'];
            $mail->SMTPSecure = $this->smtp_config['encryption'];
            $mail->Port = $this->smtp_config['port'];
            $mail->CharSet = 'UTF-8';
            
            // Remitente y destinatario
            $mail->setFrom($this->smtp_config['from_email'], $this->smtp_config['from_name']);
            $mail->addAddress($to_email);
            
            // Contenido
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $message;
            
            $mail->send();
            return true;
            
        } catch (Exception $e) {
            error_log("Error con PHPMailer: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Limpiar número de teléfono para formato internacional
     */
    private function cleanPhoneNumber($phone) {
        // Remover caracteres no numéricos
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Si empieza con 52 (México), mantenerlo
        if (substr($phone, 0, 2) === '52') {
            return '+' . $phone;
        }
        
        // Si es número mexicano de 10 dígitos, agregar +52
        if (strlen($phone) === 10) {
            return '+52' . $phone;
        }
        
        // Si ya tiene código de país, agregar +
        if (strlen($phone) > 10) {
            return '+' . $phone;
        }
        
        return '+52' . $phone; // Por defecto México
    }
    
    // ================================
    // TEMPLATES DE EMAILS
    // ================================
    
    /**
     * Template de email para verificación de registro con enlace
     */
    private function getRegistrationVerificationTemplate($verification_token, $user_name = '') {
        $nombre_saludo = !empty($user_name) ? $user_name : 'Usuario';
        $verification_link = SITE_URL . "/verify_registration.php?token=" . $verification_token;
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
                .container { background: white; padding: 30px; border-radius: 15px; max-width: 600px; margin: 0 auto; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; }
                .logo { color: #667eea; font-size: 24px; font-weight: bold; margin-bottom: 10px; }
                .btn-verify { background: linear-gradient(45deg, #667eea, #764ba2); color: white; padding: 15px 30px; text-decoration: none; border-radius: 10px; font-weight: bold; display: inline-block; margin: 20px 0; }
                .btn-verify:hover { color: white; text-decoration: none; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; border-top: 1px solid #eee; padding-top: 20px; }
                .warning { background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 15px; margin: 20px 0; color: #856404; }
                .token-display { background: #f8f9fa; border: 2px dashed #dee2e6; border-radius: 8px; padding: 15px; margin: 20px 0; text-align: center; font-family: monospace; font-size: 14px; word-break: break-all; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <div class='logo'><?php echo BIDA_NOMBRE; ?></div>
                    <h1 style='color: #333; margin: 0;'>Bienvenido/a {$nombre_saludo}</h1>
                    <p style='color: #666; margin: 10px 0 0 0;'>Solo falta verificar tu cuenta</p>
                </div>
                
                <p>Gracias por registrarte en <?php echo BIDA_NOMBRE; ?>. Para completar tu registro y activar tu cuenta, necesitas verificar tu dirección de email.</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$verification_link}' class='btn-verify'>
                        Verificar mi Cuenta
                    </a>
                </div>
                
                <div class='warning'>
                    <strong>Este enlace expira en 24 horas.</strong><br>
                    Si no verificas tu cuenta en este tiempo, tendrás que registrarte nuevamente.
                </div>
                
                <p><strong>¿No puedes hacer clic en el botón?</strong><br>
                Copia y pega este enlace en tu navegador:</p>
                
                <div class='token-display'>
                    {$verification_link}
                </div>
                
                <p>Una vez verificada tu cuenta, podrás:</p>
                <ul>
                    <li>Iniciar sesión en tu cuenta</li>
                    <li>Realizar compras</li>
                    <li>Rastrear tus pedidos</li>
                    <li>Recibir notificaciones importantes</li>
                    <li>Guardar métodos de pago</li>
                    <li>Gestionar direcciones de envío</li>
                </ul>
                
                <div class='warning'>
                    <strong>¿No solicitaste esta cuenta?</strong><br>
                    Si no te registraste en <?php echo BIDA_NOMBRE; ?>, puedes ignorar este email. No se creará ninguna cuenta sin la verificación.
                </div>
                
                <div class='footer'>
                    <p><strong>Equipo de <?php echo BIDA_NOMBRE; ?></strong></p>
                    <p>\"<?php echo BIDA_SLOGAN; ?>\"</p>
                    <hr style='border: none; border-top: 1px solid #eee; margin: 15px 0;'>
                    <p><small>Este es un email automático, por favor no respondas.<br>
                    Si tienes problemas, contacta nuestro soporte.</small></p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * Template para código de verificación de registro
     */
    private function getRegistrationCodeTemplate($codigo, $nombre = '') {
        $nombre_saludo = !empty($nombre) ? $nombre : 'Usuario';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
                .container { background: white; padding: 30px; border-radius: 15px; max-width: 600px; margin: 0 auto; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; background: linear-gradient(45deg, #667eea, #764ba2); color: white; padding: 20px; border-radius: 10px; }
                .code { background: linear-gradient(45deg, #28a745, #20c997); color: white; padding: 25px; border-radius: 10px; font-size: 36px; font-weight: bold; text-align: center; margin: 30px 0; letter-spacing: 8px; font-family: monospace; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; border-top: 1px solid #eee; padding-top: 20px; }
                .warning { background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 15px; margin: 20px 0; color: #856404; }
                .steps { background: #e3f2fd; border-radius: 8px; padding: 20px; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <div style='font-size: 24px; font-weight: bold; margin-bottom: 10px;'><?php echo BIDA_NOMBRE; ?></div>
                    <h1 style='margin: 0;'>Código de Verificación</h1>
                    <p style='margin: 10px 0 0 0;'>¡Hola {$nombre_saludo}! Solo falta un paso</p>
                </div>
                
                <p>Gracias por registrarte en <?php echo BIDA_NOMBRE; ?>. Para completar tu registro, ingresa el siguiente código de 6 dígitos:</p>
                
                <div class='code'>{$codigo}</div>
                
                <div class='warning'>
                    <strong>Este código expira en 24 horas.</strong><br>
                    Si no verificas tu cuenta en este tiempo, tendrás que registrarte nuevamente.
                </div>
                
                <div class='steps'>
                    <h3 style='color: #1976d2; margin-top: 0;'>Pasos para verificar:</h3>
                    <ol style='line-height: 1.6;'>
                        <li>Ve a la página de verificación</li>
                        <li>Ingresa el código: <strong>{$codigo}</strong></li>
                        <li>¡Listo! Tu cuenta será activada automáticamente</li>
                    </ol>
                </div>
                
                <p>Una vez verificada tu cuenta, podrás:</p>
                <ul>
                    <li>Iniciar sesión con tu email y contraseña</li>
                    <li>Realizar compras</li>
                    <li>Rastrear tus pedidos</li>
                    <li>Recibir notificaciones importantes</li>
                    <li>Guardar métodos de pago</li>
                    <li>Gestionar direcciones de envío</li>
                </ul>
                
                <div class='warning'>
                    <strong>¿No solicitaste esta cuenta?</strong><br>
                    Si no te registraste en <?php echo BIDA_NOMBRE; ?>, puedes ignorar este email. No se creará ninguna cuenta sin la verificación.
                </div>
                
                <div class='footer'>
                    <p><strong>Equipo de <?php echo BIDA_NOMBRE; ?></strong></p>
                    <p>\"<?php echo BIDA_SLOGAN; ?>\"</p>
                    <hr style='border: none; border-top: 1px solid #eee; margin: 15px 0;'>
                    <p><small>Este es un email automático, por favor no respondas.<br>
                    Si tienes problemas, contacta nuestro soporte.</small></p>
                    <p><small>Código generado: " . date('d/m/Y H:i:s') . "</small></p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * Template de email para verificación
     */
    private function getEmailVerificationTemplate($codigo) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
                .container { background: white; padding: 30px; border-radius: 15px; max-width: 600px; margin: 0 auto; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; }
                .logo { color: #667eea; font-size: 24px; font-weight: bold; margin-bottom: 10px; }
                .code { background: linear-gradient(45deg, #667eea, #764ba2); color: white; padding: 20px; border-radius: 10px; font-size: 32px; font-weight: bold; text-align: center; margin: 30px 0; letter-spacing: 4px; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; border-top: 1px solid #eee; padding-top: 20px; }
                .warning { background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 15px; margin: 20px 0; color: #856404; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <div class='logo'><?php echo BIDA_NOMBRE; ?></div>
                    <h1 style='color: #333; margin: 0;'>Verificar tu Email</h1>
                    <p style='color: #666; margin: 10px 0 0 0;'>Confirma tu dirección de correo electrónico</p>
                </div>
                
                <p>Hola. Gracias por registrarte en <?php echo BIDA_NOMBRE; ?>.</p>
                
                <p>Para completar tu registro y activar tu cuenta, por favor ingresa el siguiente código de verificación:</p>
                
                <div class='code'>{$codigo}</div>
                
                <div class='warning'>
                    <strong>Este código expira en " . self::CODE_EXPIRY_MINUTES . " minutos.</strong><br>
                    Si no fuiste tú quien solicitó este código, puedes ignorar este email.
                </div>
                
                <p>Una vez verificado, podrás:</p>
                <ul>
                    <li>Realizar compras</li>
                    <li>Rastrear tus pedidos</li>
                    <li>Recibir notificaciones importantes</li>
                    <li>Guardar métodos de pago</li>
                </ul>
                
                <div class='footer'>
                    <p><strong>Equipo de <?php echo BIDA_NOMBRE; ?></strong></p>
                    <p>\"<?php echo BIDA_SLOGAN; ?>\"</p>
                    <hr style='border: none; border-top: 1px solid #eee; margin: 15px 0;'>
                    <p><small>Este es un email automático, por favor no respondas.<br>
                    Si tienes problemas, contacta nuestro soporte.</small></p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * Template de email para cambio de correo
     */
    private function getEmailChangeTemplate($codigo) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
                .container { background: white; padding: 30px; border-radius: 15px; max-width: 600px; margin: 0 auto; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; }
                .logo { color: #28a745; font-size: 24px; font-weight: bold; margin-bottom: 10px; }
                .code { background: linear-gradient(45deg, #28a745, #20c997); color: white; padding: 20px; border-radius: 10px; font-size: 32px; font-weight: bold; text-align: center; margin: 30px 0; letter-spacing: 4px; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; border-top: 1px solid #eee; padding-top: 20px; }
                .danger { background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; padding: 15px; margin: 20px 0; color: #721c24; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <div class='logo'><?php echo BIDA_NOMBRE; ?></div>
                    <h1 style='color: #333; margin: 0;'>Confirmar Cambio de Email</h1>
                    <p style='color: #666; margin: 10px 0 0 0;'>Verificación de nueva dirección</p>
                </div>
                
                <p>Has solicitado cambiar tu dirección de email en <?php echo BIDA_NOMBRE; ?>.</p>
                
                <p>Para confirmar tu nueva dirección, ingresa el siguiente código:</p>
                
                <div class='code'>{$codigo}</div>
                
                <div class='danger'>
                    <strong>¿No solicitaste este cambio?</strong><br>
                    Si no fuiste tú, contacta inmediatamente a nuestro soporte. Tu cuenta podría estar comprometida.
                </div>
                
                <div class='footer'>
                    <p><strong>Equipo de <?php echo BIDA_NOMBRE; ?></strong></p>
                    <p>\"<?php echo BIDA_SLOGAN; ?>\"</p>
                    <hr style='border: none; border-top: 1px solid #eee; margin: 15px 0;'>
                    <p><small>Este es un email automático, por favor no respondas.</small></p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * Template de email para recuperación de contraseña
     */
    private function getPasswordResetTemplate($codigo, $user_name = '') {
        $nombre_saludo = !empty($user_name) ? $user_name : 'Usuario';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
                .container { background: white; padding: 30px; border-radius: 15px; max-width: 600px; margin: 0 auto; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; }
                .logo { color: #dc3545; font-size: 24px; font-weight: bold; margin-bottom: 10px; }
                .code { background: linear-gradient(45deg, #dc3545, #fd7e14); color: white; padding: 20px; border-radius: 10px; font-size: 32px; font-weight: bold; text-align: center; margin: 30px 0; letter-spacing: 4px; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; border-top: 1px solid #eee; padding-top: 20px; }
                .warning { background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 15px; margin: 20px 0; color: #856404; }
                .security { background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; padding: 15px; margin: 20px 0; color: #721c24; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <div class='logo'><?php echo BIDA_NOMBRE; ?></div>
                    <h1 style='color: #333; margin: 0;'>Recuperar Contraseña</h1>
                    <p style='color: #666; margin: 10px 0 0 0;'>Código de recuperación solicitado</p>
                </div>
                
                <p>Hola <strong>{$nombre_saludo}</strong>,</p>
                
                <p>Recibimos una solicitud para restablecer la contraseña de tu cuenta en <?php echo BIDA_NOMBRE; ?>.</p>
                
                <p>Tu código de recuperación es:</p>
                
                <div class='code'>{$codigo}</div>
                
                <div class='warning'>
                    <strong>Este código expira en " . self::CODE_EXPIRY_MINUTES . " minutos.</strong><br>
                    Úsalo en la página de recuperación para establecer tu nueva contraseña.
                </div>
                
                <div class='security'>
                    <strong>¿No solicitaste esto?</strong><br>
                    Si no fuiste tú quien pidió restablecer la contraseña, ignora este email. 
                    Tu cuenta permanece segura y no se realizarán cambios.
                </div>
                
                <div class='footer'>
                    <p><strong>Equipo de <?php echo BIDA_NOMBRE; ?></strong></p>
                    <p>\"<?php echo BIDA_SLOGAN; ?>\"</p>
                    <hr style='border: none; border-top: 1px solid #eee; margin: 15px 0;'>
                    <p><small>Este es un email automático, por favor no respondas.<br>
                    Si tienes problemas, contacta nuestro soporte.</small></p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * Template de email de confirmación de reset exitoso
     */
    private function getPasswordResetConfirmationTemplate($user_name = '') {
        $nombre_saludo = !empty($user_name) ? $user_name : 'Usuario';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
                .container { background: white; padding: 30px; border-radius: 15px; max-width: 600px; margin: 0 auto; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; }
                .logo { color: #28a745; font-size: 24px; font-weight: bold; margin-bottom: 10px; }
                .success { background: linear-gradient(45deg, #28a745, #20c997); color: white; padding: 20px; border-radius: 10px; text-align: center; margin: 30px 0; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; border-top: 1px solid #eee; padding-top: 20px; }
                .info { background: #d1ecf1; border: 1px solid #bee5eb; border-radius: 8px; padding: 15px; margin: 20px 0; color: #0c5460; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <div class='logo'><?php echo BIDA_NOMBRE; ?></div>
                    <h1 style='color: #333; margin: 0;'>Contraseña Actualizada</h1>
                    <p style='color: #666; margin: 10px 0 0 0;'>Tu contraseña ha sido restablecida exitosamente</p>
                </div>
                
                <div class='success'>
                    <h2 style='margin: 0 0 10px 0;'>Listo</h2>
                    <p style='margin: 0;'>Tu contraseña ha sido actualizada correctamente</p>
                </div>
                
                <p>Hola <strong>{$nombre_saludo}</strong>,</p>
                
                <p>Te confirmamos que la contraseña de tu cuenta en <?php echo BIDA_NOMBRE; ?> ha sido restablecida exitosamente.</p>
                
                <div class='info'>
                    <strong>¿Qué hacer ahora?</strong><br>
                    • Ya puedes iniciar sesión con tu nueva contraseña<br>
                    • Guarda tu contraseña en un lugar seguro<br>
                    • No compartas tu contraseña con nadie
                </div>
                
                <p>Si no realizaste este cambio, contacta inmediatamente a nuestro equipo de soporte.</p>
                
                <div class='footer'>
                    <p><strong>Equipo de <?php echo BIDA_NOMBRE; ?></strong></p>
                    <p>\"Descubre lo nuevo, siente la diferencia\"</p>
                    <hr style='border: none; border-top: 1px solid #eee; margin: 15px 0;'>
                    <p><small>Este es un email automático, por favor no respondas.<br>
                    Si tienes problemas, contacta nuestro soporte.</small></p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
}

// Funciones auxiliares para enmascarar información
function maskEmail($email) {
    if (empty($email)) return '';
    
    $at_pos = strpos($email, '@');
    if ($at_pos === false) return '***';
    
    $local = substr($email, 0, $at_pos);
    $domain = substr($email, $at_pos);
    
    if (strlen($local) <= 2) {
        return '*' . $domain;
    }
    
    return substr($local, 0, 2) . str_repeat('*', strlen($local) - 2) . $domain;
}

function maskPhone($phone) {
    if (empty($phone)) return '';
    
    $clean = preg_replace('/[^0-9]/', '', $phone);
    
    if (strlen($clean) <= 4) {
        return str_repeat('*', strlen($clean));
    }
    
    return str_repeat('*', strlen($clean) - 4) . substr($clean, -4);
}
?>