document.addEventListener('DOMContentLoaded', () => {
    // Create the mobile menu overlay if it doesn't exist
    if (!document.querySelector('.mobile-menu-overlay')) {
        const overlay = document.createElement('div');
        overlay.className = 'mobile-menu-overlay';
        overlay.innerHTML = `
            <div class="mobile-menu-header">
                <div class="menu-logo">
                    <div class="menu-logo-circle">
                        <svg viewBox="0 0 24 24"><path d="M17 8C8 10 5.9 16.17 3.82 19.72A2 2 0 005.6 21.9C6.8 21.1 8 19 9 17c2.5 2.5 5.5 4 9 4 1.1 0 2-.9 2-2 0-4-3-7-8-9 4-2 7-1 7-1s-1-5-5-6-8 2-8 2c0 3 2.5 5.5 6 6C12.5 11 15 9.5 17 8z"/></svg>
                    </div>
                    BIDA
                </div>
                <button class="mobile-menu-close" id="mobileMenuClose" aria-label="Cerrar Menú">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
            </div>
            
            <ul class="mobile-menu-links">
                <li><a href="index.html#inicio">Inicio</a></li>
                <li><a href="productos.html">Productos</a></li>
                <li><a href="index.html#quienes-somos">Quiénes Somos</a></li>
                <li><a href="index.html#contacto">Contacto</a></li>
            </ul>

            <div class="mobile-menu-footer">
                <span class="menu-footer-label">Síguenos</span>
                <div class="menu-social-icons">
                    <a href="#" class="menu-social-btn" aria-label="Facebook">
                        <svg viewBox="0 0 24 24" fill="#1877F2"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                    </a>
                    <a href="#" class="menu-social-btn" aria-label="Instagram">
                        <svg viewBox="0 0 24 24" fill="url(#ig-grad)"><defs><linearGradient id="ig-grad" x1="0%" y1="100%" x2="100%" y2="0%"><stop offset="0%" style="stop-color:#f09433"/><stop offset="25%" style="stop-color:#e6683c"/><stop offset="50%" style="stop-color:#dc2743"/><stop offset="75%" style="stop-color:#cc2366"/><stop offset="100%" style="stop-color:#bc1888"/></linearGradient></defs><path d="M12 2.163c3.204 0 3.584.012 4.85.07 1.366.062 2.633.332 3.608 1.308.975.975 1.245 2.242 1.308 3.608.058 1.266.07 1.646.07 4.85s-.012 3.584-.07 4.85c-.063 1.366-.333 2.633-1.308 3.608-.975.975-2.242 1.245-3.608 1.308-1.266.058-1.646.07-4.85.07s-3.584-.012-4.85-.07c-1.366-.063-2.633-.333-3.608-1.308-.975-.975-1.245-2.242-1.308-3.608-.058-1.266-.07-1.646-.07-4.85s.012-3.584.07-4.85c.062-1.366.332-2.633 1.308-3.608.975-.975 2.242-1.245 3.608-1.308 1.266-.058 1.646-.07 4.85-.07zm0-2.163c-3.259 0-3.667.014-4.947.072-1.332.06-2.288.232-2.96.495-.74.288-1.37.672-2.001 1.302s-1.014 1.261-1.302 2.001c-.263.672-.435 1.628-.495 2.96-.058 1.281-.072 1.688-.072 4.947s.014 3.667.072 4.947c.06 1.332.232 2.288.495 2.96.288.74.672 1.37 1.302 2.001s1.261 1.014 2.001 1.302c.672.263 1.628.435 2.96.495 1.281.058 1.688.072 4.947.072s3.667-.014 4.947-.072c1.332-.06 2.288-.232 2.96-.495.74-.288 1.37-.672 2.001-1.302s1.014-1.261 1.302-2.001c.263-.672.435-1.628.495-2.96.058-1.281.072-1.688.072-4.947s-.014-3.667-.072-4.947c-.06-1.332-.232-2.288-.495-2.96-.288-.74-.672-1.37-1.302-2.001s-1.261-1.014-2.001-1.302c-.672-.263-1.628-.435-2.96-.495-1.281-.058-1.688-.072-4.947-.072zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.162 6.162 6.162 6.162-2.759 6.162-6.162-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.791-4-4s1.791-4 4-4 4 1.791 4 4-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                    </a>
                </div>
                <a href="https://wa.me/525500000000" class="menu-contact-box">
                    <div class="menu-contact-icon">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12.031 2c-5.513 0-9.969 4.456-9.969 9.969 0 1.763.46 3.42 1.262 4.861l-1.324 4.846 4.962-1.3c1.391.758 2.978 1.192 4.669 1.192 5.513 0 9.969-4.456 9.969-9.969 0-5.513-4.456-9.969-9.969-9.969zm4.847 14.125c-.215.604-1.247 1.163-1.724 1.232-.477.069-.877.308-3.046-1.062-2.618-1.654-4.312-4.302-4.444-4.479-.132-.177-1.077-1.434-1.077-2.735 0-1.301.683-1.939.926-2.206.243-.267.531-.334.707-.334.177 0 .354 0 .506.007.152.007.354-.057.554.427.2.484.683 1.666.742 1.785.059.119.098.258.019.414-.079.156-.118.258-.236.394-.118.136-.247.304-.352.408-.114.112-.234.234-.1.464.135.23.599.988 1.286 1.6 1.884 1.68 1.63 1.597 2.053 2.025.423.428.665.311.9.043.235-.265.599-.694.757-.932.158-.238.316-.2.535-.119.219.081 1.391.656 1.63.774.24.118.398.176.457.276.059.1.059.58-.156 1.184z"/></svg>
                    </div>
                    <span>WhatsApp</span>
                </a>
            </div>
        `;
        document.body.appendChild(overlay);

        // Close menu function
        const closeMenu = () => {
            const btn = document.getElementById('mobileMenuBtn');
            const overlay = document.querySelector('.mobile-menu-overlay');
            if (btn) btn.classList.remove('active');
            if (overlay) overlay.classList.remove('active');
            document.body.style.overflow = '';
        };

        // Close menu when clicking a link
        overlay.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', closeMenu);
        });

        // Close button listener
        document.getElementById('mobileMenuClose').addEventListener('click', closeMenu);
        
        // Close on clicking outside the links (on the overlay background)
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) closeMenu();
        });
    }

    // Create the hamburger button if it doesn't exist AND we are on a page with a <nav>
    const nav = document.querySelector('nav');
    if (nav && !document.getElementById('mobileMenuBtn')) {
        const btn = document.createElement('button');
        btn.id = 'mobileMenuBtn';
        btn.className = 'mobile-menu-btn';
        btn.setAttribute('aria-label', 'Menu Principal');
        btn.innerHTML = '<span></span><span></span><span></span>';
        
        // Insert before the cart button or as last child
        const cartBtn = nav.querySelector('.nav-cart') || nav.querySelector('#cartBtn');
        if (cartBtn) {
            nav.insertBefore(btn, cartBtn);
        } else {
            nav.appendChild(btn);
        }

        const overlay = document.querySelector('.mobile-menu-overlay');

        btn.addEventListener('click', () => {
            const isActive = btn.classList.toggle('active');
            overlay.classList.toggle('active');
            
            // Prevent body scroll when menu is open
            document.body.style.overflow = isActive ? 'hidden' : '';
        });
    }
});
