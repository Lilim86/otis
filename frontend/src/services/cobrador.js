import { http } from './http'
import { abrirArchivo } from './archivos'

/** Portal del cobrador: el backend limita todo a sus edificios y a sus cobros. */
const base = '/api/cobrador'

/** El cobro viaja como formulario porque puede llevar el respaldo (foto o PDF). */
function formulario(datos, metodo) {
  const form = new FormData()
  if (metodo) form.append('_method', metodo)
  for (const [k, v] of Object.entries(datos)) if (v !== null && v !== undefined && v !== '') form.append(k, v)
  return form
}

export const cobrador = {
  /** { data: { base, paradas, al_dia, resumen }, cuentas } */
  ruta: () => http.get(`${base}/ruta`).then((r) => r.data),
  cobros: (params) => http.get(`${base}/cobros`, { params }).then((r) => r.data.data),
  /**
   * datos: { cuota_id, tipo_cobro, metodo_pago (EFECTIVO|QR|TRANSFERENCIA|CHEQUE), monto, fecha_cobro, nro_talonario,
   * nro_cheque, banco_cheque, nro_transferencia, cuenta_bancaria_id, respaldo (File), ... }
   */
  registrar: (datos) => http.post(`${base}/cobros`, formulario(datos)).then((r) => r.data),
  // PUT no lleva archivos en multipart: se manda POST con _method=PUT.
  actualizar: (id, datos) => http.post(`${base}/cobros/${id}`, formulario(datos, 'PUT')).then((r) => r.data.data),
  eliminar: (id) => http.delete(`${base}/cobros/${id}`),
  /** Devuelve { message, enviados, incompletos: [{ id, edificio, faltantes }] } */
  enviar: (ids) => http.post(`${base}/cobros/enviar`, { ids }).then((r) => r.data),
  /** tipo: 'factura' | 'recibo' */
  verComprobante: (id, tipo) => abrirArchivo(`${base}/cobros/${id}/${tipo}`),
  verRespaldo: (id) => abrirArchivo(`${base}/cobros/${id}/respaldo`),
}

/** Tesorería: bandeja de lo que mandan los cobradores. */
export const cobrosCobradores = {
  /** situacion: ENVIADO | OBSERVADO | APROBADO. Devuelve { data: [grupos por cobrador], por_aprobar } */
  listar: (situacion) => http.get('/api/ingresos-tesoreria/cobradores', { params: { situacion } }).then((r) => r.data),
  aprobar: (id, cuentaBancariaId) => http.post(`/api/ingresos-tesoreria/cobradores/${id}/aprobar`, { cuenta_bancaria_id: cuentaBancariaId }).then((r) => r.data),
  observar: (id, motivo) => http.post(`/api/ingresos-tesoreria/cobradores/${id}/observar`, { motivo }).then((r) => r.data),
  verRespaldo: (id) => abrirArchivo(`/api/ingresos-tesoreria/cobradores/${id}/respaldo`),
}
