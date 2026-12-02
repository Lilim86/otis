import {
  compras, facturasProveedor, ordenesCancelacion, ingresosTesoreria, traspasosCuentas, fondosRendir, rendicionesFondo,
  contratosTecnicos, clasificadoresTecnicos, ordenesMantenimiento, productosCatalogo,
} from '@/services'
import { bs, fecha, nombrePersona } from './comun'

/**
 * Revisión integral – Fase 5 (obs. 56 y 58): pantallas que tenían API pero no pantalla en el sistema.
 * Cada módulo entra en el menú de su área (ver modulos/index.js).
 */

const cuenta = (c) => (c ? `${c.banco?.sigla || c.banco?.nombre || ''} ${c.numero_cuenta}`.trim() : '—')
const proveedor = (f) => f.proveedor_empresa?.denominacion ?? (f.proveedor ? nombrePersona(f.proveedor) : '—')

// ------------------------------------------------------------------ Almacenes: compras y facturas de proveedor

const compra = {
  clave: 'compras',
  titulo: 'Compras',
  servicio: compras,
  aprobacion: true,
  busqueda: 'Buscar por código, oficina u observación',
  columnas: [
    { clave: 'codigo_compra', etiqueta: 'Código' },
    { clave: 'fecha_compra', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha_compra) },
    { clave: 'proveedor', etiqueta: 'Proveedor', valor: proveedor },
    { clave: 'almacen', etiqueta: 'Almacén', valor: (f) => f.almacen?.nombre ?? '—' },
    { clave: 'items', etiqueta: 'Ítems', valor: (f) => f.detalles?.length ?? 0 },
    { clave: 'total_bs', etiqueta: 'Total', valor: (f) => bs(f.total_bs) },
    { clave: 'facturas', etiqueta: 'Facturas', valor: (f) => f.facturas?.length ?? 0 },
  ],
  filtros: [],
  secciones: [
    {
      titulo: 'Compra',
      campos: [
        { clave: 'codigo_compra', etiqueta: 'Código de compra', requerido: true },
        { clave: 'fecha_compra', etiqueta: 'Fecha', tipo: 'fecha', requerido: true },
        { clave: 'proveedor_empresa_id', etiqueta: 'Proveedor (empresa)', tipo: 'select', remoto: { servicio: 'empresas', texto: 'denominacion' } },
        { clave: 'proveedor_id', etiqueta: 'Proveedor (persona, si no es empresa)', tipo: 'select', remoto: { servicio: 'personas', texto: nombrePersona, params: { tipo_persona: 'PROVEEDOR_INDIVIDUAL' } } },
        { clave: 'almacen_id', etiqueta: 'Almacén que recibe', tipo: 'select', remoto: { servicio: 'almacenes', texto: 'nombre' } },
        { clave: 'regional_id', etiqueta: 'Regional', tipo: 'select', remoto: { servicio: 'departamentos', texto: 'nombre' } },
        { clave: 'unidad_oficina', etiqueta: 'Unidad / oficina' },
        { clave: 'observacion', etiqueta: 'Observación', tipo: 'textarea' },
      ],
    },
    {
      titulo: 'Detalle',
      campos: [
        {
          clave: 'detalles',
          etiqueta: 'Bienes comprados',
          tipo: 'detalle',
          valorInicial: (f) => (f.detalles ?? []).map((d) => ({ insumo_id: d.insumo_id, cantidad: d.cantidad, precio_unitario_bs: d.precio_unitario_bs })),
          columnas: [
            { clave: 'insumo_id', etiqueta: 'Bien', remoto: { servicio: 'insumos', texto: (i) => `${i.codigo} · ${i.descripcion}` } },
            { clave: 'cantidad', etiqueta: 'Cantidad', tipo: 'numero', defecto: 1 },
            { clave: 'precio_unitario_bs', etiqueta: 'Precio unitario (Bs)', tipo: 'numero' },
          ],
        },
      ],
    },
  ],
}

