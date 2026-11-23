<?php

/**
 * Despacho inteligente de emergencias.
 *
 * driver:
 *  - 'reglas' (actual): ClasificadorPorReglas, con las palabras clave de abajo.
 *  - 'http'   (etapa posterior): ClasificadorHttp llama al servicio de Deep Learning en `modelo.url`;
 *             si el servicio falla, se usa el clasificador por reglas.
 *
 * Las palabras clave se comparan contra la descripción en minúsculas y sin tildes, como fragmentos
 * ("atrapad" encuentra atrapado, atrapada, atrapados…). Para mejorar el clasificador basta con editar esta lista.
 */
return [
    'driver' => env('DESPACHO_DRIVER', 'reglas'),

    'modelo' => [
        'url' => env('DESPACHO_MODELO_URL'),
        'token' => env('DESPACHO_MODELO_TOKEN'),
        'timeout' => (int) env('DESPACHO_MODELO_TIMEOUT', 5),
    ],

    // La prioridad (P1..P4 = CRITICA..BAJA) la da el triage único: App\Services\Ingenieria\PrioridadFallasService.
    // Aquí solo quedan las palabras que indican el COMPONENTE probable.
    'componentes' => [
        'PUERTAS' => ['puerta', 'cierre', 'no abre', 'no cierra', 'patin', 'operador de puerta', 'sensor de puerta', 'cortina', 'atasc', 'trab', 'encerrad', 'atrapad'],
        'FRENOS' => ['freno', 'frena', 'zapata'],
        'MOTOR_TRACCION' => ['motor', 'traccion', 'reductor', 'maquina', 'no arranca', 'olor a quemado', 'quemado', 'humo'],
        'CONTROL_ELECTRONICO' => ['tarjeta', 'placa', 'error', 'codigo', 'tablero', 'variador', 'controlador', 'falla electrica', 'fusible'],
        'CABLES_POLEAS' => ['cable', 'polea', 'guaya', 'tension', 'contrapeso', 'chirr', 'guia'],
        'BOTONERA_SENALIZACION' => ['boton', 'botonera', 'display', 'pantalla', 'indicador', 'luz', 'foco', 'intercomunicador', 'alarma'],
        'NIVELACION' => ['desnivel', 'nivela', 'nivel', 'escalon', 'no para en el piso'],
    ],

    // Confianza de la sugerencia por reglas: base + un tanto por cada coincidencia, con tope.
    'confianza' => ['sin_coincidencias' => 30, 'base' => 55, 'por_coincidencia' => 10, 'maxima' => 95],
];
