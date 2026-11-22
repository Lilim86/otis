import { cargos, profesiones, personal, asistencias, ausencias } from '@/services'
import { bs, fecha } from './comun'

const lista = (clave, titulo, servicio) => ({
  clave,
  titulo,
  servicio,
  aprobacion: false,
  busqueda: 'Buscar por nombre',
  columnas: [{ clave: 'nombre', etiqueta: 'Nombre' }],
  filtros: [],
  secciones: [{ titulo: 'Datos', campos: [{ clave: 'nombre', etiqueta: 'Nombre', requerido: true }] }],
})

const nombre = (p) => (p ? `${p.apellidos} ${p.nombres}` : '—')
const elegirPersonal = { servicio: 'personal', texto: nombre, params: { estado: 1 } }
// Abre la ficha del trabajador (antigüedad, vacaciones, finiquito). El router se carga recién al usarlo.
const irAlLegajo = async (f) => (await import('@/router')).default.push({ name: 'rrhh-legajo', query: { id: f.personal_id ?? f.id } })

export const rrhh = [
  lista('cargos', 'Cargos funcionales', cargos),
  lista('profesiones', 'Profesiones y ocupaciones', profesiones),
  {
    clave: 'personal',
    titulo: 'Personal (legajo)',
    servicio: personal,
    aprobacion: false,
    busqueda: 'Buscar por CI o nombre',
    accionesFila: [{ etiqueta: 'Legajo y finiquito', permiso: 'personal.ver', ejecutar: irAlLegajo }],
    columnas: [
      { clave: 'ci', etiqueta: 'CI' },
      { clave: 'nombre', etiqueta: 'Nombre', valor: nombre },
      { clave: 'cargo', etiqueta: 'Cargo', valor: (f) => f.cargo?.nombre ?? '—' },
      { clave: 'fecha_ingreso', etiqueta: 'Ingreso', valor: (f) => fecha(f.fecha_ingreso) },
      { clave: 'tipo_contrato', etiqueta: 'Contrato', catalogo: 'tipos_contrato_laboral' },
      { clave: 'haber_basico_bs', etiqueta: 'Haber básico', valor: (f) => (Number(f.haber_basico_bs) ? bs(f.haber_basico_bs) : '—') },
      { clave: 'situacion', etiqueta: 'Situación', valor: (f) => (f.fecha_retiro ? `Retirado el ${fecha(f.fecha_retiro)}` : f.disponible === false ? 'Activo · no disponible' : 'Activo') },
      { clave: 'zona_base', etiqueta: 'Zona base', valor: (f) => f.zona_base?.nombre ?? '—' },
    ],
    filtros: [{ clave: 'tipo_contrato', etiqueta: 'Contrato', catalogo: 'tipos_contrato_laboral' }],
    secciones: [
      {
        titulo: 'Datos personales',
        campos: [
          { clave: 'ci', etiqueta: 'CI', requerido: true },
          { clave: 'nombres', etiqueta: 'Nombres', requerido: true },
          { clave: 'apellidos', etiqueta: 'Apellidos', requerido: true },
          { clave: 'fecha_nacimiento', etiqueta: 'Fecha de nacimiento', tipo: 'fecha' },
          { clave: 'sexo', etiqueta: 'Sexo', tipo: 'select', catalogo: 'sexos' },
          { clave: 'estado_civil', etiqueta: 'Estado civil', tipo: 'select', catalogo: 'estados_civiles' },
          { clave: 'telefono', etiqueta: 'Teléfono' },
          { clave: 'correo', etiqueta: 'Correo', tipo: 'email' },
          { clave: 'direccion', etiqueta: 'Dirección', tipo: 'textarea' },
        ],
      },
      {
        titulo: 'Puesto, contrato y sueldo',
        campos: [
          { clave: 'cargo_id', etiqueta: 'Cargo', tipo: 'select', requerido: true, remoto: { servicio: 'cargos', texto: 'nombre' } },
          { clave: 'profesion_id', etiqueta: 'Profesión', tipo: 'select', requerido: true, remoto: { servicio: 'profesiones', texto: 'nombre' } },
          { clave: 'fecha_ingreso', etiqueta: 'Fecha de ingreso', tipo: 'fecha' },
          { clave: 'tipo_contrato', etiqueta: 'Tipo de contrato', tipo: 'select', catalogo: 'tipos_contrato_laboral', defecto: 'INDEFINIDO' },
          { clave: 'fin_contrato', etiqueta: 'Fin del contrato (plazo fijo o eventual)', tipo: 'fecha' },
          { clave: 'haber_basico_bs', etiqueta: 'Haber básico mensual (Bs)', tipo: 'numero' },
        ],
      },
      {
        // Despacho de emergencias: se prefiere al técnico de la zona del ascensor y que esté disponible.
        titulo: 'Despacho de emergencias',
        campos: [
          { clave: 'zona_base_id', etiqueta: 'Zona base (desde donde sale a atender)', tipo: 'select', remoto: { servicio: 'zonas', texto: 'nombre' } },
          { clave: 'disponible', etiqueta: 'Disponible para emergencias', tipo: 'casilla', defecto: true },
        ],
      },
      {
        titulo: 'Seguridad social y pago',
        campos: [
          { clave: 'nua_cua', etiqueta: 'NUA / CUA (pensiones)' },
          { clave: 'nro_asegurado_cns', etiqueta: 'Nro. de asegurado CNS' },
          { clave: 'banco_pago', etiqueta: 'Banco donde cobra' },
          { clave: 'cuenta_pago', etiqueta: 'Nro. de cuenta' },
        ],
      },
    ],
  },
  {
    clave: 'asistencias',
    titulo: 'Control de asistencia',
    servicio: asistencias,
    aprobacion: false,
    busqueda: 'Buscar en observaciones',
    columnas: [
      { clave: 'fecha', etiqueta: 'Fecha', valor: (f) => fecha(f.fecha) },
      { clave: 'personal', etiqueta: 'Trabajador', valor: (f) => nombre(f.personal) },
      { clave: 'tipo', etiqueta: 'Registro', catalogo: 'tipos_asistencia' },
      { clave: 'hora_entrada', etiqueta: 'Entrada', valor: (f) => f.hora_entrada?.slice(0, 5) ?? '—' },
      { clave: 'hora_salida', etiqueta: 'Salida', valor: (f) => f.hora_salida?.slice(0, 5) ?? '—' },
      { clave: 'minutos_atraso', etiqueta: 'Atraso', valor: (f) => (f.minutos_atraso ? `${f.minutos_atraso} min` : '—') },
      { clave: 'horas_extra', etiqueta: 'Horas extra', valor: (f) => (Number(f.horas_extra) ? `${Number(f.horas_extra)} h` : '—') },
      { clave: 'observacion', etiqueta: 'Observación' },
    ],
    filtros: [
      { clave: 'tipo', etiqueta: 'Registro', catalogo: 'tipos_asistencia' },
    ],
    secciones: [
      {
        titulo: 'Asistencia del día',
        campos: [
          { clave: 'personal_id', etiqueta: 'Trabajador', tipo: 'select', requerido: true, remoto: elegirPersonal },
          { clave: 'fecha', etiqueta: 'Fecha', tipo: 'fecha', requerido: true },
          { clave: 'tipo', etiqueta: 'Registro', tipo: 'select', catalogo: 'tipos_asistencia', requerido: true, defecto: 'PRESENTE' },
          { clave: 'hora_entrada', etiqueta: 'Hora de entrada (el atraso se calcula solo)', tipo: 'hora' },
          { clave: 'hora_salida', etiqueta: 'Hora de salida', tipo: 'hora' },
          { clave: 'horas_extra', etiqueta: 'Horas extra (se pagan al doble)', tipo: 'numero' },
          { clave: 'observacion', etiqueta: 'Observación' },
        ],
      },
    ],
  },
  {
    clave: 'ausencias',
    titulo: 'Vacaciones, permisos y licencias',
    servicio: ausencias,
    aprobacion: true,
    etiquetas: { aprobar: 'Aprobar', anular: 'Rechazar' },
    busqueda: 'Buscar por motivo',
    accionesFila: [{ etiqueta: 'Ver saldo', permiso: 'personal.ver', ejecutar: irAlLegajo }],
    columnas: [
      { clave: 'personal', etiqueta: 'Trabajador', valor: (f) => nombre(f.personal) },
      { clave: 'tipo', etiqueta: 'Tipo', catalogo: 'tipos_ausencia' },
      { clave: 'fecha_inicio', etiqueta: 'Desde', valor: (f) => fecha(f.fecha_inicio) },
      { clave: 'fecha_fin', etiqueta: 'Hasta', valor: (f) => fecha(f.fecha_fin) },
      { clave: 'dias_habiles', etiqueta: 'Días hábiles', valor: (f) => Number(f.dias_habiles) },
      { clave: 'con_goce', etiqueta: 'Goce de haber', valor: (f) => (f.con_goce ? 'Con goce' : 'Sin goce (se descuenta)') },
      { clave: 'motivo', etiqueta: 'Motivo' },
    ],
    filtros: [
      { clave: 'tipo', etiqueta: 'Tipo', catalogo: 'tipos_ausencia' },
    ],
    secciones: [
      {
        titulo: 'Solicitud',
        campos: [
          { clave: 'personal_id', etiqueta: 'Trabajador', tipo: 'select', requerido: true, remoto: elegirPersonal },
          { clave: 'tipo', etiqueta: 'Tipo', tipo: 'select', catalogo: 'tipos_ausencia', requerido: true },
          { clave: 'fecha_inicio', etiqueta: 'Desde', tipo: 'fecha', requerido: true },
          { clave: 'fecha_fin', etiqueta: 'Hasta', tipo: 'fecha', requerido: true },
          {
            clave: 'con_goce',
            etiqueta: 'Goce de haber (solo permisos; vacaciones y licencias siempre con goce)',
            tipo: 'select',
            opciones: [{ valor: true, texto: 'Con goce de haber' }, { valor: false, texto: 'Sin goce (se descuenta en la planilla)' }],
            defecto: true,
          },
          { clave: 'motivo', etiqueta: 'Motivo', tipo: 'textarea' },
        ],
      },
    ],
  },
]
