<?php
// config/admin-password-reset-service.php - Servicio para reseteo de contraseña de administradores

class AdminPasswordResetService {
    private $conn;
    private $mailer;
    
    public function __construct($database_connection) {
        $this->conn = $database_connection;
        $this->mailer = new EmailService();
    }
    
    /**
     * Generar y enviar token de reseteo
     */
    public function sendResetToken($email) {
        try {
            // Verificar que el admin existe y está activo
            $stmt = $this->conn->prepare("
                SELECT id, nombre, email, activo, reset_attempts, last_reset_request
                FROM administradores 
                WHERE email = ? AND activo = 1
            ");
            $stmt->execute([$email]);
            $admin = $stmt->fetch();
            
            if (!$admin) {
                return ['success' => false, 'message' => 'Email no registrado como administrador'];
            }
            
            // Verificar límite de intentos (máximo 3 por hora)
            if ($admin['reset_attempts'] >= 3 && 
                $admin['last_reset_request'] && 
                strtotime($admin['last_reset_request']) > (time() - 3600)) {
                return ['success' => false, 'message' => 'Demasiados intentos. Intenta en 1 hora.'];
            }
            
            // Generar token seguro
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 3600); // Expira en 1 hora
            
            // Actualizar en BD
            $stmt = $this->conn->prepare("
                UPDATE administradores 
                SET reset_token = ?, 
                    reset_token_expires = ?, 
                    reset_attempts = reset_attempts + 1,
                    last_reset_request = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$token, $expires, $admin['id']]);
            
            // Enviar email
            $resetLink = ADMIN_BASE_URL . "reset-password.php?token=" . $token;
            
            $emailSent = $this->mailer->sendAdminPasswordReset(
                $admin['email'],
                $admin['nombre'],
                $resetLink,
                $expires
            );
            
            if ($emailSent) {
                return [
                    'success' => true, 
                    'message' => 'Instrucciones de recuperación enviadas a tu email'
                ];
            } else {
                return ['success' => false, 'message' => 'Error enviando email. Intenta más tarde.'];
            }
            
        } catch (Exception $e) {
            error_log("Error en sendResetToken: " . $e->getMessage());
            return ['success' => false, 'message' => 'Error interno del servidor'];
        }
    }
    
    /**
     * Validar token de reseteo
     */
    public function validateResetToken($token) {
        try {
            $stmt = $this->conn->prepare("
                SELECT id, nombre, email, reset_token_expires 
                FROM administradores 
                WHERE reset_token = ? AND activo = 1
            ");
            $stmt->execute([$token]);
            $admin = $stmt->fetch();
            
            if (!$admin) {
                return ['valid' => false, 'message' => 'Token inválido'];
            }
            
            if (strtotime($admin['reset_token_expires']) < time()) {
                return ['valid' => false, 'message' => 'Token expirado'];
            }
            
            return ['valid' => true, 'admin' => $admin];
            
        } catch (Exception $e) {
            error_log("Error en validateResetToken: " . $e->getMessage());
            return ['valid' => false, 'message' => 'Error validando token'];
        }
    }
    
    /**
     * Resetear contraseña con token
     */
    public function resetPassword($token, $newPassword) {
        try {
            // Validar token
            $validation = $this->validateResetToken($token);
            if (!$validation['valid']) {
                return $validation;
            }
            
            // Validar contraseña
            if (strlen($newPassword) < 8) {
                return ['success' => false, 'message' => 'La contraseña debe tener al menos 8 caracteres'];
            }
            
            if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/', $newPassword)) {
                return ['success' => false, 'message' => 'La contraseña debe contener mayúsculas, minúsculas y números'];
            }
            
            // Hash de la nueva contraseña
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            
            // Actualizar contraseña y limpiar token
            $stmt = $this->conn->prepare("
                UPDATE administradores 
                SET password = ?, 
                    reset_token = NULL, 
                    reset_token_expires = NULL,
                    reset_attempts = 0,
                    updated_at = NOW()
                WHERE reset_token = ? AND activo = 1
            ");
            
            if ($stmt->execute([$hashedPassword, $token])) {
                // Enviar email de confirmación
                $this->mailer->sendAdminPasswordChanged(
                    $validation['admin']['email'],
                    $validation['admin']['nombre']
                );
                
                return ['success' => true, 'message' => 'Contraseña actualizada correctamente'];
            } else {
                return ['success' => false, 'message' => 'Error actualizando contraseña'];
            }
            
        } catch (Exception $e) {
            error_log("Error en resetPassword: " . $e->getMessage());
            return ['success' => false, 'message' => 'Error interno del servidor'];
        }
    }
    
    /**
     * Limpiar tokens expirados (para ejecutar en cron)
     */
    public function cleanupExpiredTokens() {
        try {
            $stmt = $this->conn->prepare("
                UPDATE administradores 
                SET reset_token = NULL, 
                    reset_token_expires = NULL 
                WHERE reset_token_expires < NOW()
            ");
            return $stmt->execute();
            
        } catch (Exception $e) {
            error_log("Error en cleanupExpiredTokens: " . $e->getMessage());
            return false;
        }
    }
}

// Extensión del EmailService para emails de administradores
class EmailService {
    
    public function sendAdminPasswordReset($email, $nombre, $resetLink, $expires) {
        $subject = "Recuperación de Contraseña - Admin Panel";
        
        $message = $this->getPasswordResetTemplate($nombre, $resetLink, $expires);
        
        return $this->sendEmail($email, $subject, $message);
    }
    
    public function sendAdminPasswordChanged($email, $nombre) {
        $subject = "Contraseña Cambiada - Admin Panel";
        
        $message = $this->getPasswordChangedTemplate($nombre);
        
        return $this->sendEmail($email, $subject, $message);
    }
    
    private function sendEmail($to, $subject, $message) {
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: admin@shinemarket.com',
            'Reply-To: admin@shinemarket.com',
            'X-Mailer: PHP/' . phpversion()
        ];
        
        return mail($to, $subject, $message, implode("\r\n", $headers));
    }
    
    private function getPasswordResetTemplate($nombre, $resetLink, $expires) {
        $expiresFormatted = date('d/m/Y H:i', strtotime($expires));
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Recuperación de Contraseña</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #667eea, #764ba2); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .button { display: inline-block; background: #e74c3c; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; font-weight: bold; margin: 20px 0; }
                .security { background: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 5px; margin: 20px 0; }
                .footer { text-align: center; color: #666; font-size: 12px; margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h2>🔐 Recuperación de Contraseña</h2>
                    <p>Panel de Administración - Bida</p>
                </div>
                
                <div class='content'>
                    <p>Hola <strong>{$nombre}</strong>,</p>
                    
                    <p>Has solicitado restablecer tu contraseña de administrador. Haz clic en el siguiente botón para crear una nueva contraseña:</p>
                    
                    <div style='text-align: center;'>
                        <a href='{$resetLink}' class='button'>Restablecer Contraseña</a>
                    </div>
                    
                    <div class='security'>
                        <h4>🛡️ Información de Seguridad:</h4>
                        <ul>
                            <li><strong>Este enlace expira el:</strong> {$expiresFormatted}</li>
                            <li><strong>Solo es válido para una sola vez</strong></li>
                            <li>Si no solicitaste este cambio, ignora este email</li>
                            <li>Tu contraseña actual sigue siendo válida hasta que la cambies</li>
                        </ul>
                    </div>
                    
                    <p>Si tienes problemas con el botón, copia y pega el siguiente enlace en tu navegador:</p>
                    <p style='word-break: break-all; background: #f0f0f0; padding: 10px; font-size: 12px;'>{$resetLink}</p>
                    
                    <p><strong>¿No fuiste tú?</strong> Si no solicitaste este restablecimiento, por favor contacta al administrador del sistema inmediatamente.</p>
                </div>
                
                <div class='footer'>
                    <p>Este es un email automático, no responder.</p>
                    <p>&copy; " . date('Y') . " Bida - Panel de Administración</p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    private function getPasswordChangedTemplate($nombre) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Contraseña Actualizada</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #27ae60, #2ecc71); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .security { background: #d1ecf1; border: 1px solid #bee5eb; padding: 15px; border-radius: 5px; margin: 20px 0; }
                .footer { text-align: center; color: #666; font-size: 12px; margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h2>✅ Contraseña Actualizada</h2>
                    <p>Panel de Administración - Bida</p>
                </div>
                
                <div class='content'>
                    <p>Hola <strong>{$nombre}</strong>,</p>
                    
                    <p>Tu contraseña de administrador ha sido <strong>cambiada exitosamente</strong> el " . date('d/m/Y \a \l\a\s H:i') . ".</p>
                    
                    <div class='security'>
                        <h4>🔐 Confirmación de Seguridad:</h4>
                        <ul>
                            <li>La contraseña fue cambiada desde la IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'Desconocida') . "</li>
                            <li>Fecha y hora: " . date('d/m/Y H:i:s') . "</li>
                            <li>Ya puedes iniciar sesión con tu nueva contraseña</li>
                        </ul>
                    </div>
                    
                    <p><strong>¿No fuiste tú?</strong> Si no cambiaste tu contraseña, contacta al administrador del sistema inmediatamente ya que tu cuenta podría estar comprometida.</p>
                    
                    <p>Para mayor seguridad, te recomendamos:</p>
                    <ul>
                        <li>No compartir tu contraseña con nadie</li>
                        <li>Usar una contraseña única para el panel de administración</li>
                        <li>Cerrar sesión cuando termines de trabajar</li>
                    </ul>
                </div>
                
                <div class='footer'>
                    <p>Este es un email automático, no responder.</p>
                    <p>&copy; " . date('Y') . " Bida - Panel de Administración</p>
                </div>
            </div>
        </body>
        </html>";
    }
}

// Constantes necesarias (agregar al config principal si no existen)
if (!defined('ADMIN_BASE_URL')) {
    define('ADMIN_BASE_URL', 'http' . (isset($_SERVER['HTTPS']) ? 's' : '') . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . '/');
}
?>