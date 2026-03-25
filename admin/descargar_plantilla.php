<?php
// backend/admin/descargar_plantilla.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Verificar sesión
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=plantilla_bida.csv');

// Crear un file pointer conectado a la salida de PHP
$output = fopen('php://output', 'w');

// Añadir BOM para asegurar compatibilidad UTF-8 en Excel
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Encabezados requeridos por importar_csv.php
$headers = ['Nombre', 'Clave', 'Precio', 'Stock', 'Categoria', 'Descripcion', 'PesoGramos', 'Largo', 'Ancho', 'Alto', 'ClaveSAT', 'ArchivoImagen'];
fputcsv($output, $headers);

// Fila de ejemplo para guiar al usuario
$ejemplo = [
    'Abono Verde Orgánico', 
    'ABN-001', 
    '120.50', 
    '50', 
    'Abonos', 
    'Abono ecológico para huertos.', 
    '500', // PesoGramos
    '20',  // Largo
    '15',  // Ancho
    '10',  // Alto
    '01010101', // ClaveSAT
    'abono_verde.jpg'
];
fputcsv($output, $ejemplo);

fclose($output);
exit();
?>
