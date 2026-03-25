<?php
// includes/footer.php - Componente de footer reutilizable
// Este archivo debe ser incluido en todas las páginas donde se necesite el footer

// Obtener temporada actual para el footer (solo si no está ya cargada)
if (!isset($temporada_actual)) {
    try {
        $mes_actual = date('n');
        $stmt = $conn->prepare("
            SELECT * FROM temporadas 
            WHERE mes_numero = ? AND activo = 1
            LIMIT 1
        ");
        $stmt->execute([$mes_actual]);
        $temporada_actual = $stmt->fetch();
    } catch (Exception $e) {
        $temporada_actual = null;
    }
}
?>

<!-- Footer -->
<footer class="footer-custom">
    <div class="container">
        <div class="row">
            <div class="col-md-4">
                <h5>
                    <img src="assets/images/logo.png" alt="Bida" style="height: 30px; margin-right: 10px;"> 
                    Bida
                </h5>
                <p><strong>"Descubre lo nuevo, siente la diferencia"</strong></p>
                <p>Tu tienda de confianza para ropa americana, sneakers, artículos de fiesta y papelería. Especialistas en mayoreo.</p>
            </div>
            <div class="col-md-4">
                <h5>Enlaces Rápidos</h5>
                <ul class="list-unstyled">
                    <li class="mb-2"><a href="index.php" class="text-light text-decoration-none"><i class="fas fa-home me-1"></i> Inicio</a></li>
                    <li class="mb-2"><a href="productos.php" class="text-light text-decoration-none"><i class="fas fa-tshirt me-1"></i> Productos</a></li>
                    <li class="mb-2"><a href="combos.php" class="text-light text-decoration-none"><i class="fas fa-layer-group me-1"></i> Combos Especiales</a></li>
                    <li class="mb-2"><a href="#" onclick="mostrarCategorias()" class="text-light text-decoration-none"><i class="fas fa-folder me-1"></i> Categorías</a></li>
                    <li class="mb-2"><a href="#" onclick="mostrarMayoreo()" class="text-light text-decoration-none"><i class="fas fa-boxes me-1"></i> Información Mayoreo</a></li>
                    <?php if ($temporada_actual): ?>
                    <li class="mb-2">
                        <span class="text-light">
                            <i class="<?= htmlspecialchars($temporada_actual['icono_tema']) ?>"></i> 
                            Temporada: <?= htmlspecialchars($temporada_actual['mes_nombre']) ?>
                        </span>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
            <div class="col-md-4">
                <h5>Contacto</h5>
                <p class="mb-2"><i class="fas fa-envelope me-2"></i> hola.shinemarket@gmail.com</p>
                <p class="mb-2"><i class="fas fa-whatsapp me-2"></i> Telefono: 5521163176</p>
                <p class="mb-2"><i class="fas fa-map-marker-alt me-2"></i> CDMX, México</p>
                <p class="mb-2"><i class="fas fa-crown me-2"></i> Especialistas en Mayoreo</p>
                <div class="mt-3">
                    <small class="text-muted">Público objetivo: Mayoristas y emprendedores (25+ años)</small>
                </div>
            </div>
        </div>
        <hr class="my-4">
        <div class="text-center">
            <p class="mb-0">&copy; <?= date('Y') ?> Bida. "Descubre lo nuevo, siente la diferencia"</p>
        </div>
    </div>
</footer>