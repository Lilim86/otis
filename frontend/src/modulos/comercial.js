import { empresas, edificios, contratos, cuotasContrato, pedidosCatalogo } from '@/services'
import { ubicacion, regional, bs, fecha, fechaHora, nombrePersona } from './comun'

const accionPedido = (etiqueta, situacion, confirmar, resultado) => ({
  etiqueta,
  permiso: 'pedidos-catalogo.editar',
  recargar: true,
  visible: (f) => f.situacion === 'PENDIENTE',
  async ejecutar(f) {
    if (confirmar && !window.confirm(`¿Cancelar el pedido ${f.codigo}?`)) return
    await pedidosCatalogo.modificar(f.id, { situacion })
    return `${f.codigo} ${resultado}.`
  },
})

export const comercial = [
  {
    clave: 'pedidos-catalogo',
    titulo: 'Pedidos del catálogo',
    servicio: pedidosCatalogo,
    sinFormulario: true, // los crea el cliente desde su portal
    busqueda: 'Buscar en las observaciones',
    accionesFila: [accionPedido('Marcar atendido', 'ATENDIDO', false, 'marcado como atendido'), accionPedido('Cancelar', 'CANCELADO', true, 'cancelado')],
    columnas: [
      { clave: 'codigo', etiqueta: 'Pedido' },
      { clave: 'cliente', etiqueta: 'Cliente', valor: (f) => f.empresa?.denominacion ?? '—' },
      { clave: 'edificio', etiqueta: 'Edificio', valor: (f) => f.edificio?.denominacion ?? '—' },
      { clave: 'producto', etiqueta: 'Producto', valor: (f) => f.producto?.nombre ?? '—' },
      { clave: 'cantidad', etiqueta: 'Cant.' },
      { clave: 'reunion', etiqueta: 'Reunión', valor: (f) => (f.cita ? fechaHora(f.cita.fecha_inicio) : fecha(f.fecha_compromiso)) },
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_pedido' },
      { clave: 'observaciones', etiqueta: 'Observaciones' },
    ],
    filtros: [{ clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_pedido' }],
    secciones: [],
  },
  {
    clave: 'empresas',
    titulo: 'Empresas',
    servicio: empresas,
    aprobacion: true,
    busqueda: 'Buscar por denominación, NIT o sigla',
    columnas: [
      { clave: 'denominacion', etiqueta: 'Denominación' },
      { clave: 'nit', etiqueta: 'NIT' },
      { clave: 'tipo_empresa', etiqueta: 'Tipo' },
      { clave: 'telefono_celular', etiqueta: 'Celular' },
    ],
    filtros: [],
    secciones: [
      {
        titulo: 'Datos',
        campos: [
          { clave: 'denominacion', etiqueta: 'Denominación', requerido: true },
          { clave: 'nit', etiqueta: 'NIT', requerido: true },
          { clave: 'tipo_empresa', etiqueta: 'Tipo de empresa', tipo: 'select', catalogo: 'tipos_empresa', requerido: true },
          { clave: 'sigla', etiqueta: 'Sigla' },
          { clave: 'fecha_creacion', etiqueta: 'Fecha de creación', tipo: 'fecha' },
        ],
      },
      {
        titulo: 'Contacto',
        campos: [
          { clave: 'telefono_fijo', etiqueta: 'Teléfono fijo' },
          { clave: 'telefono_celular', etiqueta: 'Celular' },
          { clave: 'correo_contacto', etiqueta: 'Correo', tipo: 'email' },
          { clave: 'pagina_web', etiqueta: 'Página web' },
        ],
      },
      { titulo: 'Ubicación', campos: ubicacion },
    ],
  },
  {
    clave: 'edificios',
    titulo: 'Edificios y proyectos',
    servicio: edificios,
    aprobacion: true,
    busqueda: 'Buscar por código o denominación',
    columnas: [
      { clave: 'codigo_edificio', etiqueta: 'Código' },
      { clave: 'denominacion', etiqueta: 'Edificio' },
      { clave: 'tipo_edificacion', etiqueta: 'Tipo', catalogo: 'tipos_edificacion' },
      { clave: 'empresa', etiqueta: 'Empresa', valor: (f) => f.empresa?.denominacion ?? '—' },
      { clave: 'cobrador', etiqueta: 'Cobrador', valor: (f) => (f.cobrador ? nombrePersona(f.cobrador) : '—') },
      { clave: 'contactos', etiqueta: 'Contactos', valor: (f) => [f.contacto_tecnico && `Téc.: ${nombrePersona(f.contacto_tecnico)}`, f.contacto_cobranzas && `Cobr.: ${nombrePersona(f.contacto_cobranzas)}`].filter(Boolean).join(' · ') || 'Faltan' },
    ],
    filtros: [],
    secciones: [
      {
        titulo: 'Datos',
        campos: [
          { clave: 'codigo_edificio', etiqueta: 'Código', requerido: true },
          { clave: 'denominacion', etiqueta: 'Denominación', requerido: true },
          { clave: 'tipo_edificacion', etiqueta: 'Tipo de edificación', tipo: 'select', catalogo: 'tipos_edificacion', requerido: true },
          { clave: 'empresa_id', etiqueta: 'Empresa (cliente)', tipo: 'select', remoto: { servicio: 'empresas', texto: 'denominacion' } },
          // El cobrador que pasa a cobrar a este edificio: el edificio aparece en su ruta.
          { clave: 'cobrador_id', etiqueta: 'Cobrador asignado', tipo: 'select', remoto: { servicio: 'personas', texto: nombrePersona, params: { tipo_persona: 'COBRADOR' } } },
          // Para aprobar el edificio hacen falta el contacto técnico y el de cobranza.
          { clave: 'contacto_tecnico_id', etiqueta: 'Contacto técnico (obligatorio para aprobar)', tipo: 'select', remoto: { servicio: 'personas', texto: nombrePersona } },
          { clave: 'contacto_cobranzas_id', etiqueta: 'Contacto de cobranza (obligatorio para aprobar)', tipo: 'select', remoto: { servicio: 'personas', texto: nombrePersona } },
          { clave: 'propietario_id', etiqueta: 'Propietario', tipo: 'select', remoto: { servicio: 'personas', texto: nombrePersona } },
          { clave: 'referencia_cercana', etiqueta: 'Referencia cercana' },
        ],
      },
      { titulo: 'Ubicación', campos: ubicacion },
    ],
  },
  {
    clave: 'contratos',
    titulo: 'Contratos de mantenimiento',
    servicio: contratos,
    aprobacion: true,
    busqueda: 'Buscar por código',
    columnas: [
      { clave: 'codigo_contrato', etiqueta: 'Contrato' },
      { clave: 'empresa', etiqueta: 'Cliente', valor: (f) => f.empresa?.denominacion ?? '—' },
      { clave: 'edificio', etiqueta: 'Edificio', valor: (f) => f.edificio?.denominacion ?? '—' },
      { clave: 'fecha_inicio', etiqueta: 'Inicio', valor: (f) => fecha(f.fecha_inicio) },
      { clave: 'fecha_fin', etiqueta: 'Fin', valor: (f) => fecha(f.fecha_fin) },
      { clave: 'monto_total', etiqueta: 'Monto', valor: (f) => bs(f.monto_total) },
      { clave: 'equipos', etiqueta: 'Equipos', valor: (f) => (f.equipos?.length ? f.equipos.map((e) => e.codigo).join(', ') : 'Sin equipos') },
      // Lo que falta repartir en cuotas (al aprobar se generan solas si no hay ninguna).
      { clave: 'saldo_sin_cuotas', etiqueta: 'Saldo sin cuotas', valor: (f) => bs(Number(f.monto_total) - Number(f.total_cuotas_bs ?? 0)) },
    ],
    filtros: [],
    secciones: [
      {
        titulo: 'Contrato',
        campos: [
          { clave: 'codigo_contrato', etiqueta: 'Código del contrato' },
          { clave: 'empresa_id', etiqueta: 'Cliente (empresa)', tipo: 'select', requerido: true, remoto: { servicio: 'empresas', texto: 'denominacion' } },
          { clave: 'edificio_id', etiqueta: 'Edificio', tipo: 'select', requerido: true, remoto: { servicio: 'edificios', texto: 'denominacion' } },
          regional,
          { clave: 'unidad_oficina', etiqueta: 'Unidad / oficina' },
          { clave: 'fecha_inicio', etiqueta: 'Fecha de inicio', tipo: 'fecha', requerido: true },
          { clave: 'fecha_fin', etiqueta: 'Fecha de fin', tipo: 'fecha', requerido: true },
          { clave: 'monto_total', etiqueta: 'Monto total (Bs)', tipo: 'numero', requerido: true },
          { clave: 'intervalo_dias_habiles', etiqueta: 'Visitas cada (días hábiles) · vacío = el de la empresa; 21 ≈ una por mes', tipo: 'numero' },
        ],
      },
      {
        titulo: 'Equipos que cubre (Ctrl/Cmd + clic para elegir varios)',
        campos: [
          {
            clave: 'equipo_ids', etiqueta: 'Ascensores del contrato', tipo: 'select', multiple: true,
            valorInicial: (f) => (f.equipos ?? []).map((e) => e.id),
            remoto: { servicio: 'equiposSofia', depende: 'edificio_id', params: { estado: 1 }, filtrar: (e) => e.estado_registro !== 'ANL', texto: (e) => [e.codigo, e.descripcion].filter(Boolean).join(' · ') },
          },
        ],
      },
    ],
  },
  {
    clave: 'cuotas-contrato',
    titulo: 'Cuotas de contrato',
    servicio: cuotasContrato,
    aprobacion: false,
    busqueda: 'Buscar por concepto',
    columnas: [
      { clave: 'codigo_contrato', etiqueta: 'Contrato', valor: (f) => f.contrato?.codigo_contrato ?? `#${f.contrato_id}` },
      { clave: 'contrato', etiqueta: 'Cliente', valor: (f) => f.contrato?.empresa?.denominacion ?? '—' },
      { clave: 'nro_cuota', etiqueta: 'Cuota' },
      { clave: 'fecha_cuota', etiqueta: 'Vence', valor: (f) => fecha(f.fecha_cuota) },
      // Situación calculada: «Vencida» si la fecha pasó y no está cobrada.
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_cuota' },
      { clave: 'monto_bs', etiqueta: 'Monto', valor: (f) => bs(f.monto_bs) },
    ],
    filtros: [
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_cuota' },
      { clave: 'contrato_id', etiqueta: 'Contrato', remoto: { servicio: 'contratos', texto: (c) => `${c.codigo_contrato ?? '#' + c.id} · ${c.empresa?.denominacion ?? ''}` } },
    ],
    secciones: [
      {
        titulo: 'Cuota',
        campos: [
          { clave: 'contrato_id', etiqueta: 'Contrato', tipo: 'select', requerido: true, remoto: { servicio: 'contratos', texto: 'codigo_contrato' } },
          { clave: 'nro_cuota', etiqueta: 'Nro. de cuota', tipo: 'numero', requerido: true },
          { clave: 'fecha_cuota', etiqueta: 'Fecha de la cuota', tipo: 'fecha', requerido: true },
          { clave: 'monto_bs', etiqueta: 'Monto (Bs)', tipo: 'numero', requerido: true },
          { clave: 'estado_cuota', etiqueta: 'Situación', tipo: 'select', catalogo: 'estados_cuota', defecto: 'PENDIENTE' },
          { clave: 'concepto', etiqueta: 'Concepto' },
        ],
      },
    ],
  },
]
