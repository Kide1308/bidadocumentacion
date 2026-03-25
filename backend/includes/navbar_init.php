<?php
// includes/navbar_init.php
// Inicializador para garantizar que el navbar tenga la conexión a BD

// Solo ejecutar si no se ha incluido antes
if (!defined('NAVBAR_INITIALIZED')) {
    define('NAVBAR_INITIALIZED', true);
    
    // Verificar si ya existe conexión
    if (!isset($conn) || !$conn) {
        // Si no existe, crear una nueva conexión
        if (!class_exists('Database')) {
            require_once(__DIR__ . '/../config/database.php');
        }
        
        try {
            $database = new Database();
            $conn = $database->getConnection();
            
            if (!$conn) {
                error_log("Error: No se pudo establecer conexión para navbar");
            }
        } catch (Exception $e) {
            error_log("Error inicializando conexión para navbar: " . $e->getMessage());
            $conn = null;
        }
    }
    
    // Verificar conexión
    if ($conn) {
        try {
            // Test de conexión simple
            $conn->query("SELECT 1");
        } catch (Exception $e) {
            error_log("Error: Conexión no funcional en navbar: " . $e->getMessage());
            
            // Intentar reconectar
            try {
                $database = new Database();
                $conn = $database->getConnection();
            } catch (Exception $e2) {
                error_log("Error al reconectar: " . $e2->getMessage());
                $conn = null;
            }
        }
    }
}
?>