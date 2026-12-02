import { equiposSofia, visitasMantenimiento, informeVisitaPdf, fotoVisita, emergencias } from '@/services'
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
// Clasificador único: prioridad P1..P4 (P1 = Crítica … P4 = Baja) con su tiempo objetivo.
export const PRIORIDAD = {
  P1: { texto: 'P1 · Crítica', tono: 'rojo' },
  P2: { texto: 'P2 · Alta', tono: 'naranja' },
  P3: { texto: 'P3 · Media', tono: 'amarillo' },
  P4: { texto: 'P4 · Baja', tono: 'gris' },
}
export const textoPrioridad = (e) => (e?.prioridad ? `${PRIORIDAD[e.prioridad]?.texto ?? e.prioridad}${e.objetivo_horas ? ` · atender en ${e.objetivo_horas} h` : ''}` : '—')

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
      { clave: 'prioridad', etiqueta: 'Prioridad', valor: (f) => `${textoPrioridad(f)}${f.personas_atrapadas ? ' · ¡atrapados!' : ''}` },
      { clave: 'componente_sugerido', etiqueta: 'Componente probable', valor: (f) => COMPONENTE[f.componente_sugerido] ?? '—' },
      { clave: 'descripcion_fallo', etiqueta: 'Falla' },
      { clave: 'situacion', etiqueta: 'Situación' },
      { clave: 'tecnico', etiqueta: 'Técnico', valor: (f) => (f.tecnico ? `${f.tecnico.nombres} ${f.tecnico.apellidos}` : 'Sin asignar') },
      { clave: 'visita', etiqueta: 'Visita', valor: (f) => (f.visita_id ? `#${f.visita_id}` : 'Sin contrato vigente') },
    ],
    filtros: [
      { clave: 'prioridad', etiqueta: 'Prioridad', opciones: Object.entries(PRIORIDAD).map(([valor, p]) => ({ valor, texto: p.texto })) },
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_emergencia' },
    ],
    // Después de guardar se muestra lo que sugirió el clasificador; la criticidad se puede corregir editando.
    tarjetaTrasGuardar: (e) => ({
      titulo: `Emergencia ${textoPrioridad(e)}${e.personas_atrapadas ? ' · hay personas atrapadas' : ''}`,
      lineas: [
        textoSugerencia(e),
        e.visita_id ? `Visita correctiva #${e.visita_id} creada en el cronograma.` : (e.aviso ?? 'Sin contrato vigente: quedó registrada sin visita.'),
        e.tecnico ? `Técnico asignado automáticamente: ${e.tecnico.nombres} ${e.tecnico.apellidos}.` : 'Sin técnico todavía: asígnalo desde la «Bandeja de emergencias».',
      ].filter(Boolean),
      tono: PRIORIDAD[e.prioridad]?.tono ?? CRITICIDAD[e.criticidad]?.tono,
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
            clave: 'criticidad', etiqueta: 'Prioridad (vacía = la calcula el sistema; Crítica = P1 … Baja = P4)', tipo: 'select',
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
    // Precio en 0 = todavía no se calculó (obs. 17): el botón lo calcula desde el precio de compra FOB.
    accionesFila: [
      {
        etiqueta: 'Calcular precio',
        permiso: 'equipos.editar',
        recargar: true,
        visible: (f) => !(Number(f.precio_venta_cliente_bs) > 0) && f.estado_registro !== 'ANL',
        async ejecutar(f) {
          const fob = window.prompt(`Precio de compra FOB de ${f.codigo} (Bs):`, Number(f.precio_compra_fob_bs) > 0 ? f.precio_compra_fob_bs : '')
          if (fob === null || !(Number(fob) > 0)) return
          const precios = await equiposSofia.calcularPrecios({ precio_compra_fob_bs: Number(fob) })
          // Se mandan los obligatorios y los insumos básicos que ya tiene (si no, se borrarían).
          const insumos = (f.insumos_basicos ?? []).map((i) => ({ insumo_id: i.id, cantidad: i.pivot?.cantidad ?? 1 }))
          await equiposSofia.actualizar(f.id, { codigo: f.codigo, descripcion: f.descripcion, insumos_basicos: insumos, ...precios })
          return `Precio al cliente: ${bs(precios.precio_venta_cliente_bs)}`
        },
      },
    ],
    columnas: [
      { clave: 'codigo', etiqueta: 'Código' },
      { clave: 'descripcion', etiqueta: 'Equipo' },
      { clave: 'edificio', etiqueta: 'Edificio', valor: (f) => f.edificio?.denominacion ?? '—' },
      // El cliente es el dueño del edificio donde está el equipo.
      { clave: 'cliente', etiqueta: 'Cliente', valor: (f) => f.edificio?.empresa?.denominacion ?? '—' },
      { clave: 'marca', etiqueta: 'Marca' },
      { clave: 'modelo', etiqueta: 'Modelo' },
      { clave: 'paradas', etiqueta: 'Paradas' },
      { clave: 'precio_venta_cliente_bs', etiqueta: 'Precio cliente', valor: (f) => (Number(f.precio_venta_cliente_bs) > 0 ? bs(f.precio_venta_cliente_bs) : 'Sin calcular') },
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
    accionesFila: [
      { etiqueta: 'Informe PDF', permiso: 'visitas-mantenimiento.ver', visible: (f) => f.situacion === 'REALIZADA', ejecutar: (f) => informeVisitaPdf(f.id) },
      // Foto que dejó el técnico al cerrar (obs. 47).
      { etiqueta: 'Foto', permiso: 'visitas-mantenimiento.ver', visible: (f) => !!f.foto_path, ejecutar: (f) => fotoVisita(f.id) },
    ],
    busqueda: 'Buscar en descripción o informe',
    columnas: [
      { clave: 'contrato', etiqueta: 'Cliente', valor: (f) => f.contrato?.empresa?.denominacion ?? `#${f.contrato_id}` },
      { clave: 'edificio', etiqueta: 'Edificio', valor: (f) => f.contrato?.edificio?.denominacion ?? '—' },
      { clave: 'tipo', etiqueta: 'Tipo', valor: (f) => `${sustantivo[f.tipo] ?? f.tipo}${f.nro_visita ? ` #${f.nro_visita}` : ''}` },
      { clave: 'equipo', etiqueta: 'Equipo', valor: (f) => f.equipo?.codigo ?? '—' },
      { clave: 'tecnico', etiqueta: 'Técnico', valor: (f) => (f.tecnico ? `${f.tecnico.nombres} ${f.tecnico.apellidos}` : 'Sin asignar') },
      { clave: 'fecha_programada', etiqueta: 'Programada', valor: (f) => (f.fecha_programada_original ? `${fecha(f.fecha_programada)} (antes ${fecha(f.fecha_programada_original)})` : fecha(f.fecha_programada)) },
      { clave: 'fecha_realizada', etiqueta: 'Realizada', valor: (f) => fecha(f.fecha_realizada) },
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_visita' },
      { clave: 'prioridad', etiqueta: 'Prioridad', valor: (f) => (f.prioridad ? PRIORIDAD[f.prioridad]?.texto ?? f.prioridad : f.tipo === 'PREVENTIVO' ? 'Programada' : '—') },
      { clave: 'calificacion', etiqueta: 'Nota del cliente', valor: (f) => (f.calificacion ? `${f.calificacion} / 5` : '—') },
    ],
    filtros: [
      { clave: 'situacion', etiqueta: 'Situación', catalogo: 'situaciones_visita' },
      { clave: 'tipo', etiqueta: 'Tipo', catalogo: 'tipos_visita' },
      // Reglas únicas: «próximas» = pendientes de hoy en adelante; «atrasadas» = programadas/reprogramadas con fecha pasada.
      { clave: 'vista', etiqueta: 'Mostrar', opciones: [{ valor: 'proximas', texto: 'Próximas' }, { valor: 'atrasadas', texto: 'Atrasadas' }] },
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
          // Obligatorio en las correctivas: qué ascensor falló (de los que cubre el contrato).
          { clave: 'equipo_id', etiqueta: 'Equipo (obligatorio en correctivas)', tipo: 'select', remoto: { servicio: 'equiposSofia', depende: 'contrato_id', texto: (e) => [e.codigo, e.descripcion].filter(Boolean).join(' · ') } },
          { clave: 'fecha_programada', etiqueta: 'Fecha programada', tipo: 'fecha', requerido: true },
          // Reprogramar exige la fecha nueva: la visita pasa a esa fecha y la anterior queda guardada.
          { clave: 'fecha_reprogramada', etiqueta: 'Nueva fecha (obligatoria al reprogramar)', tipo: 'fecha', valorInicial: () => '' },
          { clave: 'situacion', etiqueta: 'Situación', tipo: 'select', catalogo: 'situaciones_visita', defecto: 'PROGRAMADA' },
          { clave: 'tecnico_id', etiqueta: 'Técnico', tipo: 'select', remoto: { servicio: 'tecnicosAsignables', texto: (p) => `${p.nombres} ${p.apellidos}` } },
          { clave: 'fecha_realizada', etiqueta: 'Fecha en que se realizó', tipo: 'fecha' },
          { clave: 'descripcion', etiqueta: 'Trabajo a realizar / falla reportada', tipo: 'textarea' },
          { clave: 'informe', etiqueta: 'Informe técnico (lo ve el cliente)', tipo: 'textarea' },
        ],
      },
    ],
  },
]
