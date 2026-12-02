<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import * as servicios from '@/services'
import { leerError } from '@/services'
import { useSesionStore } from '@/stores/sesion'
import { useCatalogosStore } from '@/stores/catalogos'

const props = defineProps({ modulo: { type: Object, required: true } })

const sesion = useSesionStore()
const catalogos = useCatalogosStore()
const servicio = props.modulo.servicio

// ---- listado -----------------------------------------------------------------
const vista = ref('activos') // activos | papelera
const filas = ref([])
const meta = ref({ current_page: 1, last_page: 1, total: 0 })
const cargando = ref(false)
const aviso = ref({ tipo: '', texto: '' })

const consulta = reactive({ q: '', estado: '', estado_registro: '', filtros: {} })
for (const f of props.modulo.filtros ?? []) consulta.filtros[f.clave] = '' // así el combo arranca en "Todos"
let temporizador = null

const puede = (operacion) => sesion.puede(`${props.modulo.clave}.${operacion}`)

function avisar(tipo, texto) {
  aviso.value = { tipo, texto }
}

async function cargar(pagina = 1) {
  cargando.value = true
  try {
    const params = { page: pagina, per_page: 15 }
    if (consulta.q) params.q = consulta.q
    if (consulta.estado !== '') params.estado = consulta.estado
    if (consulta.estado_registro) params.estado_registro = consulta.estado_registro
    for (const [clave, valor] of Object.entries(consulta.filtros)) if (valor) params[clave] = valor

    const r = vista.value === 'papelera' ? await servicio.papelera(params) : await servicio.listar(params)
    filas.value = r.data
    meta.value = r.meta
  } catch (e) {
    avisar('error', leerError(e).mensaje)
  } finally {
    cargando.value = false
  }
}

// La búsqueda espera a que se deje de escribir para no consultar en cada tecla.
watch(() => consulta.q, () => {
  clearTimeout(temporizador)
  temporizador = setTimeout(() => cargar(1), 350)
})
watch([() => consulta.estado, () => consulta.estado_registro, () => consulta.filtros, vista], () => cargar(1), { deep: true })

// Filtros: de un catálogo, de opciones fijas o de una lista remota ({ remoto: { servicio, texto, valor, params } }).
const listasFiltro = reactive({})
function opcionesFiltro(f) {
  if (f.opciones) return f.opciones
  if (f.remoto) {
    const { valor = 'id', texto } = f.remoto
    return (listasFiltro[f.clave] ?? []).map((o) => ({ valor: o[valor], texto: typeof texto === 'function' ? texto(o) : o[texto] }))
  }
  return (catalogos.datos[f.catalogo] ?? []).map((o) => ({ valor: o.codigo, texto: o.etiqueta }))
}

onMounted(async () => {
  await catalogos.cargar().catch(() => {})
  for (const f of (props.modulo.filtros ?? []).filter((x) => x.remoto)) {
    servicios[f.remoto.servicio].todos(f.remoto.params ?? {}).then((l) => (listasFiltro[f.clave] = l)).catch(() => {})
  }
  cargar()
})

// ---- celdas --------------------------------------------------------------------
function celda(fila, columna) {
  if (columna.valor) return columna.valor(fila)
  const valor = fila[columna.clave]
  return columna.catalogo ? catalogos.etiqueta(columna.catalogo, valor) : (valor ?? '—')
}

const colorRegistro = { REG: 'bg-amber-100 text-amber-800', APR: 'bg-emerald-100 text-emerald-800', ANL: 'bg-red-100 text-red-800' }

// ---- acciones sobre una fila ---------------------------------------------------
async function ejecutar(accion, confirmacion, exito) {
  if (confirmacion && !window.confirm(confirmacion)) return
  try {
    await accion()
    avisar('ok', exito)
    await cargar(meta.value.current_page)
  } catch (e) {
    const { mensaje, campos } = leerError(e)
    avisar('error', Object.values(campos)[0] ?? mensaje)
  }
}

