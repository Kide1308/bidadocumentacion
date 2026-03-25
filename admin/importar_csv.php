<?php
// backend/admin/importar_csv.php - Procesador masivo de importación
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

require_once '../backend/config/database.php';
$database = new Database();
$conn = $database->getConnection();

$upload_dir_products = '../backend/assets/images/products/';
$temp_zip_dir = '../backend/assets/images/temp_zip_' . time() . '/';

if (!is_dir($upload_dir_products)) {
    mkdir($upload_dir_products, 0777, true);
}

$errores = [];
$productos_importados = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['archivo_csv'])) {
    
    // 1. Manejar ZIP si existe (Extraer fotos a carpeta temporal)
    $zip_files = [];
    if (isset($_FILES['archivo_zip']) && $_FILES['archivo_zip']['error'] === UPLOAD_ERR_OK) {
        $zip = new ZipArchive;
        if ($zip->open($_FILES['archivo_zip']['tmp_name']) === TRUE) {
            mkdir($temp_zip_dir, 0777, true);
            $zip->extractTo($temp_zip_dir);
            $zip->close();
            
            // Mapear archivos extraidos para buscar rápido
            $iter = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($temp_zip_dir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
                RecursiveIteratorIterator::CATCH_GET_CHILD
            );
            foreach ($iter as $path => $dir) {
                if ($dir->isFile()) {
                    // Guardar mapeo de nombre de archivo exacto -> ruta completa temporal
                    $zip_files[$dir->getFilename()] = $dir->getPathname();
                }
            }
        } else {
            $errores[] = "Error al abrir el archivo ZIP comprimido.";
        }
    }

    // 2. Procesar el archivo CSV
    if ($_FILES['archivo_csv']['error'] === UPLOAD_ERR_OK) {
        $csv_file = $_FILES['archivo_csv']['tmp_name'];
        if (($handle = fopen($csv_file, "r")) !== FALSE) {
            
            // Detectar BOM UTF-8 de Excel y saltarlo si existe
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") {
                rewind($handle); // No hay BOM, volver al inicio
            }
            
            // Leer la primera fila (encabezados)
            $headers = fgetcsv($handle, 1000, ",");
            if ($headers) {
                // Normalizar headers (Minúsculas, sin espacios)
                $headers = array_map(function($h) {
                    return strtolower(trim($h)); // ej. "ArchivoImagen" -> "archivoimagen"
                }, $headers);
                
                // Buscar indices de las columnas dinámicamente
                $idx_nombre = array_search('nombre', $headers);
                $idx_clave = array_search('clave', $headers);
                $idx_precio = array_search('precio', $headers);
                $idx_stock = array_search('stock', $headers);
                $idx_categoria = array_search('categoria', $headers);
                $idx_desc = array_search('descripcion', $headers);
                $idx_imagen = array_search('archivoimagen', $headers);
                
                // Nuevos Campos de Logistica y Facturación
                $idx_peso = array_search('pesogramos', $headers);
                $idx_largo = array_search('largo', $headers);
                $idx_ancho = array_search('ancho', $headers);
                $idx_alto = array_search('alto', $headers);
                $idx_sat = array_search('clavesat', $headers);
                
                if ($idx_nombre === false || $idx_precio === false) {
                    $errores[] = "El documento CSV debe contener obligatoriamente las columnas 'Nombre' y 'Precio'.";
                } else {
                    $conn->beginTransaction();
                    try {
                        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                            if (empty(array_filter($data))) continue; // Fila vacía

                            $nombre = $data[$idx_nombre] ?? '';
                            $clave = $idx_clave !== false ? ($data[$idx_clave] ?? '') : '';
                            $precio = $idx_precio !== false ? floatval($data[$idx_precio] ?? 0) : 0;
                            $stock = $idx_stock !== false ? intval($data[$idx_stock] ?? 0) : 0;
                            $cat_nombre = $idx_categoria !== false ? trim($data[$idx_categoria] ?? '') : '';
                            $descripcion = $idx_desc !== false ? trim($data[$idx_desc] ?? '') : '';
                            $archivo_imagen = $idx_imagen !== false ? trim($data[$idx_imagen] ?? '') : '';
                            
                            $peso_gramos = $idx_peso !== false ? intval($data[$idx_peso] ?? 500) : 500;
                            $largo = $idx_largo !== false ? intval($data[$idx_largo] ?? 20) : 20;
                            $ancho = $idx_ancho !== false ? intval($data[$idx_ancho] ?? 15) : 15;
                            $alto = $idx_alto !== false ? intval($data[$idx_alto] ?? 10) : 10;
                            $clave_sat = $idx_sat !== false ? trim($data[$idx_sat] ?? '01010101') : '01010101';
                            
                            if (empty($clave_sat)) $clave_sat = '01010101';
                            if ($peso_gramos <= 0) $peso_gramos = 500;
                            if ($largo <= 0) $largo = 20;
                            if ($ancho <= 0) $ancho = 15;
                            if ($alto <= 0) $alto = 10;
                            
                            if (empty($nombre)) continue; // Saltamos filas rotas
                            
                            // 1. Mapeo Inteligente de Categoría (Buscar ID por Texto)
                            $categoria_id = null;
                            if (!empty($cat_nombre)) {
                                $stmt = $conn->prepare("SELECT id FROM categorias WHERE nombre = ? AND activo = 1 LIMIT 1");
                                $stmt->execute([$cat_nombre]);
                                $cat_row = $stmt->fetch();
                                
                                if ($cat_row) {
                                    $categoria_id = $cat_row['id'];
                                } else {
                                    // Crear categoría nueva automáticamente
                                    $slug = strtolower(str_replace(' ', '-', $cat_nombre));
                                    $stmt = $conn->prepare("INSERT INTO categorias (nombre, slug, activo) VALUES (?, ?, 1)");
                                    $stmt->execute([$cat_nombre, $slug]);
                                    $categoria_id = $conn->lastInsertId();
                                }
                            }
                            
                            // 2. Insertar Nuevo Producto
                            $stmt = $conn->prepare("INSERT INTO productos (nombre, clave_producto, precio, cantidad_etiquetas, descripcion, peso_gramos, largo_cm, ancho_cm, alto_cm, clave_sat, activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
                            $stmt->execute([$nombre, $clave, $precio, $stock, $descripcion, $peso_gramos, $largo, $ancho, $alto, $clave_sat]);
                            $producto_id = $conn->lastInsertId();
                            
                            // 3. Vincular con Categoría
                            if ($categoria_id) {
                                $stmt = $conn->prepare("INSERT INTO producto_categorias (producto_id, categoria_id) VALUES (?, ?)");
                                $stmt->execute([$producto_id, $categoria_id]);
                            }
                            
                            // 4. Mapeo Automático de Imágenes desde el ZIP
                            if (!empty($archivo_imagen) && isset($zip_files[$archivo_imagen])) {
                                $temp_path = $zip_files[$archivo_imagen];
                                $ext = pathinfo($archivo_imagen, PATHINFO_EXTENSION);
                                $new_name = 'prod_imp_' . $producto_id . '_' . time() . '.' . $ext;
                                $dest_path = $upload_dir_products . $new_name;
                                
                                // Copiar foto a la carpeta pública y ligarla al producto
                                if (copy($temp_path, $dest_path)) {
                                    $stmt = $conn->prepare("INSERT INTO producto_imagenes (producto_id, nombre_archivo, es_principal, activo) VALUES (?, ?, 1, 1)");
                                    $stmt->execute([$producto_id, $new_name]);
                                }
                            }
                            
                            $productos_importados++;
                        }
                        $conn->commit();
                    } catch (Exception $e) {
                        $conn->rollBack();
                        $errores[] = "Falló la Base de Datos: " . $e->getMessage();
                    }
                }
            } else {
                $errores[] = "No se pudieron leer los encabezados del archivo Excel/CSV.";
            }
            fclose($handle);
        } else {
            $errores[] = "Permisos insuficientes para leer el CSV subido.";
        }
    } else {
        $errores[] = "Problema crítico en la subida del CSV.";
    }
    
    // 3. Limpieza de memoria (Borrar fotos no usadas del ZIP)
    if (is_dir($temp_zip_dir)) {
        $it = new RecursiveDirectoryIterator($temp_zip_dir, RecursiveDirectoryIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);
        foreach($files as $file) {
            if ($file->isDir()){
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($temp_zip_dir);
    }
    
    // 4. Redirección final con retroalimentación al administrador
    if (empty($errores) && $productos_importados > 0) {
        header("Location: productos.php?success=" . urlencode("¡Éxito! $productos_importados productos importados y catalogados correctamente."));
    } elseif ($productos_importados > 0) {
        $msg = "Se importaron $productos_importados productos parcialmente. Avisos: " . implode(" | ", $errores);
        header("Location: productos.php?error=" . urlencode($msg));
    } else {
        header("Location: productos.php?error=" . urlencode("No se importó nada. " . implode(" | ", $errores)));
    }
    exit();
}

header("Location: productos.php");
exit();
?>
