<?php
// config/admin_2fa_service.php
// Las credenciales SMTP se configuran en: backend/config/app.php
require_once __DIR__ . '/app.php';

class Admin2FAService {
    private $conn;
    
    // Configuración SMTP — viene de app.php
    private $smtp_config = [
        'host'       => SMTP_HOST,
        'port'       => SMTP_PORT,
        'username'   => SMTP_USERNAME,
        'password'   => SMTP_PASSWORD,
        'encryption' => SMTP_ENCRYPTION,
        'from_email' => SMTP_FROM_EMAIL,
        'from_name'  => 'Bida Admin',
    ];
    
    // Configuración simple (como clientes)
    const CODE_EXPIRY_MINUTES = 15;
    const MAX_VERIFICATION_ATTEMPTS = 5; // Más permisivo
    
    public function __construct($database_connection) {
        $this->conn = $database_connection;
    }
    
    /**
     * Generar código simple de 6 dígitos
     */
    private function generateCode() {
        return str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
    }
    
    /**
     * Enviar código 2FA por email (simple)
     */
    public function sendVerificationCode($admin_id, $email, $admin_name = '') {
        try {
            // Generar código
            $codigo = $this->generateCode();
            $expires_at = date('Y-m-d H:i:s', strtotime('+' . self::CODE_EXPIRY_MINUTES . ' minutes'));
            
            // Limpiar códigos anteriores del mismo admin
            $stmt = $this->conn->prepare("DELETE FROM admin_verification_codes WHERE admin_id = ?");
            $stmt->execute([$admin_id]);
            
            // Guardar nuevo código
            $stmt = $this->conn->prepare("
                INSERT INTO admin_verification_codes (admin_id, code, expires_at, created_at) 
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([$admin_id, $codigo, $expires_at]);
            
            // Enviar email
            return $this->sendEmail($email, $codigo, $admin_name);
            
        } catch (Exception $e) {
            error_log("Error enviando 2FA admin: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Verificar código 2FA
     */
    public function verifyCode($admin_id, $code) {
        try {
            // Buscar código válido
            $stmt = $this->conn->prepare("
                SELECT * FROM admin_verification_codes 
                WHERE admin_id = ? AND code = ? 
                AND expires_at > NOW() AND verified = 0 AND attempts < ?
            ");
            $stmt->execute([$admin_id, $code, self::MAX_VERIFICATION_ATTEMPTS]);
            $verification = $stmt->fetch();
            
            if (!$verification) {
                // Incrementar intentos
                $stmt = $this->conn->prepare("
                    UPDATE admin_verification_codes 
                    SET attempts = attempts + 1 
                    WHERE admin_id = ? AND code = ?
                ");
                $stmt->execute([$admin_id, $code]);
                return false;
            }
            
            // Marcar como verificado
            $stmt = $this->conn->prepare("
                UPDATE admin_verification_codes 
                SET verified = 1, verified_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$verification['id']]);
            
            return true;
            
        } catch (Exception $e) {
            error_log("Error verificando 2FA admin: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Reenviar código
     */
    public function resendCode($admin_id) {
        try {
            // Obtener info del admin
            $stmt = $this->conn->prepare("SELECT nombre, email FROM administradores WHERE id = ?");
            $stmt->execute([$admin_id]);
            $admin = $stmt->fetch();
            
            if (!$admin) return false;
            
            return $this->sendVerificationCode($admin_id, $admin['email'], $admin['nombre']);
            
        } catch (Exception $e) {
            error_log("Error reenviando 2FA admin: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Enviar email usando PHPMailer
     */
    private function sendEmail($email, $codigo, $admin_name = '') {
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
            
            $mail->setFrom($this->smtp_config['from_email'], $this->smtp_config['from_name']);
            $mail->addAddress($email);
            
            $mail->isHTML(true);
            $mail->Subject = 'Código de acceso Admin - Bida';
            $mail->Body = $this->getEmailTemplate($codigo, $admin_name);
            
            $mail->send();
            return true;
            
        } catch (Exception $e) {
            error_log("Error PHPMailer admin: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Template simple de email
     */
    private function getEmailTemplate($codigo, $admin_name = '') {
        $nombre = !empty($admin_name) ? $admin_name : 'Administrador';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
                .container { background: white; padding: 30px; border-radius: 15px; max-width: 600px; margin: 0 auto; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; background: linear-gradient(45deg, #667eea, #764ba2); color: white; padding: 30px; border-radius: 10px; }
                .code { background: linear-gradient(45deg, #28a745, #20c997); color: white; padding: 25px; border-radius: 10px; font-size: 36px; font-weight: bold; text-align: center; margin: 30px 0; letter-spacing: 6px; font-family: monospace; }
                .footer { text-align: center; margin-top: 30px; color: #666; font-size: 14px; border-top: 1px solid #eee; padding-top: 20px; }
                .info { background: #e3f2fd; border-radius: 8px; padding: 20px; margin: 20px 0; color: #1565c0; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1 style='margin: 0 0 10px 0;'>Acceso Administrativo</h1>
                    <p style='margin: 0;'>Bida</p>
                </div>
                
                <p>Hola <strong>{$nombre}</strong>,</p>
                
                <p>Para completar tu acceso al panel de administración, ingresa el siguiente código:</p>
                
                <div class='code'>{$codigo}</div>
                
                <div class='info'>
                    <p style='margin: 0;'><strong>Código válido por " . self::CODE_EXPIRY_MINUTES . " minutos</strong></p>
                </div>
                
                <p>Si no intentaste acceder, puedes ignorar este email.</p>
                
                <div class='footer'>
                    <p><strong>Equipo Bida</strong></p>
                    <p><small>Este email es automático, no respondas.</small></p>
                    <p><small>Código generado: " . date('d/m/Y H:i:s') . "</small></p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
}
?>