// Acciones propias de un módulo (ej.: imprimir el recibo de una cobranza).
const accionesVisibles = (fila) => (props.modulo.accionesFila ?? []).filter((a) => (!a.visible || a.visible(fila)) && (!a.permiso || sesion.puede(a.permiso)))
async function accionFila(accion, fila) {
  try {
    const mensaje = await accion.ejecutar(fila)
    if (mensaje) avisar('ok', mensaje)
    if (accion.recargar) await cargar(meta.value.current_page)
  } catch (e) {
    const { mensaje, campos } = leerError(e)
    avisar('error', Object.values(campos)[0] ?? mensaje)
  }
}

// ---- exportar el reporte combinado que corresponde a este módulo ------------------
const exportando = ref('')
async function exportar(formato) {
  exportando.value = formato
  try {
    await servicios.descargarReporte(props.modulo.reporte, formato, consulta.q ? { q: consulta.q } : {})
  } catch (e) {
    avisar('error', leerError(e).mensaje)
  } finally {
    exportando.value = ''
  }
}

// Una etiqueta puede depender de la fila (p. ej. «Rechazar» un pago en verificación, «Anular» uno ya confirmado).
const porFila = (valor, fila) => (typeof valor === 'function' ? valor(fila) : valor)
const etiqueta = (clave, defecto, fila) => porFila(props.modulo.etiquetas?.[clave], fila) ?? defecto
// Registros aprobados que el módulo no deja editar ni borrar (p. ej. una cobranza aprobada: se anula).
const bloqueado = (f) => (props.modulo.bloquearAprobados ?? false) && f.estado_registro === 'APR'
const aprobar = (f) => ejecutar(() => servicio.aprobar(f.id), `¿${etiqueta('aprobar', 'Aprobar', f)} este registro?`, 'Listo.')
function anular(f) {
  // Rechazar un pago, por ejemplo, exige decir el motivo.
  if (props.modulo.pedirMotivo) {
    const motivo = window.prompt(porFila(props.modulo.pedirMotivo, f))
    if (!motivo?.trim()) return
    return ejecutar(() => servicio.rechazar(f.id, motivo.trim()), null, 'Listo.')
  }
  return ejecutar(() => servicio.anular(f.id), '¿Anular este registro? Quedará visible pero ya no se podrá modificar.', 'Registro anulado.')
}
const eliminar = (f) => ejecutar(() => servicio.eliminar(f.id), '¿Enviar este registro a la papelera?', 'Enviado a la papelera.')
const restaurar = (f) => ejecutar(() => servicio.restaurar(f.id), null, 'Registro restaurado.')
const cambiarEstado = (f) =>
  f.estado
    ? ejecutar(() => servicio.darDeBaja(f.id), '¿Dar de baja este registro?', 'Registro dado de baja.')
    : ejecutar(() => servicio.darDeAlta(f.id), null, 'Registro dado de alta.')

// ---- formulario ----------------------------------------------------------------
const campos = computed(() => props.modulo.secciones.flatMap((s) => s.campos))
// Hay campos que solo existen al crear (ej. stock inicial): al editar no se muestran ni se envían.
const visibleEn = (c) => !(c.soloAlCrear && editando.value)
const form = reactive({})
const errores = ref({})
const modal = ref(false)
const editando = ref(null)
const guardando = ref(false)
const opciones = reactive({}) // opciones de los selects remotos, por campo
const tarjeta = ref(null) // { titulo, lineas: [], tono: 'rojo'|'naranja'|'amarillo'|'gris' } tras guardar

function vaciarFormulario(fila = null) {
  for (const c of campos.value) {
    let valor = fila ? (c.valorInicial?.(fila) ?? fila[c.clave] ?? '') : (c.defecto ?? '')
    if (c.tipo === 'casilla') valor = Boolean(fila ? fila[c.clave] : c.defecto)
    // Detalle (p. ej. los ítems de una compra): una lista de filas con sus propias columnas.
    if (c.tipo === 'detalle') valor = Array.isArray(valor) ? valor.map((f) => ({ ...f })) : []
    if (c.multiple) valor = Array.isArray(valor) ? valor.map(String) : []
    if (c.arreglo && Array.isArray(valor)) valor = valor[0] ?? '' // un solo valor que la API recibe como lista
    // datetime-local necesita AAAA-MM-DDTHH:mm
    form[c.clave] = c.tipo === 'fechahora' && valor ? String(valor).replace(' ', 'T').slice(0, 16) : valor
  }
}

