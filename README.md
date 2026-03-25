# Bida - Lo mejor para tu tierra

Este proyecto es una plataforma de comercio electrónico (E-commerce) diseñada para la venta de productos agrícolas y herramientas para la tierra.

## Características
- Gestión de productos y carrito de compras.
- Integración de pagos con **Stripe**.
- Integración de envíos con **Skydropx**.
- Panel de administración para gestión de pedidos y usuarios.
- Notificaciones por correo electrónico (SMTP).

## Requisitos
- Servidor web (Apache recomendado, p.ej. XAMPP).
- PHP 7.4 o superior.
- MySQL / MariaDB.
- Composer (para dependencias).

## Instalación y Configuración

1. **Clonar el repositorio:**
   ```bash
   git clone https://github.com/tu-usuario/bida.git
   ```

2. **Configurar las credenciales:**
   - Ve a `backend/config/`.
   - Copia el archivo `app.example.php` y renombralo a `app.php`.
   - Edita `app.php` y coloca tus propias llaves de API (Stripe, Skydropx), credenciales de base de datos y SMTP.

3. **Instalar dependencias:**
   ```bash
   cd backend
   composer install
   ```

4. **Base de Datos:**
   - Importa el archivo SQL (si se incluye) o configura la estructura necesaria.

## Seguridad
> [!IMPORTANT]
> Nunca subas el archivo `backend/config/app.php` al repositorio público, ya que contiene tus llaves secretas. El archivo `.gitignore` ya está configurado para excluirlo.

## Licencia
Propiedad de Bida. Todos los derechos reservados.
