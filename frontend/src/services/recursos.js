import { crearServicioCrud } from './crud'
import { http } from './http'

// Seguridad
export const usuarios = crearServicioCrud('usuarios')

// Planificación (geografía)
export const paises = crearServicioCrud('paises')
export const departamentos = crearServicioCrud('departamentos')
export const provincias = crearServicioCrud('provincias')
export const municipios = crearServicioCrud('municipios')
export const zonas = crearServicioCrud('zonas')
export const viasAcceso = crearServicioCrud('vias-acceso')

// Técnico
export const clasificadoresTecnicos = crearServicioCrud('clasificadores-tecnicos')
export const mantenimientos = crearServicioCrud('mantenimientos')
export const ascensores = crearServicioCrud('ascensores')
export const emergencias = {
  ...crearServicioCrud('emergencias'),
  /** Abiertas por prioridad (criticidad y antigüedad), con ascensor, zona, técnico y sugerencias. */
  bandeja: () => http.get('/api/emergencias/bandeja').then((r) => r.data.data),
  /** Hasta 3 técnicos propuestos: [{ id, nombre, zona, disponible, misma_zona, abiertas, motivo }] */
  candidatos: (id) => http.get(`/api/emergencias/${id}/candidatos`).then((r) => r.data.data),
  asignar: (id, tecnicoId) => http.post(`/api/emergencias/${id}/asignar`, { tecnico_id: tecnicoId }).then((r) => r.data.data),
}
export const equipos = crearServicioCrud('equipos')
export const repuestos = crearServicioCrud('repuestos')

export const ordenesMantenimiento = {
  ...crearServicioCrud('ordenes-mantenimiento'),
  /** Finaliza la orden y descuenta del inventario el repuesto utilizado. */
  async finalizar(id) {
    const { data } = await http.post(`/api/ordenes-mantenimiento/${id}/finalizar`)
    return data.data
  },
}

// Recursos humanos
export const cargos = crearServicioCrud('cargos')
export const profesiones = crearServicioCrud('profesiones')
export const personal = {
  ...crearServicioCrud('personal'),
  /** Ficha: antigüedad, bono, vacaciones, ausencias, asistencia del mes y simulación de finiquito (params: { fecha, motivo }). */
  legajo: (id, params) => http.get(`/api/personal/${id}/legajo`, { params }).then((r) => r.data.data),
  /** Da de baja con fecha y motivo; devuelve el finiquito. */
  retirar: (id, fechaRetiro, motivoRetiro) => http.put(`/api/personal/${id}/retiro`, { fecha_retiro: fechaRetiro, motivo_retiro: motivoRetiro }).then((r) => r.data),
}
export const asistencias = crearServicioCrud('asistencias')
export const ausencias = conAprobacion('ausencias')
export const planillas = {
  ...conAprobacion('planillas'),
  /** Arma (o recalcula) la planilla del período con los cálculos de ley. tipo: SUELDOS | AGUINALDO */
  generar: (periodo, tipo = 'SUELDOS') => http.post('/api/planillas/generar', { periodo, tipo }).then((r) => r.data),
  ajustarFila: (id, detalleId, datos) => http.patch(`/api/planillas/${id}/detalles/${detalleId}`, datos).then((r) => r.data.data),
}

// Comercial
export const empresas = conAprobacion('empresas')
export const edificios = conAprobacion('edificios')
export const contratos = conAprobacion('contratos')
export const pedidosCatalogo = crearServicioCrud('pedidos-catalogo')

/** Avisos al gerente de las citas que agenda Secretaría. */
export const avisosAgenda = {
  /** { total, data } */
  listar: () => http.get('/api/citas/notificaciones').then((r) => r.data),
  marcarVista: (id) => http.post(`/api/citas/${id}/visto`),
}

// Almacenes
export const insumos = conAprobacion('insumos')

// Financiero
export const bancos = crearServicioCrud('bancos')
export const cuentasBancarias = crearServicioCrud('cuentas-bancarias')
export const cobranzas = conAprobacion('cobranzas')

// ---- Módulos equivalentes al sistema SOFIA ----