// Opciones remotas de las columnas de un detalle: se guardan como «detalle.columna».
const columnasRemotas = () =>
  campos.value.filter((c) => c.tipo === 'detalle').flatMap((c) => (c.columnas ?? []).filter((col) => col.remoto).map((col) => ({ ...col, clave: `${c.clave}.${col.clave}` })))
const filaVacia = (campo) => Object.fromEntries((campo.columnas ?? []).map((col) => [col.clave, col.defecto ?? '']))
const errorDetalle = (campo) => Object.entries(errores.value).find(([k]) => k === campo.clave || k.startsWith(`${campo.clave}.`))?.[1]

async function cargarOpciones(campo) {
  const { servicio: nombre, depende, tambien = [], filtrar } = campo.remoto
  if (depende && !form[depende]) {
    opciones[campo.clave] = []
    return
  }
  try {
    const filtros = Object.fromEntries([depende, ...tambien].filter(Boolean).map((clave) => [clave, form[clave]]))
    const lista = await servicios[nombre].todos({ ...campo.remoto.params, ...filtros })
    opciones[campo.clave] = filtrar ? lista.filter((o) => filtrar(o, form)) : lista
  } catch {
    opciones[campo.clave] = []
  }
}

/**
 * Al cambiar un campo se completan los datos que dependen de la opción elegida y los campos
 * hijos (en cadena) se vacían y recargan; si un hijo con `autoUnico` tiene una sola opción, se elige sola.
 */
async function alCambiar(campo) {
  if (campo.alElegir) {
    const clave = campo.remoto?.valor ?? 'id'
    campo.alElegir(form, (opciones[campo.clave] ?? []).find((o) => String(o[clave]) === String(form[campo.clave])))
  }
  for (const hijo of campos.value.filter((c) => c.remoto?.depende === campo.clave)) {
    form[hijo.clave] = hijo.multiple ? [] : ''
    await cargarOpciones(hijo)
    const disponibles = opcionesDe(hijo)
    if (hijo.remoto.autoUnico && disponibles.length === 1) form[hijo.clave] = disponibles[0].valor
    await alCambiar(hijo)
  }
}

async function abrir(fila = null) {
  errores.value = {}
  editando.value = fila?.id ?? null
  vaciarFormulario(fila)
  modal.value = true
  await Promise.all([...campos.value.filter((c) => c.remoto), ...columnasRemotas()].map(cargarOpciones))
}

// `texto` puede ser un campo o una función; varias filas con el mismo valor se muestran una sola vez.
function opcionesRemotas(campo) {
  const { valor = 'id', texto, grupo } = campo.remoto
  const lista = (opciones[campo.clave] ?? []).map((o) => ({ valor: o[valor], texto: typeof texto === 'function' ? texto(o) : o[texto], grupo: grupo ? grupo(o) : null }))
  return [...new Map(lista.map((o) => [o.valor, o])).values()]
}

// Opciones agrupadas (optgroup) cuando el campo remoto define `grupo`; los grupos se ordenan por nombre.
function gruposDe(campo) {
  const grupos = new Map()
  for (const o of opcionesDe(campo)) {
    const g = o.grupo ?? 'Sin grupo'
    if (!grupos.has(g)) grupos.set(g, [])
    grupos.get(g).push(o)
  }
  return [...grupos.entries()].sort(([a], [b]) => a.localeCompare(b)).map(([nombre, opciones]) => ({ nombre, opciones }))
}