const facturaProveedor = {
  clave: 'facturas-proveedor',
  titulo: 'Facturas de proveedor',
  servicio: facturasProveedor,
  aprobacion: true,
  busqueda: 'Buscar por número o concepto',
  columnas: [
    { clave: 'nro_factura', etiqueta: 'Factura N°' },
    { clave: 'fecha_factura', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha_factura) },
    { clave: 'compra', etiqueta: 'Compra', valor: (f) => f.compra?.codigo_compra ?? '—' },
    { clave: 'importe_bs', etiqueta: 'Importe', valor: (f) => bs(f.importe_bs) },
    { clave: 'concepto', etiqueta: 'Concepto' },
  ],
  filtros: [],
  secciones: [
    {
      titulo: 'Factura',
      campos: [
        { clave: 'compra_id', etiqueta: 'Compra', tipo: 'select', requerido: true, remoto: { servicio: 'compras', texto: (c) => `${c.codigo_compra} · ${bs(c.total_bs)}` } },
        { clave: 'nro_factura', etiqueta: 'Número de factura', requerido: true },
        { clave: 'fecha_factura', etiqueta: 'Fecha', tipo: 'fecha', requerido: true },
        { clave: 'importe_bs', etiqueta: 'Importe (Bs)', tipo: 'numero', requerido: true },
        { clave: 'concepto', etiqueta: 'Concepto' },
      ],
    },
  ],
}

// ------------------------------------------------------------------ Financiero: pagos, tesorería y fondos

const ordenCancelacion = {
  clave: 'ordenes-cancelacion',
  titulo: 'Órdenes de cancelación (pago a proveedores)',
  servicio: ordenesCancelacion,
  aprobacion: true,
  busqueda: 'Buscar por número, depósito o concepto',
  columnas: [
    { clave: 'nro_oc', etiqueta: 'O.C. N°' },
    { clave: 'fecha_pago', etiqueta: 'Fecha de pago', valor: (f) => fecha(f.fecha_pago) },
    { clave: 'compra', etiqueta: 'Compra', valor: (f) => f.compra?.codigo_compra ?? '—' },
    { clave: 'factura', etiqueta: 'Factura', valor: (f) => f.factura?.nro_factura ?? '—' },
    { clave: 'cuenta', etiqueta: 'Cuenta de origen', valor: (f) => cuenta(f.cuenta_origen) },
    { clave: 'pagado_bs', etiqueta: 'Pagado', valor: (f) => bs(f.pagado_bs) },
  ],
  filtros: [],
  secciones: [
    {
      titulo: 'Pago',
      campos: [
        { clave: 'nro_oc', etiqueta: 'Número de O.C.', requerido: true },
        { clave: 'fecha_pago', etiqueta: 'Fecha de pago', tipo: 'fecha', requerido: true },
        { clave: 'compra_id', etiqueta: 'Compra', tipo: 'select', remoto: { servicio: 'compras', texto: (c) => `${c.codigo_compra} · ${bs(c.total_bs)}` } },
        { clave: 'factura_proveedor_id', etiqueta: 'Factura del proveedor', tipo: 'select', remoto: { servicio: 'facturasProveedor', depende: 'compra_id', texto: (f) => `${f.nro_factura} · ${bs(f.importe_bs)}` } },
        { clave: 'cuenta_origen_id', etiqueta: 'Cuenta de origen', tipo: 'select', remoto: { servicio: 'cuentasBancarias', texto: 'numero_cuenta' } },
        { clave: 'comprobante_deposito', etiqueta: 'Comprobante / depósito' },
        { clave: 'pagado_bs', etiqueta: 'Pagado (Bs)', tipo: 'numero', requerido: true },
        { clave: 'pagado_usd', etiqueta: 'Pagado (USD)', tipo: 'numero' },
        { clave: 'concepto', etiqueta: 'Concepto' },
      ],
    },
  ],
}

const ingresoTesoreria = {
  clave: 'ingresos-tesoreria',
  titulo: 'Ingresos de tesorería',
  servicio: ingresosTesoreria,
  aprobacion: true,
  busqueda: 'Buscar por recibo o concepto',
  columnas: [
    { clave: 'nro_recibo', etiqueta: 'Recibo N°' },
    { clave: 'fecha', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha) },
    { clave: 'tipo', etiqueta: 'Tipo', catalogo: 'tipos_ingreso' },
    { clave: 'cuenta', etiqueta: 'Cuenta', valor: (f) => cuenta(f.cuenta_bancaria) },
    { clave: 'monto_bs', etiqueta: 'Monto', valor: (f) => bs(f.monto_bs) },
    { clave: 'concepto', etiqueta: 'Concepto' },
  ],
  filtros: [{ clave: 'tipo', etiqueta: 'Tipo', catalogo: 'tipos_ingreso' }],
  secciones: [
    {
      titulo: 'Ingreso',
      campos: [
        { clave: 'tipo', etiqueta: 'Tipo', tipo: 'select', catalogo: 'tipos_ingreso', requerido: true },
        { clave: 'nro_recibo', etiqueta: 'Número de recibo', requerido: true },
        { clave: 'fecha', etiqueta: 'Fecha', tipo: 'fecha', requerido: true },
        { clave: 'cuenta_bancaria_id', etiqueta: 'Cuenta donde entra', tipo: 'select', requerido: true, remoto: { servicio: 'cuentasBancarias', texto: 'numero_cuenta' } },
        { clave: 'monto_bs', etiqueta: 'Monto (Bs)', tipo: 'numero' },
        { clave: 'monto_usd', etiqueta: 'Monto (USD)', tipo: 'numero' },
        { clave: 'concepto', etiqueta: 'Concepto' },
      ],
    },
  ],
}

