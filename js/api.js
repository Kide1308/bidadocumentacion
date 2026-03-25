const API_BASE_URL = 'backend/api';

window.BidaAPI = {
    async fetchProducts(filters = {}) {
        try {
            const params = new URLSearchParams(filters).toString();
            const response = await fetch(`${API_BASE_URL}/productos.php?${params}`);
            const data = await response.json();
            return data;
        } catch (error) {
            console.error('Error fetching products:', error);
            return { success: false, productos: [] };
        }
    },

    async fetchProductById(id) {
        try {
            const response = await fetch(`${API_BASE_URL}/productos.php?id=${id}`);
            const data = await response.json();
            return data;
        } catch (error) {
            console.error('Error fetching product by ID:', error);
            return { success: false, message: 'Error de conexión' };
        }
    },

    async addToCart(productId, quantity = 1) {
        try {
            const formData = new FormData();
            formData.append('action', 'agregar');
            formData.append('id_producto', productId);
            formData.append('cantidad', quantity);

            const response = await fetch(`${API_BASE_URL}/carrito.php`, {
                method: 'POST',
                body: formData
            });
            return await response.json();
        } catch (error) {
            console.error('Error adding to cart:', error);
            return { success: false, message: 'Error de conexión' };
        }
    },

    async getCart() {
        try {
            const response = await fetch(`${API_BASE_URL}/carrito.php?action=cart`);
            return await response.json();
        } catch (error) {
            console.error('Error fetching cart:', error);
            return null;
        }
    },

    async updateCartItem(itemId, quantity) {
        try {
            const formData = new FormData();
            formData.append('action', 'update');
            formData.append('item_id', itemId);
            formData.append('cantidad', quantity);

            const response = await fetch(`${API_BASE_URL}/carrito.php`, {
                method: 'POST',
                body: formData
            });
            return await response.json();
        } catch (error) {
            console.error('Error updating cart:', error);
            return null;
        }
    },

    async removeCartItem(itemId) {
        try {
            const formData = new FormData();
            formData.append('action', 'remove');
            formData.append('item_id', itemId);

            const response = await fetch(`${API_BASE_URL}/carrito.php`, {
                method: 'POST',
                body: formData
            });
            return await response.json();
        } catch (error) {
            console.error('Error removing item:', error);
            return null;
        }
    },

    async processCheckout(data) {
        try {
            const formData = new FormData();
            formData.append('action', 'procesar_pedido');
            for (const key in data) {
                formData.append(key, data[key]);
            }

            const response = await fetch(`${API_BASE_URL}/checkout_processor.php`, {
                method: 'POST',
                body: formData
            });
            return await response.json();
        } catch (error) {
            console.error('Error processing checkout:', error);
            return { success: false, message: 'Error de conexión' };
        }
    }
};