// Planificación y comercial
export const personas = {
  ...crearServicioCrud('personas'),
  /** Flujo REG -> APR / ANL del SOFIA. */
  aprobar: (id) => http.post(`/api/personas/${id}/aprobar`).then((r) => r.data.data),
  anular: (id) => http.post(`/api/personas/${id}/anular`).then((r) => r.data.data),
}

// Fábrica para los módulos con flujo de aprobación (Aprobar / Anular del SOFIA).
function conAprobacion(recurso) {
  return {
    ...crearServicioCrud(recurso),
    aprobar: (id) => http.post(`/api/${recurso}/${id}/aprobar`).then((r) => r.data.data),
    anular: (id) => http.post(`/api/${recurso}/${id}/anular`).then((r) => r.data.data),
  }
}

export const gruposBienes = crearServicioCrud('grupos-bienes')
export const cuotasContrato = crearServicioCrud('cuotas-contrato')

export const equiposSofia = {
  ...conAprobacion('equipos'),
  /** Botón "Cálculos": precios de venta a partir del precio de compra FOB. */
  calcularPrecios: (datos) => http.post('/api/equipos/calcular-precios', datos).then((r) => r.data.data),
}

// Almacenes y compras
export const almacenes = {
  ...crearServicioCrud('almacenes'),
  inventario: (id) => http.get(`/api/almacenes/${id}/inventario`).then((r) => r.data.data),
}
export const movimientosAlmacen = {
  ...conAprobacion('movimientos-almacen'),
  herramientasEnPoder: () => http.get('/api/movimientos-almacen/herramientas-en-poder').then((r) => r.data.data),
}
export const compras = conAprobacion('compras')
export const facturasProveedor = conAprobacion('facturas-proveedor')
export const ordenesCancelacion = conAprobacion('ordenes-cancelacion')

// Tesorería, fondos a rendir y RRHH
export const ingresosTesoreria = conAprobacion('ingresos-tesoreria')
export const traspasosCuentas = conAprobacion('traspasos-cuentas')
export const fondosRendir = conAprobacion('fondos-rendir')
export const rendicionesFondo = conAprobacion('rendiciones-fondo')
export const contratosTecnicos = conAprobacion('contratos-tecnicos')
export const productosCatalogo = crearServicioCrud('productos-catalogo')

export const conciliacion = (params) => http.get('/api/tesoreria/conciliacion', { params }).then((r) => r.data.data)

// Seguridad
export const roles = crearServicioCrud('seguridad/roles')
export const permisos = () => http.get('/api/seguridad/permisos').then((r) => r.data.data)
export const asignarRoles = (usuarioId, nombres) =>
  http.put(`/api/seguridad/usuarios/${usuarioId}/roles`, { roles: nombres }).then((r) => r.data.data)
export const accesos = (params) => http.get('/api/seguridad/accesos', { params }).then((r) => r.data)

// Secretaría, mantenimiento por contrato y pagos de clientes
export const citas = crearServicioCrud('citas')
export const visitasMantenimiento = {
  ...crearServicioCrud('visitas-mantenimiento'),
  /** Crea las visitas preventivas del contrato (una cada 30 días hábiles). */
  generarCronograma: (datos) => http.post('/api/visitas-mantenimiento/generar', datos).then((r) => r.data),
  /** Tablero del cronograma: qué técnico está en qué visita y cuánta carga tiene. */
  tablero: (params) => http.get('/api/visitas-mantenimiento/tablero', { params }).then((r) => r.data.data),
  /** Reparte las visitas sin técnico entre quienes tienen menos carga. */
  autoasignar: (params) => http.post('/api/visitas-mantenimiento/autoasignar', params).then((r) => r.data.data),
}
export const pagosClientes = {
  ...conAprobacion('pagos-clientes'),
  /** Rechazar un pago exige decir el motivo. */
  rechazar: (id, motivo) => http.post(`/api/pagos-clientes/${id}/anular`, { motivo_rechazo: motivo }).then((r) => r.data.data),
}

// Técnicos que se pueden asignar a una visita u orden (sin pasar por el módulo de RRHH).
export const tecnicosAsignables = {
  todos: () => http.get('/api/visitas-mantenimiento/tecnicos').then((r) => r.data.data),
}