const traspaso = {
  clave: 'traspasos-cuentas',
  titulo: 'Traspasos entre cuentas',
  servicio: traspasosCuentas,
  aprobacion: true,
  busqueda: 'Buscar por referencia o concepto',
  columnas: [
    { clave: 'fecha', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha) },
    { clave: 'origen', etiqueta: 'Desde', valor: (f) => cuenta(f.cuenta_origen) },
    { clave: 'destino', etiqueta: 'Hacia', valor: (f) => cuenta(f.cuenta_destino) },
    { clave: 'monto', etiqueta: 'Monto', valor: (f) => Number(f.monto).toLocaleString('es-BO', { minimumFractionDigits: 2 }) },
    { clave: 'referencia', etiqueta: 'Referencia' },
  ],
  filtros: [],
  secciones: [
    {
      titulo: 'Traspaso',
      campos: [
        { clave: 'fecha', etiqueta: 'Fecha', tipo: 'fecha', requerido: true },
        { clave: 'cuenta_origen_id', etiqueta: 'Cuenta de origen', tipo: 'select', requerido: true, remoto: { servicio: 'cuentasBancarias', texto: 'numero_cuenta' } },
        { clave: 'cuenta_destino_id', etiqueta: 'Cuenta de destino (misma moneda)', tipo: 'select', requerido: true, remoto: { servicio: 'cuentasBancarias', texto: 'numero_cuenta' } },
        { clave: 'monto', etiqueta: 'Monto', tipo: 'numero', requerido: true },
        { clave: 'referencia', etiqueta: 'Referencia' },
        { clave: 'concepto', etiqueta: 'Concepto' },
      ],
    },
  ],
}

const fondo = {
  clave: 'fondos-rendir',
  titulo: 'Fondos a rendir',
  servicio: fondosRendir,
  aprobacion: true,
  busqueda: 'Buscar por código o concepto',
  columnas: [
    { clave: 'codigo', etiqueta: 'Código' },
    { clave: 'tipo', etiqueta: 'Tipo', catalogo: 'tipos_fondo' },
    { clave: 'responsable', etiqueta: 'Responsable', valor: (f) => (f.responsable ? nombrePersona(f.responsable) : '—') },
    { clave: 'fecha', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha) },
    { clave: 'monto_asignado_bs', etiqueta: 'Asignado', valor: (f) => bs(f.monto_asignado_bs) },
    { clave: 'total_rendido_bs', etiqueta: 'Rendido', valor: (f) => bs(f.total_rendido_bs ?? 0) },
    { clave: 'saldo', etiqueta: 'Por rendir', valor: (f) => bs(Number(f.monto_asignado_bs) - Number(f.total_rendido_bs ?? 0)) },
  ],
  filtros: [{ clave: 'tipo', etiqueta: 'Tipo', catalogo: 'tipos_fondo' }],
  secciones: [
    {
      titulo: 'Fondo',
      campos: [
        { clave: 'tipo', etiqueta: 'Tipo', tipo: 'select', catalogo: 'tipos_fondo', requerido: true },
        { clave: 'codigo', etiqueta: 'Código', requerido: true },
        { clave: 'responsable_id', etiqueta: 'Responsable', tipo: 'select', requerido: true, remoto: { servicio: 'personas', texto: nombrePersona } },
        { clave: 'regional_id', etiqueta: 'Regional', tipo: 'select', remoto: { servicio: 'departamentos', texto: 'nombre' } },
        { clave: 'fecha', etiqueta: 'Fecha de entrega', tipo: 'fecha', requerido: true },
        { clave: 'monto_asignado_bs', etiqueta: 'Monto asignado (Bs)', tipo: 'numero', requerido: true },
        { clave: 'concepto', etiqueta: 'Concepto' },
      ],
    },
  ],
}