const opcionesDe = (campo) =>
  campo.opciones
    ? campo.opciones
    : campo.catalogo
    ? (catalogos.datos[campo.catalogo] ?? []).map((o) => ({ valor: o.codigo, texto: o.etiqueta }))
    : opcionesRemotas(campo)

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const datos = Object.fromEntries(
      campos.value.filter((c) => visibleEn(c) && !c.soloFormulario).map((c) => [
        c.clave,
        c.tipo === 'detalle'
          ? (form[c.clave] || []).filter((f) => f[c.columnas[0].clave] !== '' && f[c.columnas[0].clave] != null)
          : c.multiple ? [...(form[c.clave] || [])] : c.arreglo ? (form[c.clave] === '' ? [] : [form[c.clave]]) : form[c.clave] === '' ? null : form[c.clave],
      ]),
    )
    const registro = editando.value ? await servicio.actualizar(editando.value, datos) : await servicio.crear(datos)
    // El módulo puede mostrar una tarjeta con lo que calculó el servidor (p. ej. la sugerencia del despacho).
    tarjeta.value = props.modulo.tarjetaTrasGuardar?.(registro, !!editando.value) ?? null
    modal.value = false
    avisar('ok', editando.value ? 'Cambios guardados.' : 'Registro creado.')
    await cargar(editando.value ? meta.value.current_page : 1)
  } catch (e) {
    const { mensaje, campos: porCampo } = leerError(e)
    errores.value = porCampo
    if (!Object.keys(porCampo).length) avisar('error', mensaje)
  } finally {
    guardando.value = false
  }
}

