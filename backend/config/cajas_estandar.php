<?php
// Configuración de cajas estándar para envíos
// Códigos según catálogo oficial de Skydropx

return [
    'sobre' => [
        'nombre' => 'Sobre/Bolsa Plástico',
        'codigo_empaque' => '5H4',  // Saco (bolsa) de película de plástico
        'peso_max_kg' => 0.5,
        'volumen_max_cm3' => 1000,  // 10x10x10cm aprox
        'dimensiones' => [
            'largo' => 30,
            'ancho' => 20,
            'alto' => 2
        ],
        'descripcion' => 'Para ropa ligera, accesorios planos'
    ],
    
    'caja_chica' => [
        'nombre' => 'Caja Chica',
        'codigo_empaque' => '4G',  // Caja de cartón
        'peso_max_kg' => 2,
        'volumen_max_cm3' => 12000,  // 30x20x20cm
        'dimensiones' => [
            'largo' => 30,
            'ancho' => 20,
            'alto' => 20
        ],
        'descripcion' => 'Para productos pequeños, accesorios, joyería'
    ],
    
    'caja_mediana' => [
        'nombre' => 'Caja Mediana',
        'codigo_empaque' => '4G',  // Caja de cartón
        'peso_max_kg' => 5,
        'volumen_max_cm3' => 36000,  // 40x30x30cm
        'dimensiones' => [
            'largo' => 40,
            'ancho' => 30,
            'alto' => 30
        ],
        'descripcion' => 'Para tenis, globos, papelería, ropa voluminosa'
    ],
    
    'caja_grande' => [
        'nombre' => 'Caja Grande',
        'codigo_empaque' => '4G',  // Caja de cartón
        'peso_max_kg' => 15,
        'volumen_max_cm3' => 100000,  // 50x40x50cm
        'dimensiones' => [
            'largo' => 50,
            'ancho' => 40,
            'alto' => 50
        ],
        'descripcion' => 'Para pedidos grandes, múltiples productos'
    ]
];