const rendicion = {
  clave: 'rendiciones-fondo',
  titulo: 'Rendiciones de fondos',
  servicio: rendicionesFondo,
  aprobacion: true,
  busqueda: 'Buscar por comprobante o concepto',
  columnas: [
    { clave: 'fondo', etiqueta: 'Fondo', valor: (f) => f.fondo?.codigo ?? '—' },
    { clave: 'fecha', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha) },
    { clave: 'nro_comprobante', etiqueta: 'Comprobante' },
    { clave: 'concepto', etiqueta: 'Concepto' },
    { clave: 'monto_bs', etiqueta: 'Monto', valor: (f) => bs(f.monto_bs) },
  ],
  filtros: [],
  secciones: [
    {
      titulo: 'Rendición',
      campos: [
        // Solo se rinde un fondo ya aprobado (entregado).
        { clave: 'fondo_id', etiqueta: 'Fondo (aprobado)', tipo: 'select', requerido: true, remoto: { servicio: 'fondosRendir', texto: (f) => `${f.codigo} · ${bs(f.monto_asignado_bs)}`, params: { estado_registro: 'APR' } } },
        { clave: 'fecha', etiqueta: 'Fecha', tipo: 'fecha', requerido: true },
        { clave: 'nro_comprobante', etiqueta: 'Número de comprobante' },
        { clave: 'concepto', etiqueta: 'Concepto', requerido: true },
        { clave: 'monto_bs', etiqueta: 'Monto (Bs)', tipo: 'numero', requerido: true },
      ],
    },
  ],
}

// ------------------------------------------------------------------ Recursos humanos

const contratoTecnico = {
  clave: 'contratos-tecnicos',
  titulo: 'Contratos de técnicos',
  servicio: contratosTecnicos,
  aprobacion: true,
  busqueda: 'Buscar por objeto del contrato',
  columnas: [
    { clave: 'personal', etiqueta: 'Técnico', valor: (f) => (f.personal ? `${f.personal.nombres} ${f.personal.apellidos}` : '—') },
    { clave: 'fecha_inicio', etiqueta: 'Desde', valor: (f) => fecha(f.fecha_inicio) },
    { clave: 'fecha_fin', etiqueta: 'Hasta', valor: (f) => fecha(f.fecha_fin) },
    { clave: 'monto_mensual_bs', etiqueta: 'Mensual', valor: (f) => bs(f.monto_mensual_bs) },
    { clave: 'objeto', etiqueta: 'Objeto' },
  ],
  filtros: [],
  secciones: [
    {
      titulo: 'Contrato',
      campos: [
        { clave: 'personal_id', etiqueta: 'Técnico', tipo: 'select', requerido: true, remoto: { servicio: 'personal', texto: (p) => `${p.apellidos} ${p.nombres}` } },
        { clave: 'fecha_inicio', etiqueta: 'Desde', tipo: 'fecha', requerido: true },
        { clave: 'fecha_fin', etiqueta: 'Hasta', tipo: 'fecha', requerido: true },
        { clave: 'monto_mensual_bs', etiqueta: 'Monto mensual (Bs)', tipo: 'numero', requerido: true },
        { clave: 'objeto', etiqueta: 'Objeto del contrato', tipo: 'textarea', requerido: true },
      ],
    },
  ],
}

// ------------------------------------------------------------------ Técnico

const clasificador = {
  clave: 'clasificadores-tecnicos',
  titulo: 'Clasificadores técnicos',
  servicio: clasificadoresTecnicos,
  aprobacion: false,
  busqueda: 'Buscar por nombre o descripción',
  columnas: [
    { clave: 'nombre', etiqueta: 'Nombre' },
    { clave: 'descripcion', etiqueta: 'Descripción' },
  ],
  filtros: [],
  secciones: [{ titulo: 'Clasificador', campos: [{ clave: 'nombre', etiqueta: 'Nombre', requerido: true }, { clave: 'descripcion', etiqueta: 'Descripción' }] }],
}