const tipoInput = (campo) => ({ email: 'email', fecha: 'date', fechahora: 'datetime-local', numero: 'number', hora: 'time' })[campo.tipo] ?? 'text'
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-xl font-bold text-marca-900">{{ modulo.titulo }}</h1>
      <component :is="modulo.cabecera" v-if="modulo.cabecera" @hecho="cargar(1)" />
      <div v-if="modulo.reporte && puede('ver')" class="ml-auto flex gap-2">
        <button :disabled="!!exportando" title="Reporte combinado con las tablas relacionadas" class="rounded bg-marca-900 px-3 py-2 text-sm font-medium text-white hover:bg-marca-700 disabled:opacity-40" @click="exportar('pdf')">
          {{ exportando === 'pdf' ? 'Generando…' : 'PDF' }}
        </button>
        <button :disabled="!!exportando" title="Reporte combinado con las tablas relacionadas" class="rounded bg-emerald-700 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-600 disabled:opacity-40" @click="exportar('xlsx')">
          {{ exportando === 'xlsx' ? 'Generando…' : 'Excel' }}
        </button>
      </div>
      <button
        v-if="vista === 'activos' && puede('crear') && !modulo.sinFormulario"
        class="rounded bg-marca-900 px-4 py-2 text-sm font-medium text-white hover:bg-marca-700"
        @click="abrir()"
      >
        Nuevo
      </button>
    </div>

    <p
      v-if="aviso.texto"
      class="mt-3 flex items-start justify-between gap-3 rounded px-3 py-2 text-sm"
      :class="aviso.tipo === 'ok' ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700'"
      role="status"
    >
      <span>{{ aviso.texto }}</span>
      <button class="font-bold" aria-label="Cerrar aviso" @click="avisar('', '')">×</button>
    </p>

    <div v-if="tarjeta" class="mt-3 flex items-start justify-between gap-3 rounded-lg border-l-4 bg-white p-4 shadow-sm" :class="{ rojo: 'border-rose-500', naranja: 'border-orange-500', amarillo: 'border-amber-400', gris: 'border-slate-400' }[tarjeta.tono] ?? 'border-oro-500'" role="status">
      <div>
        <p class="font-semibold text-marca-900">{{ tarjeta.titulo }}</p>
        <p v-for="l in tarjeta.lineas" :key="l" class="text-sm text-slate-600">{{ l }}</p>
      </div>
      <button class="font-bold text-slate-400 hover:text-slate-600" aria-label="Cerrar sugerencia" @click="tarjeta = null">×</button>
    </div>

    <!-- Filtros -->
    <div class="mt-4 flex flex-wrap items-end gap-3 rounded-lg bg-white p-3 shadow-sm">
      <input v-model="consulta.q" :placeholder="modulo.busqueda ?? 'Buscar'" class="min-w-56 flex-1 rounded border border-slate-300 px-3 py-2 text-sm focus:border-oro-500 focus:outline-none" />

      <label v-for="f in modulo.filtros" :key="f.clave" class="text-xs text-slate-500">
        {{ f.etiqueta }}
        <select v-model="consulta.filtros[f.clave]" class="mt-1 block rounded border border-slate-300 px-2 py-2 text-sm text-slate-800">
          <option value="">Todos</option>
          <option v-for="o in opcionesFiltro(f)" :key="o.valor" :value="o.valor">{{ o.texto }}</option>
        </select>
      </label>

      <label v-if="modulo.aprobacion" class="text-xs text-slate-500">
        Estado del registro
        <select v-model="consulta.estado_registro" class="mt-1 block rounded border border-slate-300 px-2 py-2 text-sm text-slate-800">
          <option value="">Todos</option>
          <option value="REG">Registrado</option>
          <option value="APR">Aprobado</option>
          <option value="ANL">Anulado</option>
        </select>
      </label>

      <label class="text-xs text-slate-500">
        Alta / baja
        <select v-model="consulta.estado" class="mt-1 block rounded border border-slate-300 px-2 py-2 text-sm text-slate-800">
          <option value="">Todos</option>
          <option value="1">Activos</option>
          <option value="0">Dados de baja</option>
        </select>
      </label>

      <div class="ml-auto flex overflow-hidden rounded border border-slate-300 text-sm">
        <button class="px-3 py-2" :class="vista === 'activos' ? 'bg-marca-900 text-white' : 'bg-white'" @click="vista = 'activos'">Registros</button>
        <button class="px-3 py-2" :class="vista === 'papelera' ? 'bg-marca-900 text-white' : 'bg-white'" @click="vista = 'papelera'">Papelera</button>
      </div>
    </div>

    <!-- Tabla: en celular se desplaza horizontalmente -->
    <div class="mt-4 overflow-x-auto rounded-lg bg-white shadow-sm">
      <table class="min-w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
          <tr>
            <th v-for="c in modulo.columnas" :key="c.clave" class="px-4 py-3">{{ c.etiqueta }}</th>
            <th v-if="modulo.aprobacion" class="px-4 py-3">Registro</th>
            <th class="px-4 py-3">Estado</th>
            <th class="px-4 py-3 text-right">Acciones</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="cargando"><td :colspan="modulo.columnas.length + 3" class="px-4 py-8 text-center text-slate-400">Cargando…</td></tr>
          <tr v-else-if="!filas.length">
            <td :colspan="modulo.columnas.length + 3" class="px-4 py-8 text-center text-slate-400">
              {{ vista === 'papelera' ? 'La papelera está vacía.' : 'No hay registros.' }}
            </td>
          </tr>
          <tr v-for="fila in filas" v-else :key="fila.id" class="hover:bg-slate-50">
            <td v-for="c in modulo.columnas" :key="c.clave" class="px-4 py-2">{{ celda(fila, c) }}</td>
            <td v-if="modulo.aprobacion" class="px-4 py-2">
              <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="colorRegistro[fila.estado_registro]">{{ fila.estado_registro }}</span>
            </td>
            <td class="px-4 py-2">
              <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="fila.estado ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'">
                {{ fila.estado ? 'Activo' : 'Baja' }}
              </span>
            </td>
            <td class="whitespace-nowrap px-4 py-2 text-right">
              <template v-if="vista === 'papelera'">
                <button v-if="puede('restaurar')" class="mr-2 text-marca-600 hover:underline" @click="restaurar(fila)">Restaurar</button>
              </template>
              <template v-else>
                <button v-for="a in accionesVisibles(fila)" :key="a.etiqueta" class="mr-2 text-oro-700 hover:underline" @click="accionFila(a, fila)">{{ a.etiqueta }}</button>
                <button v-if="puede('editar') && fila.estado_registro !== 'ANL' && !bloqueado(fila) && !modulo.sinFormulario && !modulo.sinEdicion" class="mr-2 text-marca-600 hover:underline" @click="abrir(fila)">Editar</button>
                <button v-if="modulo.aprobacion && fila.estado_registro === 'REG' && puede('aprobar')" class="mr-2 text-emerald-700 hover:underline" @click="aprobar(fila)">{{ etiqueta('aprobar', 'Aprobar', fila) }}</button>
                <button v-if="modulo.aprobacion && fila.estado_registro !== 'ANL' && puede('anular')" class="mr-2 text-amber-700 hover:underline" @click="anular(fila)">{{ etiqueta('anular', 'Anular', fila) }}</button>
                <button v-if="puede('editar') && !modulo.sinFormulario && !modulo.sinEdicion && modulo.usaEstado !== false" class="mr-2 text-slate-600 hover:underline" @click="cambiarEstado(fila)">{{ fila.estado ? 'Dar de baja' : 'Dar de alta' }}</button>
                <button v-if="puede('eliminar') && !bloqueado(fila) && !modulo.sinFormulario && !modulo.sinEliminar" class="text-red-600 hover:underline" @click="eliminar(fila)">Eliminar</button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="mt-3 flex items-center justify-between text-sm text-slate-600">
      <span>{{ meta.total }} registro(s)</span>
      <div class="flex items-center gap-2">
        <button class="rounded border border-slate-300 bg-white px-3 py-1 disabled:opacity-40" :disabled="meta.current_page <= 1" @click="cargar(meta.current_page - 1)">Anterior</button>
        <span>Página {{ meta.current_page }} de {{ meta.last_page }}</span>
        <button class="rounded border border-slate-300 bg-white px-3 py-1 disabled:opacity-40" :disabled="meta.current_page >= meta.last_page" @click="cargar(meta.current_page + 1)">Siguiente</button>
      </div>
    </div>

    <!-- Formulario -->
    <div v-if="modal" class="fixed inset-0 z-20 flex items-start justify-center overflow-y-auto bg-black/50 p-4" @mousedown.self="modal = false">
      <form class="my-8 w-full max-w-3xl rounded-lg bg-white p-6 shadow-xl" @submit.prevent="guardar">
        <h2 class="text-lg font-bold text-marca-900">{{ editando ? 'Modificar' : 'Nuevo' }} · {{ modulo.titulo }}</h2>

        <section v-for="seccion in modulo.secciones" :key="seccion.titulo" class="mt-5">
          <h3 class="border-b border-slate-200 pb-1 text-sm font-semibold uppercase tracking-wide text-slate-500">{{ seccion.titulo }}</h3>
          <div class="mt-3 grid gap-4 sm:grid-cols-2">
            <template v-for="campo in seccion.campos.filter(visibleEn)" :key="campo.clave">
            <!-- Detalle: tabla de filas editables (se agrega y se quita) -->
            <div v-if="campo.tipo === 'detalle'" class="text-sm sm:col-span-2">
              <span class="text-slate-600">{{ campo.etiqueta }}<span v-if="campo.requerido" class="text-red-600"> *</span></span>
              <table class="mt-1 w-full text-left">
                <thead class="text-xs text-slate-500"><tr><th v-for="col in campo.columnas" :key="col.clave" class="py-1 pr-2 font-medium">{{ col.etiqueta }}</th><th /></tr></thead>
                <tbody>
                  <tr v-for="(f, i) in form[campo.clave]" :key="i">
                    <td v-for="col in campo.columnas" :key="col.clave" class="py-1 pr-2">
                      <select v-if="col.remoto" v-model="f[col.clave]" class="w-full rounded border border-slate-300 px-2 py-1.5">
                        <option value="">— Elegir —</option>
                        <option v-for="o in opcionesDe({ ...col, clave: `${campo.clave}.${col.clave}` })" :key="o.valor" :value="o.valor">{{ o.texto }}</option>
                      </select>
                      <input v-else v-model="f[col.clave]" :type="tipoInput(col)" :step="col.tipo === 'numero' ? 'any' : undefined" class="w-full rounded border border-slate-300 px-2 py-1.5" />
                    </td>
                    <td class="py-1 text-right"><button type="button" class="text-red-600 hover:underline" @click="form[campo.clave].splice(i, 1)">Quitar</button></td>
                  </tr>
                </tbody>
              </table>
              <button type="button" class="mt-2 rounded border border-marca-300 px-3 py-1 text-marca-700 hover:bg-marca-50" @click="form[campo.clave].push(filaVacia(campo))">+ Agregar fila</button>
              <span v-if="errorDetalle(campo)" class="ml-2 text-xs text-red-600">{{ errorDetalle(campo) }}</span>
            </div>
            <label v-else class="block text-sm" :class="campo.tipo === 'textarea' || campo.tipo === 'casilla' ? 'sm:col-span-2' : ''">
              <span v-if="campo.tipo === 'casilla'" class="flex items-center gap-2 rounded border border-slate-300 px-3 py-2.5" :class="form[campo.clave] && campo.alerta ? 'border-rose-400 bg-rose-50' : ''">
                <input v-model="form[campo.clave]" type="checkbox" class="size-4 rounded border-slate-300" />
                <span class="font-medium text-slate-700">{{ campo.etiqueta }}</span>
                <span v-if="campo.ayuda" class="text-xs text-slate-500">· {{ campo.ayuda }}</span>
              </span>
              <span v-else class="text-slate-600">{{ campo.etiqueta }}<span v-if="campo.requerido" class="text-red-600"> *</span></span>

              <template v-if="campo.tipo === 'casilla'" />
              <select
                v-else-if="campo.tipo === 'select' && campo.multiple"
                v-model="form[campo.clave]"
                multiple
                :disabled="campo.remoto?.depende && !form[campo.remoto.depende]"
                class="mt-1 h-32 w-full rounded border border-slate-300 px-3 py-2 focus:border-oro-500 focus:outline-none disabled:bg-slate-100"
              >
                <option v-for="o in opcionesDe(campo)" :key="o.valor" :value="String(o.valor)">{{ o.texto }}</option>
              </select>
              <select
                v-else-if="campo.tipo === 'select'"
                v-model="form[campo.clave]"
                :disabled="campo.remoto?.depende && !form[campo.remoto.depende]"
                class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:border-oro-500 focus:outline-none disabled:bg-slate-100"
                @change="alCambiar(campo)"
              >
                <option value="">— Elegir —</option>
                <template v-if="campo.remoto?.grupo">
                  <optgroup v-for="g in gruposDe(campo)" :key="g.nombre" :label="g.nombre">
                    <option v-for="o in g.opciones" :key="o.valor" :value="o.valor">{{ o.texto }}</option>
                  </optgroup>
                </template>
                <template v-else>
                  <option v-for="o in opcionesDe(campo)" :key="o.valor" :value="o.valor">{{ o.texto }}</option>
                </template>
              </select>
              <textarea v-else-if="campo.tipo === 'textarea'" v-model="form[campo.clave]" rows="3" class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:border-oro-500 focus:outline-none" />
              <input v-else v-model="form[campo.clave]" :type="tipoInput(campo)" :step="campo.tipo === 'numero' ? 'any' : undefined" class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:border-oro-500 focus:outline-none" />

              <span v-if="errores[campo.clave]" class="text-xs text-red-600">{{ errores[campo.clave] }}</span>
            </label>
            </template>
          </div>
        </section>

        <div class="mt-6 flex justify-end gap-3">
          <button type="button" class="rounded border border-slate-300 px-4 py-2 text-sm" @click="modal = false">Cancelar</button>
          <button :disabled="guardando" class="rounded bg-marca-900 px-4 py-2 text-sm font-medium text-white hover:bg-marca-700 disabled:opacity-60">
            {{ guardando ? 'Guardando…' : 'Guardar' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
