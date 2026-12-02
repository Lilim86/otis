import { bancos, cuentasBancarias, cobranzas, pagosClientes, comprobantes, comprobantePagoCliente } from '@/services'
import ModelosComprobante from '@/components/ModelosComprobante.vue'
import { bs, fecha } from './comun'

// Un contrato anulado no se ofrece para cobrar, salvo que ya sea el de la cobranza que se está editando.
const contratoDisponible = (contrato, form) => contrato.estado_registro !== 'ANL' || String(contrato.id) === String(form.contrato_id)

export const financiero = [
  {
    clave: 'bancos',
    titulo: 'Bancos y entidades',
    servicio: bancos,
    aprobacion: false,
    busqueda: 'Buscar por nombre o sigla',
    columnas: [
      { clave: 'nombre', etiqueta: 'Banco' },
      { clave: 'sigla', etiqueta: 'Sigla' },
    ],
    filtros: [],
    secciones: [{ titulo: 'Datos', campos: [{ clave: 'nombre', etiqueta: 'Nombre', requerido: true }, { clave: 'sigla', etiqueta: 'Sigla' }] }],
  },
  {
    clave: 'cuentas-bancarias',
    titulo: 'Cuentas bancarias',
    servicio: cuentasBancarias,
    aprobacion: false,
    busqueda: 'Buscar por número de cuenta',
    columnas: [
      { clave: 'banco', etiqueta: 'Banco', valor: (f) => f.banco?.nombre ?? '—' },
      { clave: 'numero_cuenta', etiqueta: 'Cuenta' },
      { clave: 'moneda', etiqueta: 'Moneda', catalogo: 'monedas' },
    ],
    filtros: [],
    secciones: [
      {
        titulo: 'Cuenta',
        campos: [
          { clave: 'banco_id', etiqueta: 'Banco', tipo: 'select', requerido: true, remoto: { servicio: 'bancos', texto: 'nombre' } },
          { clave: 'numero_cuenta', etiqueta: 'Número de cuenta', requerido: true },
          { clave: 'moneda', etiqueta: 'Moneda', tipo: 'select', catalogo: 'monedas', requerido: true, defecto: 'BOB' },
        ],
      },
    ],
  },
  {
    clave: 'cobranzas',
    titulo: 'Seguimiento de cobranzas',
    servicio: cobranzas,
    aprobacion: true,
    // Una cobranza aprobada es dinero cobrado: no se edita ni se borra, se anula (y su cuota se reabre).
    bloquearAprobados: true,
    usaEstado: false,
    cabecera: ModelosComprobante,
    // Facturas, recibos oficiales y envío por correo: solo para cobranzas aprobadas.
    accionesFila: [
      { etiqueta: 'Recibo', permiso: 'comprobantes.ver', visible: (f) => f.estado_registro === 'APR' && Number(f.cobrado_bs) > 0, ejecutar: (f) => comprobantes.ver(f.id, 'recibo') },
      { etiqueta: 'Factura', permiso: 'comprobantes.ver', visible: (f) => f.estado_registro === 'APR', ejecutar: (f) => comprobantes.ver(f.id, 'factura') },
      {
        etiqueta: 'Enviar por correo',
        permiso: 'comprobantes.crear',
        visible: (f) => f.estado_registro === 'APR',
        async ejecutar(f) {
          const tipo = window.prompt('¿Qué enviar? Escribe "recibo" o "factura"', Number(f.cobrado_bs) > 0 ? 'recibo' : 'factura')?.trim().toLowerCase()
          if (!tipo) return
          const correo = window.prompt('Correo del cliente (déjalo vacío para usar el de la empresa):', f.contrato?.empresa?.correo_contacto ?? '')
          if (correo === null) return
          return (await comprobantes.enviar(f.id, tipo, correo.trim())).message
        },
      },
    ],
    busqueda: 'Buscar por concepto, factura o recibo',
    columnas: [
      { clave: 'fecha_cobro', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha_cobro) },
      { clave: 'cliente', etiqueta: 'Cliente', valor: (f) => f.contrato?.empresa?.denominacion ?? '—' },
      { clave: 'edificio', etiqueta: 'Edificio', valor: (f) => f.contrato?.edificio?.denominacion ?? '—' },
      { clave: 'concepto', etiqueta: 'Concepto' },
      { clave: 'monto_facturado', etiqueta: 'Facturado', valor: (f) => bs(f.monto_facturado) },
      { clave: 'cobrado_bs', etiqueta: 'Cobrado', valor: (f) => bs(f.cobrado_bs) },
      { clave: 'metodo_pago', etiqueta: 'Forma de pago', catalogo: 'metodos_pago' },
      { clave: 'nro_recibo', etiqueta: 'Recibo N°', valor: (f) => f.nro_recibo ?? (f.estado_registro === 'REG' ? 'Al aprobar' : '—') },
      { clave: 'cobrador', etiqueta: 'Cobrador', valor: (f) => (f.cobrador ? `${f.cobrador.primer_apellido ?? ''} ${f.cobrador.nombres ?? ''}`.trim() : '—') },
    ],
    filtros: [],
    secciones: [
      {
        // El cliente y el edificio salen de sus contratos: el recibo queda vinculado a quien pagó.
        titulo: 'Cliente del recibo',
        campos: [
          {
            clave: 'empresa_id',
            etiqueta: 'Cliente',
            tipo: 'select',
            requerido: true,
            soloFormulario: true,
            valorInicial: (f) => f.contrato?.empresa_id,
            remoto: { servicio: 'empresas', texto: 'denominacion' },
            alElegir(form, empresa) {
              form.factura_a_nombre = empresa?.denominacion ?? ''
              form.nit_facturado = empresa?.nit ?? ''
            },
          },
          {
            clave: 'edificio_id',
            etiqueta: 'Edificio',
            tipo: 'select',
            requerido: true,
            soloFormulario: true,
            valorInicial: (f) => f.contrato?.edificio_id,
            remoto: { servicio: 'contratos', depende: 'empresa_id', valor: 'edificio_id', texto: (c) => c.edificio?.denominacion ?? `Edificio #${c.edificio_id}`, filtrar: contratoDisponible, autoUnico: true },
          },
          {
            clave: 'contrato_id',
            etiqueta: 'Contrato',
            tipo: 'select',
            requerido: true,
            remoto: { servicio: 'contratos', depende: 'edificio_id', tambien: ['empresa_id'], texto: (c) => c.codigo_contrato ?? `Contrato #${c.id}`, filtrar: contratoDisponible, autoUnico: true },
          },
          { clave: 'factura_a_nombre', etiqueta: 'Recibí de (a nombre de)' },
          { clave: 'nit_facturado', etiqueta: 'NIT' },
        ],
      },
      {
        titulo: 'Cobranza',
        campos: [
          {
            clave: 'cuota_id',
            etiqueta: 'Cuota',
            tipo: 'select',
            remoto: { servicio: 'cuotasContrato', depende: 'contrato_id', texto: (c) => `Cuota ${c.nro_cuota} · ${bs(c.monto_bs)} · ${c.estado_cuota}` },
            alElegir(form, cuota) {
              if (!cuota) return
              form.monto_facturado = cuota.monto_bs
              form.concepto = cuota.concepto || `Cuota ${cuota.nro_cuota}`
            },
          },
          { clave: 'concepto', etiqueta: 'Concepto', requerido: true },
          { clave: 'monto_facturado', etiqueta: 'Monto facturado (Bs)', tipo: 'numero', requerido: true },
          { clave: 'cobrado_bs', etiqueta: 'Cobrado (Bs)', tipo: 'numero' },
          { clave: 'fecha_cobro', etiqueta: 'Fecha de cobro', tipo: 'fecha', requerido: true },
          { clave: 'metodo_pago', etiqueta: 'Forma de pago', tipo: 'select', catalogo: 'metodos_pago', requerido: true, defecto: 'EFECTIVO' },
          { clave: 'cuenta_bancaria_id', etiqueta: 'Cuenta bancaria (QR o transferencia)', tipo: 'select', remoto: { servicio: 'cuentasBancarias', texto: 'numero_cuenta' } },
          { clave: 'nro_cheque', etiqueta: 'Nro. de cheque' },
          { clave: 'banco_cheque', etiqueta: 'Banco del cheque' },
          { clave: 'nro_factura', etiqueta: 'Nro. de factura' },
          // El número del recibo oficial lo da el sistema al aprobar; aquí solo la referencia del talonario físico.
          { clave: 'nro_talonario', etiqueta: 'Nro. del talonario (referencia, opcional)' },
          { clave: 'comprobante_deposito', etiqueta: 'Nro. de operación (QR / transferencia)' },
        ],
      },
    ],
  },
  {
    clave: 'pagos-clientes',
    titulo: 'Pagos de clientes (QR y transferencia)',
    servicio: pagosClientes,
    aprobacion: true,
    sinFormulario: true,
    accionesFila: [{ etiqueta: 'Ver comprobante', permiso: 'pagos-clientes.ver', visible: (f) => !!f.comprobante_nombre, ejecutar: (f) => comprobantePagoCliente(f.id) }],
    // En verificación se «rechaza»; ya confirmado se «anula»: se anula su cobranza y la cuota vuelve a quedar pendiente.
    etiquetas: { aprobar: 'Confirmar', anular: (f) => (f.estado_registro === 'APR' ? 'Anular' : 'Rechazar') },
    pedirMotivo: (f) => (f.estado_registro === 'APR'
      ? 'Anular un pago confirmado anula su cobranza y reabre la cuota. Motivo (el cliente lo verá):'
      : 'Motivo del rechazo (el cliente lo verá):'),
    busqueda: 'Buscar por nro. de transacción o banco',
    columnas: [
      { clave: 'fecha_pago', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha_pago) },
      { clave: 'empresa', etiqueta: 'Cliente', valor: (f) => f.empresa?.denominacion ?? '—' },
      { clave: 'contrato', etiqueta: 'Contrato', valor: (f) => f.contrato?.codigo_contrato ?? `#${f.contrato_id}` },
      { clave: 'cuota', etiqueta: 'Cuota', valor: (f) => f.cuota?.nro_cuota ?? '—' },
      { clave: 'monto_bs', etiqueta: 'Monto', valor: (f) => bs(f.monto_bs) },
      { clave: 'metodo_pago', etiqueta: 'Forma de pago', catalogo: 'metodos_pago' },
      { clave: 'nro_transaccion', etiqueta: 'Nro. operación' },
      { clave: 'banco_origen', etiqueta: 'Banco origen' },
      { clave: 'comprobante_nombre', etiqueta: 'Comprobante', valor: (f) => (f.comprobante_nombre ? 'Adjunto' : '—') },
      { clave: 'motivo_rechazo', etiqueta: 'Motivo rechazo' },
    ],
    filtros: [],
    secciones: [],
  },
]