const ordenMantenimiento = {
  clave: 'ordenes-mantenimiento',
  titulo: 'Órdenes de mantenimiento',
  servicio: ordenesMantenimiento,
  aprobacion: false,
  busqueda: 'Buscar por código, equipo o trabajo',
  // Finalizar descuenta del almacén único lo utilizado.
  accionesFila: [
    {
      etiqueta: 'Finalizar',
      permiso: 'ordenes-mantenimiento.editar',
      recargar: true,
      visible: (f) => f.situacion !== 'Finalizado',
      async ejecutar(f) {
        const usa = f.insumo ? ` y descontar ${f.cantidad_utilizada ?? 0} de «${f.insumo.descripcion}» del almacén` : ''
        if (!window.confirm(`¿Finalizar la orden ${f.codigo_orden}${usa}?`)) return
        await ordenesMantenimiento.finalizar(f.id)
        return `Orden ${f.codigo_orden} finalizada.`
      },
    },
  ],
  columnas: [
    { clave: 'codigo_orden', etiqueta: 'Orden' },
    { clave: 'fecha_programada', etiqueta: 'Programada', valor: (f) => fecha(f.fecha_programada) },
    { clave: 'equipo', etiqueta: 'Equipo', valor: (f) => (f.equipo ? `${f.equipo.codigo} · ${f.equipo.edificio?.denominacion ?? ''}` : f.equipo_ascensor ?? '—') },
    { clave: 'insumo', etiqueta: 'Repuesto / material', valor: (f) => (f.insumo ? `${f.insumo.descripcion} × ${f.cantidad_utilizada ?? 0}` : '—') },
    { clave: 'situacion', etiqueta: 'Situación' },
  ],
  filtros: [{ clave: 'situacion', etiqueta: 'Situación', opciones: ['Pendiente', 'En Proceso', 'Finalizado'].map((s) => ({ valor: s, texto: s })) }],
  secciones: [
    {
      titulo: 'Orden',
      campos: [
        { clave: 'codigo_orden', etiqueta: 'Código', requerido: true },
        { clave: 'equipo_id', etiqueta: 'Equipo', tipo: 'select', requerido: true, remoto: { servicio: 'equipos', texto: (e) => `${e.codigo} · ${e.descripcion}`, grupo: (e) => e.edificio?.denominacion ?? 'Sin edificio' } },
        { clave: 'fecha_programada', etiqueta: 'Fecha programada', tipo: 'fecha', requerido: true },
        { clave: 'situacion', etiqueta: 'Situación', tipo: 'select', opciones: [{ valor: 'Pendiente', texto: 'Pendiente' }, { valor: 'En Proceso', texto: 'En proceso' }], defecto: 'Pendiente' },
        { clave: 'descripcion_trabajo', etiqueta: 'Trabajo a realizar', tipo: 'textarea', requerido: true },
      ],
    },
    {
      titulo: 'Lo que se usa (sale del almacén al finalizar)',
      campos: [
        { clave: 'insumo_id', etiqueta: 'Repuesto o material', tipo: 'select', remoto: { servicio: 'insumos', texto: (i) => `${i.codigo} · ${i.descripcion}` } },
        { clave: 'almacen_id', etiqueta: 'Almacén', tipo: 'select', remoto: { servicio: 'almacenes', texto: 'nombre' } },
        { clave: 'cantidad_utilizada', etiqueta: 'Cantidad', tipo: 'numero' },
      ],
    },
  ],
}

// ------------------------------------------------------------------ Comercial: catálogo del portal

const productoCatalogo = {
  clave: 'productos-catalogo',
  titulo: 'Productos del catálogo',
  servicio: productosCatalogo,
  aprobacion: false,
  busqueda: 'Buscar por código, nombre o categoría',
  columnas: [
    { clave: 'orden', etiqueta: 'Orden' },
    { clave: 'codigo', etiqueta: 'Código' },
    { clave: 'categoria', etiqueta: 'Categoría' },
    { clave: 'nombre', etiqueta: 'Nombre' },
    { clave: 'especificaciones', etiqueta: 'Especificaciones', valor: (f) => (f.especificaciones?.length ?? 0) },
  ],
  filtros: [],
  secciones: [
    {
      titulo: 'Producto (lo ve el cliente en su portal)',
      campos: [
        { clave: 'codigo', etiqueta: 'Código', requerido: true },
        { clave: 'categoria', etiqueta: 'Categoría (p. ej. Ascensores de pasajeros)', requerido: true },
        { clave: 'nombre', etiqueta: 'Nombre', requerido: true },
        { clave: 'orden', etiqueta: 'Orden en el catálogo', tipo: 'numero', defecto: 0 },
        { clave: 'descripcion', etiqueta: 'Descripción', tipo: 'textarea' },
        {
          clave: 'especificaciones_texto',
          etiqueta: 'Especificaciones (una por línea: «Capacidad: 8 personas»)',
          tipo: 'textarea',
          valorInicial: (f) => (f.especificaciones ?? []).map((e) => `${e.etiqueta}: ${e.valor}`).join('\n'),
        },
        { clave: 'imagen_url', etiqueta: 'Imagen (URL)' },
        { clave: 'catalogo_url', etiqueta: 'Catálogo PDF (URL)' },
      ],
    },
  ],
}

export const administrativos = [
  compra, facturaProveedor, ordenCancelacion, ingresoTesoreria, traspaso, fondo, rendicion,
  contratoTecnico, clasificador, ordenMantenimiento, productoCatalogo,
]
