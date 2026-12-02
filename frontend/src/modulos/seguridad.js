import { usuarios } from '@/services'
import { nombrePersona } from './comun'

export const seguridad = [
  {
    clave: 'usuarios',
    titulo: 'Usuarios del sistema',
    servicio: usuarios,
    aprobacion: false,
    busqueda: 'Buscar por nombre, usuario o correo',
    columnas: [
      { clave: 'name', etiqueta: 'Nombre' },
      { clave: 'username', etiqueta: 'Usuario' },
      { clave: 'email', etiqueta: 'Correo' },
      { clave: 'roles', etiqueta: 'Rol', valor: (f) => f.roles?.join(', ') || 'Sin rol' },
      // A qué está vinculado (obs. 60): Personal, Persona cobradora o Empresa cliente.
      { clave: 'vinculado_a', etiqueta: 'Vinculado a', valor: (f) => (f.vinculado_a?.length ? f.vinculado_a.map((v) => `${v.tipo}: ${v.nombre}`).join(' · ') : '—') },
    ],
    filtros: [],
    secciones: [
      {
        titulo: 'Cuenta',
        campos: [
          { clave: 'name', etiqueta: 'Nombre completo', requerido: true },
          { clave: 'email', etiqueta: 'Correo electrónico', tipo: 'email', requerido: true },
          { clave: 'roles', etiqueta: 'Rol', tipo: 'select', arreglo: true, remoto: { servicio: 'roles', texto: 'name', valor: 'name' } },
          { clave: 'empresa_id', etiqueta: 'Empresa (solo para rol Cliente)', tipo: 'select', remoto: { servicio: 'empresas', texto: 'denominacion' } },
          { clave: 'personal_id', etiqueta: 'Personal (técnicos y cobradores: el empleado que usa esta cuenta)', tipo: 'select', remoto: { servicio: 'personal', texto: (p) => `${p.apellidos} ${p.nombres}` } },
          { clave: 'persona_id', etiqueta: 'Persona cobradora (solo para rol Cobrador)', tipo: 'select', remoto: { servicio: 'personas', texto: nombrePersona, params: { tipo_persona: 'COBRADOR' } } },
        ],
      },
    ],
  },
]
