import { http } from './http'

/** Vista del técnico: solo sus visitas, el material que usa y las herramientas que tiene prestadas. */
export const tecnico = {
  ruta: (params) => http.get('/api/tecnico/ruta', { params }).then((r) => r.data.data),
  iniciar: (id) => http.post(`/api/tecnico/visitas/${id}/iniciar`).then((r) => r.data.data),
  // extra: { checklist: { equipoId: { PUNTO: 'OK'|'OBSERVADO'|'CORREGIDO' } }, firma: { ancho, alto, trazos }, firmado_por }
  completar: (id, informe, materiales = [], equipoId = null, extra = {}) => http.post(`/api/tecnico/visitas/${id}/completar`, { informe, materiales, equipo_id: equipoId || null, ...extra }).then((r) => r.data.data),
  foto: (id, archivo) => {
    const datos = new FormData()
    datos.append('foto', archivo)
    return http.post(`/api/tecnico/visitas/${id}/foto`, datos).then((r) => r.data.data)
  },
  // Sus emergencias (obs. 44): P1 primero.
  emergencias: () => http.get('/api/tecnico/emergencias').then((r) => r.data.data),
  llegue: (id) => http.post(`/api/tecnico/emergencias/${id}/llegue`).then((r) => r.data.data),
  cerrarEmergencia: (id, informe) => http.post(`/api/tecnico/emergencias/${id}/cerrar`, { informe }).then((r) => r.data.data),
  materiales: () => http.get('/api/tecnico/materiales').then((r) => r.data.data),
  herramientas: () => http.get('/api/tecnico/herramientas').then((r) => r.data.data),
}
