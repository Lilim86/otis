import { equiposSofia, visitasMantenimiento, informeVisitaPdf, emergencias } from '@/services'
import GenerarCronograma from '@/components/GenerarCronograma.vue'
import { fecha, bs } from './comun'

const sustantivo = { PREVENTIVO: 'Preventivo', CORRECTIVO: 'Correctivo' }

// Despacho de emergencias: etiquetas y color por criticidad (rojo, naranja, amarillo, gris).
export const CRITICIDAD = {
  CRITICA: { texto: 'Crítica', tono: 'rojo' },
  ALTA: { texto: 'Alta', tono: 'naranja' },
  MEDIA: { texto: 'Media', tono: 'amarillo' },
  BAJA: { texto: 'Baja', tono: 'gris' },
}
export const COMPONENTE = {
  PUERTAS: 'Puertas', MOTOR_TRACCION: 'Motor y tracción', FRENOS: 'Frenos', CONTROL_ELECTRONICO: 'Control electrónico',
  CABLES_POLEAS: 'Cables y poleas', BOTONERA_SENALIZACION: 'Botonera y señalización', NIVELACION: 'Nivelación', OTRO: 'Otro',
}
/** "Sugerido: CRÍTICA · Componente: Puertas · Repuesto: X · Confianza 80 % (reglas)" */
export function textoSugerencia(e) {
  if (!e?.criticidad_sugerida) return 'Sin sugerencia'
  return [
    `Sugerido: ${(CRITICIDAD[e.criticidad_sugerida]?.texto ?? e.criticidad_sugerida).toUpperCase()}`,
    `Componente: ${COMPONENTE[e.componente_sugerido] ?? '—'}`,
    `Repuesto: ${e.insumo_sugerido?.descripcion ?? 'sin historial'}`,
    `Confianza ${Math.round(Number(e.confianza_sugerencia ?? 0))} % (${e.origen_sugerencia === 'MODELO' ? 'modelo' : 'reglas'})`,
  ].join(' · ')
}

