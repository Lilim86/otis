<?php

/**
 * Catálogos del negocio, tomados del sistema SOFIA original.
 * Son listas cerradas: se validan en la API y se publican en GET /api/catalogos.
 */
return [
    // Control de privilegios por operación. En false (por defecto) cualquier usuario autenticado puede operar;
    // en true cada operación exige el permiso "modulo.operacion" (ver, crear, editar, eliminar, restaurar, aprobar, anular).
    'permisos_activos' => env('PERMISOS_ACTIVOS', false),

    // Flujo de aprobación de los registros (igual que SOFIA): REG -> APR, o ANL (anulado).
    'estados_registro' => ['REG' => 'Registrado', 'APR' => 'Aprobado', 'ANL' => 'Anulado'],

    'tipos_documento' => ['CI' => 'Cédula de identidad', 'NIT' => 'NIT', 'PAS' => 'Pasaporte', 'OTRO' => 'Otro'],

    'expedido_en' => [
        'LPZ' => 'La Paz', 'CBB' => 'Cochabamba', 'SCZ' => 'Santa Cruz', 'ORU' => 'Oruro', 'PTS' => 'Potosí',
        'TJA' => 'Tarija', 'CHQ' => 'Chuquisaca', 'BEN' => 'Beni', 'PND' => 'Pando',
    ],

    'tipos_persona' => [
        'CLIENTE_INDIVIDUAL' => 'Cliente (Persona individual)',
        'PROVEEDOR_INDIVIDUAL' => 'Proveedor (Persona individual)',
        'PERSONAL' => 'Personal',
        'BENEFICIARIO' => 'Beneficiario',
        'COBRADOR' => 'Cobrador',
        'CONTACTO_CLIENTE' => 'Contacto del cliente (técnico o de cobranza)',
        // TECNICO se quitó (obs. 60): nadie lo usaba; los técnicos son Personal con cargo técnico.
    ],

    'tipos_empresa' => [
        'EMPRESA_CLIENTE' => 'Empresa - Cliente',
        'EMPRESA_PROVEEDOR' => 'Empresa - Proveedor',
        'INSTITUCION' => 'Institución',
    ],

    'tipos_edificacion' => [
        'EDIFICIO_DEPARTAMENTOS' => 'Edificio de departamentos',
        'EDIFICIO_MIXTO' => 'Edificio mixto (comercial, departamentos y/o oficinas)',
        'CASA_PARTICULAR' => 'Casa particular',
        'OFICINAS' => 'Oficinas',
        'HOTEL' => 'Hotel',
        'HOSPITAL' => 'Hospital / clínica',
        'EDUCATIVO' => 'Universidad / colegio',
        'COMERCIAL' => 'Centro comercial / cine',
    ],

    'unidades_medida' => ['EQP' => 'Equipo', 'SER' => 'Servicio', 'UND' => 'Unidad', 'KG' => 'Kilogramo', 'LT' => 'Litro', 'MT' => 'Metro', 'GLB' => 'Global'],

    'rotacion' => ['ALTO' => 'Alto', 'PROMEDIO' => 'Promedio', 'BAJO' => 'Bajo', 'NO_APROBADO' => 'No aprobado'],

    'tipos_insumo' => ['HERRAMIENTA' => 'Herramienta', 'REPUESTO' => 'Repuesto', 'MATERIAL' => 'Material', 'SERVICIO' => 'Servicio'],

    // Motivo de cada movimiento de almacén: de aquí sale quién tiene las herramientas y qué se gastó en cada visita.
    'motivos_movimiento' => ['COMPRA' => 'Compra', 'INICIAL' => 'Stock inicial', 'CONSUMO' => 'Consumo en una visita', 'PRESTAMO' => 'Préstamo de herramienta', 'DEVOLUCION' => 'Devolución de herramienta', 'AJUSTE' => 'Ajuste de inventario'],

    'tipos_almacen' => ['A' => 'Almacén administrativo', 'H' => 'Almacén de herramientas', 'R' => 'Almacén de repuestos', 'M' => 'Almacén de materiales'],

    'estados_cuota' => ['PENDIENTE' => 'Pendiente de facturar', 'FACTURADA' => 'Facturada', 'COBRADA' => 'Cobrada'],
    // Situación calculada de la cuota (lo que se muestra): las de arriba más VENCIDA (fecha pasada y sin cobrar).
    'situaciones_cuota' => ['PENDIENTE' => 'Pendiente de facturar', 'FACTURADA' => 'Facturada', 'VENCIDA' => 'Vencida', 'COBRADA' => 'Cobrada'],

    // Portal del cobrador: qué cobra, cómo le pagan y en qué va su rendición ante Tesorería.
    'tipos_cobro' => ['MANTENIMIENTO' => 'Mantenimiento', 'CONTRATO' => 'Contrato y renovación'],
    'metodos_pago' => ['EFECTIVO' => 'Efectivo', 'QR' => 'Pago con QR', 'TRANSFERENCIA' => 'Transferencia', 'CHEQUE' => 'Cheque'],
    // Respaldo que Tesorería exige para aprobar cada forma de pago (el efectivo se respalda con el recibo firmado).
    'respaldos_pago' => [
        'QR' => 'Comprobante del pago QR (captura o recibo del banco)',
        'TRANSFERENCIA' => 'Boucher o comprobante de la transferencia',
        'CHEQUE' => 'Foto del cheque',
    ],
    // Lo que el cliente puede pagar por su cuenta desde el portal (el efectivo y el cheque los recibe el cobrador).
    'metodos_pago_portal' => ['QR' => 'Pago con QR', 'TRANSFERENCIA' => 'Transferencia bancaria'],
    'situaciones_tesoreria' => ['PENDIENTE' => 'Por enviar', 'ENVIADO' => 'En Tesorería', 'OBSERVADO' => 'Observado', 'APROBADO' => 'Aprobado'],

    'tipos_ingreso' => ['RECIBO_OFICIAL' => 'Recibo oficial de ingreso', 'TRASPASO_EXTRACTO' => 'Traspaso de ingreso (cobro por extracto)'],

    'tipos_fondo' => ['CARGO_CUENTA' => 'Cargo de cuenta', 'FONDO_VIAJE' => 'Fondo para viajes', 'CAJA_CHICA' => 'Caja chica'],

    // Agenda de Secretaría
    'gerente_general' => env('GERENTE_GENERAL', 'Ing. Mario Paredes'),
    // Correo que recibe los pedidos del catálogo. Sin él, el aviso queda solo en el sistema.
    'gerente_correo' => env('GERENTE_CORREO'),
    'url_sistema' => env('FRONTEND_URL_PORTAL', 'http://127.0.0.1:5173'),
    'zona_horaria' => 'America/La_Paz',
    'situaciones_pedido' => ['PENDIENTE' => 'Pendiente', 'ATENDIDO' => 'Atendido', 'CANCELADO' => 'Cancelado'],
    'tipos_cita' => ['CITA' => 'Cita', 'CONSULTA' => 'Consulta', 'REUNION' => 'Reunión', 'VISITA' => 'Visita a obra', 'PEDIDO' => 'Pedido del catálogo'],
    'situaciones_cita' => ['PROGRAMADA' => 'Programada', 'CONFIRMADA' => 'Confirmada', 'ATENDIDA' => 'Atendida', 'CANCELADA' => 'Cancelada'],

    // Portal del cliente: cuenta a la que se transfiere (hoy es una cuenta de pruebas) y cronograma de mantenimiento.
    'pagos' => [
        'cuenta_destino' => env('PAGOS_CUENTA_DESTINO'),
        'banco' => env('PAGOS_BANCO', 'Banco por definir'),
        // El cliente ve la razón social de la empresa como titular (obs. 34); se cambia con EMPRESA_RAZON_SOCIAL.
        // PAGOS_TITULAR queda solo como referencia interna de quién figura en el banco (la cuenta de pruebas).
        'titular' => env('EMPRESA_RAZON_SOCIAL', 'Compañía Comercial General Industrial Limitada'),
        'titular_interno' => env('PAGOS_TITULAR'),
        'moneda' => 'BOB',
        // QR de cobro. El sistema lo genera solo, con el monto de cada cuota (QrCobroService::tarjeta).
        // Cobranzas puede cambiar estos datos o subir la imagen oficial que le da el banco.
        'qr' => [
            'banco' => 'Banco Unión S.A.',
            'cuenta' => '10000067980637',
            'titular' => env('EMPRESA_RAZON_SOCIAL', 'Compañía Comercial General Industrial Limitada'),
            'glosa' => 'C G I LTDA',
            'monto' => null, // sin monto fijo: cada cuota genera su QR con su monto
            'vence' => '2028-11-03',
            'uso_unico' => false,
            'prueba' => true,
        ],
    ],
    'mantenimiento' => [
        // Frecuencia por defecto de las visitas preventivas (cada contrato puede tener la suya). 21 hábiles ≈ una por mes.
        'intervalo_dias_habiles' => (int) env('MANTENIMIENTO_INTERVALO_DIAS_HABILES', 30),
        // La primera visita cae dentro de estos días hábiles desde el inicio del contrato.
        'primera_visita_dias_habiles' => 5,
        // Visitas que un técnico puede tener en un mismo día.
        'max_visitas_por_dia' => 4,
        // Feriados nacionales de fecha fija (mes-día). Los móviles (Carnaval, Viernes Santo, Corpus Christi) no están.
        'feriados' => ['01-01', '01-22', '05-01', '06-21', '08-06', '11-02', '12-25'],
    ],

    // Parámetros de los aportes de ingeniería (rutas, confiabilidad, prioridad de fallas y cobranza).
    'ingenieria' => [
        // Punto de partida de las rutas: oficina central (Calle Reyes Ortiz 73, La Paz).
        'base' => ['latitud' => -16.5008, 'longitud' => -68.1302],
        // La distancia en línea recta se multiplica por este factor de tortuosidad (calles de La Paz).
        'factor_ruta' => 1.35,
        'velocidad_kmh' => 18,
        'minutos_por_visita' => 75,
        'costo_bs_km' => 2.8,
        // Tiempo máximo de respuesta (horas) por prioridad de falla.
        'objetivo_horas' => ['P1' => 2, 'P2' => 8, 'P3' => 48, 'P4' => 120],
        // Una visita preventiva está "a tiempo" si se hace hasta N días después de lo programado.
        'tolerancia_dias' => 2,
        // Días de gracia para considerar puntual un pago.
        'gracia_pago_dias' => 5,
    ],

    // Regla única de técnico: Personal activo (sin retiro) cuyo cargo está en esta lista (se compara sin tildes ni mayúsculas).
    // La usan el cronograma, la autoasignación, el despacho de emergencias, el panel, «Mi ruta» y la validación de tecnico_id.
    'cargos_tecnicos' => array_filter(array_map('trim', explode(',', env('CARGOS_TECNICOS', 'TECNICO,TECNICO DE CAMPO,TECNICO SUPERVISOR')))),

    // Bandeja de emergencias: alerta (y aviso por correo a quien puede asignar) cuando una emergencia sin técnico
    // ya consumió esta fracción de su tiempo objetivo (0.5 = la mitad).
    'despacho' => ['alerta_fraccion' => 0.5],

    'tipos_visita' => ['PREVENTIVO' => 'Preventivo', 'CORRECTIVO' => 'Correctivo'],

    // Despacho de emergencias: criticidad (con su peso para ordenar la bandeja) y componente afectado.
    'criticidades' => [
        'CRITICA' => ['etiqueta' => 'Crítica', 'descripcion' => 'Personas atrapadas o riesgo para la seguridad', 'peso' => 4, 'gravedad' => 'Crítica'],
        'ALTA' => ['etiqueta' => 'Alta', 'descripcion' => 'Equipo detenido', 'peso' => 3, 'gravedad' => 'Crítica'],
        'MEDIA' => ['etiqueta' => 'Media', 'descripcion' => 'Funciona con fallas', 'peso' => 2, 'gravedad' => 'Moderada'],
        'BAJA' => ['etiqueta' => 'Baja', 'descripcion' => 'Falla menor o estética', 'peso' => 1, 'gravedad' => 'Leve'],
    ],
    'componentes' => [
        'PUERTAS' => 'Puertas',
        'MOTOR_TRACCION' => 'Motor y tracción',
        'FRENOS' => 'Frenos',
        'CONTROL_ELECTRONICO' => 'Control electrónico',
        'CABLES_POLEAS' => 'Cables y poleas',
        'BOTONERA_SENALIZACION' => 'Botonera y señalización',
        'NIVELACION' => 'Nivelación',
        'OTRO' => 'Otro',
    ],
    'situaciones_emergencia' => ['Reportado' => 'Reportado', 'En Proceso' => 'En proceso', 'Solucionado' => 'Solucionado'],
    // Checklist de la visita (obs. 47): se marca por cada equipo atendido.
    'checklist_visita' => [
        'puntos' => ['CABINA' => 'Cabina', 'PUERTAS' => 'Puertas', 'BOTONERA' => 'Botonera', 'FRENOS' => 'Frenos', 'CABLES_POLEAS' => 'Cables y poleas', 'FOSO' => 'Foso', 'CUARTO_MAQUINAS' => 'Cuarto de máquinas'],
        'estados' => ['OK' => 'OK', 'OBSERVADO' => 'Observado', 'CORREGIDO' => 'Corregido'],
    ],
    'situaciones_visita' => ['PROGRAMADA' => 'Programada', 'SOLICITADA' => 'Solicitada por el cliente', 'EN_CURSO' => 'En curso (técnico en sitio)', 'REALIZADA' => 'Realizada', 'REPROGRAMADA' => 'Reprogramada', 'CANCELADA' => 'Cancelada'],

    // Quien emite las facturas y recibos (los datos fiscales reales se cargan en el .env).
    'emisor' => [
        'razon_social' => env('EMPRESA_RAZON_SOCIAL', 'Compañía Comercial General Industrial Limitada'),
        'nombre_comercial' => env('EMPRESA_NOMBRE', 'CGI Ltda. - OTIS'),
        'nit' => env('EMPRESA_NIT', '1018533029'),
        'direccion' => env('EMPRESA_DIRECCION', 'Calle Reyes Ortiz Nº 73, Edificio Gundlach Torre Oeste, Piso Nº 15, Zona Central'),
        'ciudad' => env('EMPRESA_CIUDAD', 'La Paz'),
        'telefono' => env('EMPRESA_TELEFONO', '2337676'),
        'correo' => env('EMPRESA_CORREO'),
        'actividad' => 'Venta, instalación y mantenimiento de ascensores',
        // Datos de la factura (formato de la representación gráfica del SIN).
        'sucursal' => 'CASA MATRIZ',
        'punto_venta' => 1,
        'codigo_servicio' => '10011',
        // Recibo oficial de cobranza impreso (talonario R-08-01).
        'recibo' => [
            'codigo' => 'R-08-01',
            'version' => '1',
            'direccion' => 'C. Reyes Ortiz No. 73 esq. Federico Suazo. Edificio Torres Gundlach Torre Oeste, piso 15',
            'telefono' => '2-2337696',
        ],
    ],

    'monedas' => ['BOB' => 'Bolivianos', 'USD' => 'Dólares'],

    // ---------------------------------------------------------------- Recursos humanos (Ley General del Trabajo)
    'tipos_contrato_laboral' => ['INDEFINIDO' => 'Plazo indefinido', 'PLAZO_FIJO' => 'Plazo fijo', 'EVENTUAL' => 'Eventual / por obra', 'CONSULTOR' => 'Consultor en línea'],
    'sexos' => ['F' => 'Femenino', 'M' => 'Masculino'],
    'estados_civiles' => ['SOLTERO' => 'Soltero(a)', 'CASADO' => 'Casado(a)', 'DIVORCIADO' => 'Divorciado(a)', 'VIUDO' => 'Viudo(a)', 'CONVIVIENTE' => 'Unión libre'],
    'motivos_retiro' => [
        'RENUNCIA' => 'Renuncia voluntaria',
        'DESPIDO' => 'Despido sin causa justificada',
        'DESPIDO_CAUSA' => 'Despido con causa justificada (art. 16 LGT)',
        'FIN_CONTRATO' => 'Conclusión de contrato',
        'JUBILACION' => 'Jubilación',
        'FALLECIMIENTO' => 'Fallecimiento',
    ],
    'tipos_asistencia' => ['PRESENTE' => 'Presente', 'FALTA' => 'Falta', 'PERMISO' => 'Permiso', 'VACACION' => 'Vacación', 'LICENCIA' => 'Licencia', 'FERIADO' => 'Feriado'],
    'tipos_ausencia' => [
        'VACACION' => 'Vacación',
        'PERMISO' => 'Permiso personal',
        'LICENCIA_MEDICA' => 'Licencia médica (baja CNS)',
        'LICENCIA_MATERNIDAD' => 'Licencia de maternidad',
        'LICENCIA_PATERNIDAD' => 'Licencia de paternidad',
        'DUELO' => 'Licencia por duelo',
        'CUMPLEANOS' => 'Medio día por cumpleaños',
        'OTRO' => 'Otro',
    ],
    'tipos_planilla' => ['SUELDOS' => 'Sueldos y salarios', 'AGUINALDO' => 'Aguinaldo de Navidad'],
    'rrhh' => [
        // Salario mínimo nacional vigente: sirve de base para el bono de antigüedad y el RC-IVA. Confirmar cada gestión.
        'salario_minimo' => (float) env('RRHH_SALARIO_MINIMO', 2750),
        'horas_mes' => 240,          // 8 h x 30 días: base para el valor de la hora extra
        'recargo_hora_extra' => 2.0, // la hora extra se paga al doble (art. 55 LGT)
        'hora_entrada' => '08:30',
        'tolerancia_minutos' => 10,  // atraso tolerado antes de descontar
        // Aportes laborales al sistema de pensiones (se descuentan del total ganado).
        'aportes_laborales' => ['vejez' => 10.0, 'riesgo_comun' => 1.71, 'comision' => 0.5, 'solidario' => 0.5],
        // Aporte nacional solidario: % sobre lo que pasa cada tramo del total ganado.
        'aporte_nacional_solidario' => [[13000, 1.0], [25000, 5.0], [35000, 10.0]],
        // Aportes patronales (los paga la empresa, no se descuentan al trabajador).
        'aportes_patronales' => ['cns' => 10.0, 'riesgo_profesional' => 1.71, 'provivienda' => 2.0, 'solidario' => 3.0],
        'rc_iva' => 13.0,            // sobre lo que pasa de 2 salarios mínimos (sin Form. 110)
        // Bono de antigüedad: % de 3 salarios mínimos según años trabajados (DS 21060 / DS 21137).
        'bono_antiguedad' => [[2, 5], [5, 11], [8, 18], [11, 26], [15, 34], [20, 42], [25, 50]],
        // Vacación anual en días hábiles según el año de servicio que se cumple (art. 44 LGT, DS 17288):
        // del 1.º al 5.º año 15 días, del 6.º al 10.º 20 días y desde el 11.º 30 días.
        'vacaciones' => [[1, 15], [6, 20], [11, 30]],
        // Gestiones de vacación que se pueden acumular; lo que no se tomó antes de eso se pierde (prescribe).
        'vacaciones_acumulables' => 2,
    ],

    // Precios de venta a partir del precio de compra FOB. Los factores se deducen de un solo
    // ejemplo del SOFIA (FOB 10 -> base 18.29 -> cliente 21.39). Hay que confirmarlos con la empresa.
    'factor_venta_base' => 1.829,
    'factor_venta_cliente' => 2.139,
    'tipo_cambio_usd' => 6.96,
];