export const tecnico = [
  {
    clave: 'emergencias',
    titulo: 'Emergencias',
    servicio: emergencias,
    aprobacion: false,
    busqueda: 'Buscar en la descripción de la falla',
    columnas: [
      { clave: 'created_at', etiqueta: 'Reportada', valor: (f) => (f.created_at ? new Date(f.created_at).toLocaleString('es-BO', { dateStyle: 'short', timeStyle: 'short' }) : '—') },
      { clave: 'equipo', etiqueta: 'Equipo', valor: (f) => (f.equipo ? `${f.equipo.codigo} · ${f.equipo.edificio?.denominacion ?? 'sin edificio'}` : '—') },
      { clave: 'criticidad', etiqueta: 'Criticidad', valor: (f) => `${CRITICIDAD[f.criticidad]?.texto ?? f.gravedad ?? '—'}${f.personas_atrapadas ? ' · ¡atrapados!' : ''}` },
      { clave: 'componente_sugerido', etiqueta: 'Componente probable', valor: (f) => COMPONENTE[f.componente_sugerido] ?? '—' },
      { clave: 'descripcion_fallo', etiqueta: 'Falla' },
      { clave: 'situacion', etiqueta: 'Situación' },
      { clave: 'tecnico', etiqueta: 'Técnico', valor: (f) => (f.tecnico ? `${f.tecnico.apellidos} ${f.tecnico.nombres}` : 'Sin asignar') },
    ],
    filtros: [
      { clave: 'criticidad', etiqueta: 'Criticidad', catalogo: 'criticidades' },
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_emergencia' },
    ],
    // Después de guardar se muestra lo que sugirió el clasificador; la criticidad se puede corregir editando.
    tarjetaTrasGuardar: (e) => ({
      titulo: `Emergencia registrada como ${CRITICIDAD[e.criticidad]?.texto ?? e.criticidad}${e.personas_atrapadas ? ' · hay personas atrapadas' : ''}`,
      lineas: [textoSugerencia(e), e.tecnico_id ? '' : 'Asígnale un técnico desde la «Bandeja de emergencias».'].filter(Boolean),
      tono: CRITICIDAD[e.criticidad]?.tono,
    }),
    secciones: [
      {
        titulo: 'Emergencia',
        campos: [
          { clave: 'equipo_id', etiqueta: 'Equipo (ascensor)', tipo: 'select', requerido: true, remoto: {
              servicio: 'equiposSofia', params: { estado: 1 },
              // Solo equipos activos y no anulados, agrupados por edificio.
              filtrar: (e) => e.estado_registro !== 'ANL',
              grupo: (e) => e.edificio?.denominacion ?? 'Sin edificio',
              texto: (e) => [e.codigo, e.descripcion].filter(Boolean).join(' · '),
            } },
          { clave: 'personas_atrapadas', etiqueta: 'Personas atrapadas', tipo: 'casilla', alerta: true, ayuda: 'si hay gente adentro, siempre es crítica' },
          { clave: 'descripcion_fallo', etiqueta: 'Qué pasa (como lo cuenta el cliente)', tipo: 'textarea', requerido: true },
          {
            clave: 'criticidad', etiqueta: 'Criticidad (vacía = la sugiere el sistema)', tipo: 'select',
            opciones: Object.entries(CRITICIDAD).map(([valor, c]) => ({ valor, texto: c.texto })),
          },
          { clave: 'situacion', etiqueta: 'Situación', tipo: 'select', catalogo: 'situaciones_emergencia', defecto: 'Reportado' },
          { clave: 'fecha_llegada', etiqueta: 'Llegada del técnico', tipo: 'fechahora' },
        ],
      },
    ],
  },
  {
    clave: 'equipos',
    titulo: 'Equipos y ascensores',
    servicio: equiposSofia,
    aprobacion: true,
    busqueda: 'Buscar por código, descripción, marca o modelo',
    columnas: [
      { clave: 'codigo', etiqueta: 'Código' },
      { clave: 'descripcion', etiqueta: 'Equipo' },
      { clave: 'edificio', etiqueta: 'Edificio', valor: (f) => f.edificio?.denominacion ?? '—' },
      { clave: 'marca', etiqueta: 'Marca' },
      { clave: 'modelo', etiqueta: 'Modelo' },
      { clave: 'paradas', etiqueta: 'Paradas' },
      { clave: 'precio_venta_cliente_bs', etiqueta: 'Precio cliente', valor: (f) => bs(f.precio_venta_cliente_bs) },
    ],
    filtros: [],
    secciones: [
      {
        titulo: 'Equipo',
        campos: [
          { clave: 'codigo', etiqueta: 'Código', requerido: true },
          { clave: 'descripcion', etiqueta: 'Descripción', requerido: true },
          { clave: 'edificio_id', etiqueta: 'Edificio donde está', tipo: 'select', remoto: { servicio: 'edificios', texto: 'denominacion' } },
          { clave: 'grupo_id', etiqueta: 'Grupo', tipo: 'select', remoto: { servicio: 'gruposBienes', texto: 'nombre', params: { nivel: 1 } } },
          { clave: 'unidad_medida', etiqueta: 'Unidad de medida', tipo: 'select', catalogo: 'unidades_medida' },
          { clave: 'industria', etiqueta: 'Industria' },
          { clave: 'marca', etiqueta: 'Marca' },
          { clave: 'modelo', etiqueta: 'Modelo' },
          { clave: 'paradas', etiqueta: 'Paradas', tipo: 'numero' },
          { clave: 'horas_servicio', etiqueta: 'Horas de servicio', tipo: 'numero' },
          { clave: 'caracteristicas', etiqueta: 'Características', tipo: 'textarea' },
        ],
      },
      {
        titulo: 'Precios',
        campos: [
          { clave: 'precio_compra_fob_bs', etiqueta: 'Compra FOB (Bs)', tipo: 'numero' },
          { clave: 'precio_venta_base_bs', etiqueta: 'Venta base (Bs)', tipo: 'numero' },
          { clave: 'precio_venta_cliente_bs', etiqueta: 'Venta al cliente (Bs)', tipo: 'numero' },
        ],
      },
    ],
  },
  {
    clave: 'visitas-mantenimiento',
    titulo: 'Cronograma e historial de mantenimiento',
    servicio: visitasMantenimiento,
    aprobacion: false,
    cabecera: GenerarCronograma,
    accionesFila: [{ etiqueta: 'Informe PDF', permiso: 'visitas-mantenimiento.ver', visible: (f) => f.situacion === 'REALIZADA', ejecutar: (f) => informeVisitaPdf(f.id) }],
    busqueda: 'Buscar en descripción o informe',
    columnas: [
      { clave: 'contrato', etiqueta: 'Cliente', valor: (f) => f.contrato?.empresa?.denominacion ?? `#${f.contrato_id}` },
      { clave: 'edificio', etiqueta: 'Edificio', valor: (f) => f.contrato?.edificio?.denominacion ?? '—' },
      { clave: 'tipo', etiqueta: 'Tipo', valor: (f) => `${sustantivo[f.tipo] ?? f.tipo}${f.nro_visita ? ` #${f.nro_visita}` : ''}` },
      { clave: 'fecha_programada', etiqueta: 'Programada', valor: (f) => fecha(f.fecha_programada) },
      { clave: 'fecha_realizada', etiqueta: 'Realizada', valor: (f) => fecha(f.fecha_realizada) },
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_visita' },
      { clave: 'prioridad', etiqueta: 'Prioridad', valor: (f) => f.prioridad ?? '—' },
      { clave: 'calificacion', etiqueta: 'Nota del cliente', valor: (f) => (f.calificacion ? `${f.calificacion} / 5` : '—') },
    ],
    filtros: [
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_visita' },
      { clave: 'tipo', etiqueta: 'Tipo', catalogo: 'tipos_visita' },
    ],
    secciones: [
      {
        titulo: 'Visita',
        campos: [
          { clave: 'contrato_id', etiqueta: 'Contrato', tipo: 'select', requerido: true, remoto: { servicio: 'contratos', texto: 'codigo_contrato' } },
          {
            clave: 'tipo', etiqueta: 'Tipo', tipo: 'select', defecto: 'PREVENTIVO',
            opciones: [{ valor: 'PREVENTIVO', texto: 'Preventivo' }, { valor: 'CORRECTIVO', texto: 'Correctivo' }],
          },
          { clave: 'fecha_programada', etiqueta: 'Fecha programada', tipo: 'fecha', requerido: true },
          { clave: 'situacion', etiqueta: 'Situación', tipo: 'select', catalogo: 'situaciones_visita', defecto: 'PROGRAMADA' },
          { clave: 'tecnico_id', etiqueta: 'Técnico', tipo: 'select', remoto: { servicio: 'personal', params: { tecnicos: 1 }, texto: (p) => `${p.nombres} ${p.apellidos}` } },
          { clave: 'fecha_realizada', etiqueta: 'Fecha en que se realizó', tipo: 'fecha' },
          { clave: 'descripcion', etiqueta: 'Trabajo a realizar / falla reportada', tipo: 'textarea' },
          { clave: 'informe', etiqueta: 'Informe técnico (lo ve el cliente)', tipo: 'textarea' },
        ],
      },
    ],
  },
]
