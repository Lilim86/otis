<script setup>
import { ref, computed, onMounted } from 'vue'
import { tecnico, leerError } from '@/services'
import { fecha } from '@/modulos/comun'
import { useCatalogosStore } from '@/stores/catalogos'
import FirmaPad from '@/components/FirmaPad.vue'
import Icono from '@/components/Icono.vue'

const catalogos = useCatalogosStore()
const visitas = ref([])
const emergencias = ref([])
const herramientas = ref([])
const verRealizadas = ref(false)
const cargando = ref(false)
const aviso = ref({ tipo: '', texto: '' })

async function cargar() {
  cargando.value = true
  try {
    const [v, e, h] = await Promise.all([
      tecnico.ruta({ realizadas: verRealizadas.value ? 1 : 0 }),
      tecnico.emergencias().catch(() => []),
      tecnico.herramientas().catch(() => []),
    ])
    visitas.value = v
    emergencias.value = e
    herramientas.value = h
  } catch (e) {
    aviso.value = { tipo: 'error', texto: leerError(e).mensaje }
  } finally {
    cargando.value = false
  }
}
onMounted(() => {
  catalogos.cargar().catch(() => {})
  cargar()
})

// Agrupa por día: atrasadas, hoy y lo que viene.
const grupos = computed(() => {
  const mapa = new Map()
  for (const v of visitas.value) {
    const clave = v.situacion === 'REALIZADA' ? 'Realizadas' : v.dias < 0 ? 'Atrasadas' : v.dias === 0 ? 'Hoy' : v.fecha_programada
    if (!mapa.has(clave)) mapa.set(clave, [])
    mapa.get(clave).push(v)
  }
  const orden = ['Atrasadas', 'Hoy']
  return [...mapa.entries()].sort(([a], [b]) => (orden.indexOf(a) + 1 || 99) - (orden.indexOf(b) + 1 || 99) || a.localeCompare(b))
})
const titulo = (clave) => (['Atrasadas', 'Hoy', 'Realizadas'].includes(clave) ? clave : fecha(clave))
const hoy = computed(() => visitas.value.filter((v) => v.situacion !== 'REALIZADA' && v.dias <= 0).length)

const mapa = (v) => (v.latitud && v.longitud ? `https://www.google.com/maps?q=${v.latitud},${v.longitud}` : `https://www.google.com/maps/search/${encodeURIComponent(`${v.edificio} ${v.direccion}`)}`)
const hora = (iso) => (iso ? new Date(iso).toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit' }) : '')
const COLOR_P = { P1: 'bg-rose-600 text-white', P2: 'bg-orange-500 text-white', P3: 'bg-amber-200 text-amber-900', P4: 'bg-slate-200 text-slate-700' }

// ---- emergencias (obs. 44) ---------------------------------------------------------
async function llegue(e) {
  try {
    await tecnico.llegue(e.id)
    aviso.value = { tipo: 'ok', texto: 'Llegada registrada: la oficina ya sabe que estás atendiendo la emergencia.' }
    await cargar()
  } catch (err) {
    aviso.value = { tipo: 'error', texto: leerError(err).mensaje }
  }
}
const cerrandoEmergencia = ref(null)
const informeEmergencia = ref('')
function cerrarEmergencia(e) {
  // Con visita: se cierra con el informe completo de la visita (checklist, materiales y firma).
  const visita = e.visita_id && visitas.value.find((v) => v.id === e.visita_id)
  if (visita) return abrir(visita)
  cerrandoEmergencia.value = e
  informeEmergencia.value = ''
  error.value = ''
}
async function confirmarCierreEmergencia() {
  if (informeEmergencia.value.trim().length < 10) {
    error.value = 'Describe lo que hiciste (mínimo 10 caracteres).'
    return
  }
  enviando.value = true
  try {
    await tecnico.cerrarEmergencia(cerrandoEmergencia.value.id, informeEmergencia.value.trim())
    cerrandoEmergencia.value = null
    aviso.value = { tipo: 'ok', texto: 'Emergencia cerrada como solucionada.' }
    await cargar()
  } catch (err) {
    error.value = leerError(err).mensaje
  } finally {
    enviando.value = false
  }
}

// ---- cerrar una visita -----------------------------------------------------------
const materiales = ref([]) // catálogo con existencias
const usados = ref([]) // lo que se gastó en esta visita
const cerrando = ref(null)
const informe = ref('')
const error = ref('')
const enviando = ref(false)
const checklist = ref({}) // { equipoId: { PUNTO: estado } }
const firma = ref(null)
const firmadoPor = ref('')
const foto = ref(null)
const fotoVista = ref('')

const puntos = computed(() => catalogos.datos.checklist_puntos ?? [])
const estados = computed(() => catalogos.datos.checklist_estados ?? [])
const TONO_ESTADO = { OK: 'bg-emerald-600 text-white', OBSERVADO: 'bg-amber-500 text-white', CORREGIDO: 'bg-sky-600 text-white' }

async function iniciar(v) {
  try {
    await tecnico.iniciar(v.id)
    aviso.value = { tipo: 'ok', texto: 'Visita iniciada: la oficina ya te ve en el edificio.' }
    await cargar()
  } catch (e) {
    aviso.value = { tipo: 'error', texto: leerError(e).mensaje }
  }
}
const equipoAtendido = ref('') // en una correctiva: qué ascensor falló

async function abrir(v) {
  cerrando.value = v
  informe.value = v.informe ?? ''
  equipoAtendido.value = v.equipo_id ?? (v.equipos.length === 1 ? v.equipos[0].id : '')
  usados.value = []
  error.value = ''
  firma.value = null
  firmadoPor.value = v.contacto?.nombre ?? ''
  foto.value = null
  fotoVista.value = ''
  checklist.value = Object.fromEntries(v.equipos.map((e) => [e.id, { ...(v.checklist?.[e.id] ?? {}) }]))
  materiales.value = await tecnico.materiales().catch(() => [])
}
const todoOk = (equipoId) => (checklist.value[equipoId] = Object.fromEntries(puntos.value.map((p) => [p.codigo, 'OK'])))
const completos = (equipoId) => puntos.value.every((p) => checklist.value[equipoId]?.[p.codigo])
function elegirFoto(ev) {
  const archivo = ev.target.files?.[0]
  foto.value = archivo ?? null
  fotoVista.value = archivo ? URL.createObjectURL(archivo) : ''
}

const agregarMaterial = () => usados.value.push({ insumo_id: '', almacen_id: '', cantidad: 1 })
const almacenesDe = (id) => materiales.value.find((m) => m.id === Number(id))?.almacenes ?? []
function elegirBien(u) {
  u.almacen_id = almacenesDe(u.insumo_id)[0]?.almacen_id ?? ''
}
async function completar() {
  if (informe.value.trim().length < 10) {
    error.value = 'Describe el trabajo realizado (mínimo 10 caracteres).'
    return
  }
  if (cerrando.value.tipo === 'CORRECTIVO' && !equipoAtendido.value) {
    error.value = 'Indica qué equipo atendiste.'
    return
  }
  if (cerrando.value.tipo === 'PREVENTIVO' && cerrando.value.equipos.some((e) => !completos(e.id))) {
    error.value = 'Completa el checklist de cada equipo (OK, observado o corregido).'
    return
  }
  if (firma.value && firmadoPor.value.trim().length < 3) {
    error.value = 'Escribe el nombre de quien firma.'
    return
  }
  enviando.value = true
  try {
    const lista = usados.value.filter((u) => u.insumo_id).map((u) => ({ insumo_id: u.insumo_id, almacen_id: u.almacen_id, cantidad: u.cantidad }))
    const conMarcas = Object.fromEntries(Object.entries(checklist.value).filter(([, m]) => Object.keys(m).length))
    const extra = { checklist: conMarcas, ...(firma.value ? { firma: firma.value, firmado_por: firmadoPor.value.trim() } : {}) }
    const id = cerrando.value.id
    await tecnico.completar(id, informe.value.trim(), lista, equipoAtendido.value, extra)
    if (foto.value) await tecnico.foto(id, foto.value).catch(() => (aviso.value = { tipo: 'error', texto: 'La visita se cerró, pero la foto no se pudo subir. Intenta de nuevo desde «Realizadas».' }))
    cerrando.value = null
    if (aviso.value.tipo !== 'error') aviso.value = { tipo: 'ok', texto: firma.value ? 'Visita cerrada y firmada en sitio.' : 'Visita cerrada. El cliente ya puede ver tu informe y firmar su conformidad.' }
    await cargar()
  } catch (e) {
    const { mensaje, campos } = leerError(e)
    error.value = Object.values(campos)[0] ?? mensaje
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="font-titulo text-2xl font-bold text-marca-900">Mi ruta</h1>
        <p class="text-sm text-slate-500">Tus emergencias, lo atrasado, lo de hoy y los próximos 14 días.</p>
      </div>
      <label class="flex items-center gap-2 text-sm text-slate-600"><input v-model="verRealizadas" type="checkbox" @change="cargar" /> Ver también las realizadas del último mes</label>
    </div>

    <!-- Resumen -->
    <div class="grid grid-cols-3 gap-3">
      <div class="rounded-2xl border border-white/[0.07] bg-white p-3 text-center shadow-sm"><p class="font-titulo text-2xl font-bold" :class="emergencias.length ? 'text-rose-700' : 'text-emerald-700'">{{ emergencias.length }}</p><p class="text-xs text-slate-500">emergencias</p></div>
      <div class="rounded-2xl border border-white/[0.07] bg-white p-3 text-center shadow-sm"><p class="font-titulo text-2xl font-bold text-marca-900">{{ hoy }}</p><p class="text-xs text-slate-500">visitas para hoy</p></div>
      <div class="rounded-2xl border border-white/[0.07] bg-white p-3 text-center shadow-sm"><p class="font-titulo text-2xl font-bold text-marca-900">{{ herramientas.length }}</p><p class="text-xs text-slate-500">herramientas contigo</p></div>
    </div>

    <p v-if="aviso.texto" class="rounded-xl px-4 py-2.5 text-sm" :class="aviso.tipo === 'ok' ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700'">{{ aviso.texto }}</p>

    <!-- Emergencias: siempre arriba, P1 primero -->
    <section v-if="emergencias.length">
      <h2 class="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.25em] text-rose-700"><Icono nombre="alerta" class="size-4" /> Emergencias asignadas</h2>
      <ul class="mt-2 space-y-3">
        <li v-for="e in emergencias" :key="e.id" class="rounded-2xl border-l-4 bg-white p-4 shadow-sm" :class="e.prioridad === 'P1' ? 'border-rose-600' : e.prioridad === 'P2' ? 'border-orange-500' : 'border-amber-400'">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <p class="font-semibold text-marca-900">
              <span class="mr-1 rounded px-1.5 py-0.5 text-[11px] font-bold" :class="COLOR_P[e.prioridad] ?? COLOR_P.P4">{{ e.prioridad ?? '—' }}</span>
              {{ e.edificio }}
              <span v-if="e.personas_atrapadas" class="ml-1 rounded bg-rose-600 px-1.5 py-0.5 text-[11px] font-bold text-white">PERSONAS ATRAPADAS</span>
            </p>
            <span class="rounded-full px-2.5 py-0.5 text-xs" :class="e.atrasada ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-600'">
              {{ e.atrasada ? 'Pasó el tiempo objetivo' : e.vence_en ? `Llegar antes de las ${hora(e.vence_en)}` : 'Sin tiempo objetivo' }}
            </span>
          </div>
          <p class="mt-1 text-sm text-slate-700">{{ e.descripcion }}</p>
          <p v-if="e.equipo" class="mt-1 text-xs text-slate-500">🛗 {{ e.equipo.descripcion }} · {{ e.equipo.codigo }}</p>
          <p v-if="e.direccion" class="mt-1 text-sm text-slate-600">📍 {{ e.direccion }} <a :href="mapa(e)" target="_blank" rel="noopener" class="ml-1 text-marca-600 underline">Ver en el mapa</a></p>
          <p v-if="e.contacto" class="text-sm text-slate-600">☎ {{ e.contacto.nombre }}<span v-if="e.contacto.telefono"> · <a :href="`tel:${e.contacto.telefono}`" class="text-marca-600 underline">{{ e.contacto.telefono }}</a></span></p>
          <p v-if="e.fecha_llegada" class="mt-2 inline-flex items-center gap-2 rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-medium text-emerald-800"><span class="h-2 w-2 animate-pulse rounded-full bg-emerald-500"></span>Llegaste a las {{ hora(e.fecha_llegada) }}</p>
          <div class="mt-3 flex flex-wrap gap-2">
            <button v-if="!e.fecha_llegada" class="rounded-full border border-marca-900 px-4 py-2 text-sm font-medium text-marca-900 hover:bg-marca-50" @click="llegue(e)">Llegué</button>
            <button class="rounded-full bg-gradient-to-r from-oro-400 to-oro-600 px-4 py-2 text-sm font-semibold text-noche" @click="cerrarEmergencia(e)">Cerrar con informe</button>
          </div>
        </li>
      </ul>
    </section>

    <p v-if="cargando && !visitas.length" class="text-slate-400">Cargando…</p>
    <p v-else-if="!visitas.length && !emergencias.length" class="rounded-2xl bg-white p-8 text-center text-slate-400 shadow-sm">No tienes visitas pendientes. ¡Buen trabajo!</p>

    <section v-for="[clave, lista] in grupos" :key="clave">
      <h2 class="text-xs font-semibold uppercase tracking-[0.25em]" :class="clave === 'Atrasadas' ? 'text-rose-700' : 'text-oro-700'">{{ titulo(clave) }}</h2>
      <ul class="mt-2 space-y-3">
        <li v-for="v in lista" :key="v.id" class="rounded-2xl border-l-4 bg-white p-4 shadow-sm" :class="v.situacion === 'REALIZADA' ? 'border-emerald-500' : v.dias < 0 ? 'border-rose-700' : 'border-oro-500'">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <p class="font-semibold text-marca-900">
                <span v-if="v.orden_ruta" class="mr-1 inline-flex h-5 w-5 items-center justify-center rounded-full bg-marca-900 text-[10px] text-white" title="Orden en la ruta óptima">{{ v.orden_ruta }}</span>
                <span v-if="v.prioridad" class="mr-1 rounded px-1.5 py-0.5 text-[10px] font-bold" :class="COLOR_P[v.prioridad] ?? COLOR_P.P4">{{ v.prioridad }}</span>
                {{ v.edificio }}
                <span v-if="v.adelantada_por_riesgo" class="ml-1 rounded bg-amber-200 px-1.5 py-0.5 text-[10px] font-bold text-amber-900">ADELANTADA POR RIESGO</span>
              </p>
              <p class="text-xs text-slate-500">{{ v.cliente }} · contrato {{ v.contrato }} · {{ v.tipo === 'PREVENTIVO' ? `preventivo #${v.nro_visita}` : 'correctivo' }}</p>
            </div>
            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-600">{{ fecha(v.fecha_programada) }}</span>
          </div>
          <p v-if="v.direccion" class="mt-2 text-sm text-slate-600">
            📍 {{ v.direccion }}<span v-if="v.referencia"> · {{ v.referencia }}</span>
            <a :href="mapa(v)" target="_blank" rel="noopener" class="ml-2 text-marca-600 underline hover:text-oro-600">Ver en el mapa</a>
          </p>
          <p v-if="v.contacto" class="text-sm text-slate-600">☎ {{ v.contacto.nombre }}<span v-if="v.contacto.telefono"> · <a :href="`tel:${v.contacto.telefono}`" class="text-marca-600 underline">{{ v.contacto.telefono }}</a></span></p>
          <p v-if="v.descripcion" class="mt-2 rounded bg-slate-50 p-2 text-sm text-slate-700">{{ v.descripcion }}</p>
          <ul v-if="v.equipos.length" class="mt-2 text-xs text-slate-500">
            <li v-for="e in v.equipos" :key="e.codigo">🛗 {{ e.descripcion }} <span class="text-slate-400">{{ e.codigo }} {{ e.detalle }}</span></li>
          </ul>
          <p v-if="v.situacion === 'EN_CURSO'" class="mt-2 inline-flex items-center gap-2 rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-medium text-emerald-800"><span class="h-2 w-2 animate-pulse rounded-full bg-emerald-500"></span>En curso</p>
          <div v-if="v.situacion !== 'REALIZADA'" class="mt-3 flex flex-wrap gap-2">
            <button v-if="v.situacion !== 'EN_CURSO'" class="rounded-full border border-marca-900 px-4 py-2 text-sm font-medium text-marca-900 hover:bg-marca-50" @click="iniciar(v)">Llegué al edificio</button>
            <button class="rounded-full bg-marca-900 px-4 py-2 text-sm font-medium text-white hover:bg-marca-700" @click="abrir(v)">Cerrar visita con informe</button>
          </div>
          <template v-else>
            <p v-if="v.informe" class="mt-2 text-sm text-emerald-800">✔ {{ v.informe }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ v.firmada ? `Firmado por ${v.firmado_por}` : 'Sin firma' }} · {{ v.tiene_foto ? 'con foto' : 'sin foto' }}</p>
          </template>
        </li>
      </ul>
    </section>

    <!-- Herramientas que tiene prestadas -->
    <section v-if="herramientas.length" class="rounded-2xl border border-white/[0.07] bg-white p-4 shadow-sm">
      <h2 class="font-semibold text-marca-900">Herramientas a tu cargo</h2>
      <ul class="mt-2 divide-y divide-white/[0.05] text-sm">
        <li v-for="h in herramientas" :key="h.insumo_id" class="flex justify-between py-1.5"><span>{{ h.herramienta }} × {{ h.cantidad }}</span><span class="text-slate-500" :class="h.dias > 7 ? 'text-amber-700' : ''">hace {{ h.dias }} día(s)</span></li>
      </ul>
    </section>

    <!-- Cerrar una emergencia sin visita -->
    <div v-if="cerrandoEmergencia" class="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-black/60 p-4 backdrop-blur-sm" @mousedown.self="cerrandoEmergencia = null">
      <form class="my-8 w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl" novalidate @submit.prevent="confirmarCierreEmergencia">
        <h2 class="text-lg font-bold text-marca-900">Cerrar emergencia</h2>
        <p class="text-sm text-slate-500">{{ cerrandoEmergencia.edificio }} · {{ cerrandoEmergencia.descripcion }}</p>
        <label class="mt-4 block text-sm"><span class="text-slate-600">Qué hiciste y cómo quedó el equipo <span class="text-red-600">*</span></span>
          <textarea v-model="informeEmergencia" rows="5" class="mt-1 w-full rounded border border-slate-300 px-3 py-2"></textarea>
          <span v-if="error" class="text-xs text-red-600">{{ error }}</span>
        </label>
        <div class="mt-5 flex justify-end gap-3">
          <button type="button" class="rounded border border-slate-300 px-4 py-2 text-sm" @click="cerrandoEmergencia = null">Cancelar</button>
          <button :disabled="enviando" class="rounded bg-gradient-to-r from-oro-500 to-oro-400 px-5 py-2 text-sm font-bold text-marca-950 disabled:opacity-60">{{ enviando ? 'Guardando…' : 'Marcar como solucionada' }}</button>
        </div>
      </form>
    </div>

    <!-- Cerrar una visita -->
    <div v-if="cerrando" class="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-black/60 p-4 backdrop-blur-sm" @mousedown.self="cerrando = null">
      <form class="my-8 w-full max-w-2xl rounded-2xl bg-white p-6 shadow-xl" novalidate @submit.prevent="completar">
        <h2 class="text-lg font-bold text-marca-900">Informe de la visita</h2>
        <p class="text-sm text-slate-500">{{ cerrando.edificio }} · {{ fecha(cerrando.fecha_programada) }} · {{ cerrando.tipo === 'PREVENTIVO' ? 'preventivo' : 'correctivo' }}</p>

        <label v-if="!cerrando.equipo_id && cerrando.equipos.length" class="mt-4 block text-sm"><span class="text-slate-600">Equipo atendido <span v-if="cerrando.tipo === 'CORRECTIVO'" class="text-red-600">*</span></span>
          <select v-model="equipoAtendido" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            <option value="">— Elegir —</option>
            <option v-for="e in cerrando.equipos" :key="e.id" :value="e.id">{{ e.codigo }} · {{ e.descripcion }}</option>
          </select>
        </label>

        <!-- Checklist por equipo (obs. 47) -->
        <div v-if="cerrando.equipos.length && puntos.length" class="mt-4 space-y-3">
          <p class="text-sm text-slate-600">Checklist <span v-if="cerrando.tipo === 'PREVENTIVO'" class="text-red-600">*</span><span v-else class="text-xs text-slate-400"> (opcional en correctivas)</span></p>
          <div v-for="e in cerrando.equipos" :key="e.id" class="rounded-xl border border-slate-200 p-3">
            <div class="flex items-center justify-between gap-2">
              <p class="text-sm font-medium text-marca-900">🛗 {{ e.descripcion }} <span class="text-xs text-slate-400">{{ e.codigo }}</span></p>
              <button type="button" class="rounded-full border border-emerald-400/50 px-3 py-0.5 text-xs text-emerald-700 hover:bg-emerald-50" @click="todoOk(e.id)">Todo OK</button>
            </div>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
              <div v-for="p in puntos" :key="p.codigo" class="flex items-center justify-between gap-2 text-sm">
                <span class="text-slate-700">{{ p.etiqueta }}</span>
                <div class="flex overflow-hidden rounded-full border border-slate-300 text-[11px]">
                  <button
                    v-for="st in estados" :key="st.codigo" type="button" class="px-2 py-1 transition"
                    :class="checklist[e.id]?.[p.codigo] === st.codigo ? TONO_ESTADO[st.codigo] : 'text-slate-500 hover:bg-slate-100'"
                    @click="checklist[e.id][p.codigo] = st.codigo"
                  >{{ st.etiqueta }}</button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <label class="mt-4 block text-sm"><span class="text-slate-600">Trabajo realizado y novedades <span class="text-red-600">*</span></span>
          <textarea v-model="informe" rows="5" placeholder="Ej: Se lubricaron guías y cables, se revisó el freno y el sensor de puertas. Sin novedades." class="mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:border-oro-500 focus:outline-none"></textarea>
        </label>

        <div class="mt-4">
          <div class="flex items-center justify-between"><span class="text-sm text-slate-600">Materiales usados (se descuentan del almacén)</span><button type="button" class="text-sm text-marca-600 underline" @click="agregarMaterial">+ Agregar</button></div>
          <div v-for="(u, i) in usados" :key="i" class="mt-2 flex flex-wrap items-center gap-2">
            <select v-model="u.insumo_id" class="min-w-0 flex-1 rounded border border-slate-300 px-2 py-1.5 text-sm" @change="elegirBien(u)">
              <option value="">— Material —</option>
              <option v-for="m in materiales" :key="m.id" :value="m.id">{{ m.descripcion }} ({{ m.stock }})</option>
            </select>
            <select v-model="u.almacen_id" class="rounded border border-slate-300 px-2 py-1.5 text-sm"><option v-for="a in almacenesDe(u.insumo_id)" :key="a.almacen_id" :value="a.almacen_id">{{ a.almacen }} · {{ a.saldo }}</option></select>
            <input v-model.number="u.cantidad" type="number" min="0.01" step="any" class="w-20 rounded border border-slate-300 px-2 py-1.5 text-sm" />
            <button type="button" class="text-rose-700" aria-label="Quitar" @click="usados.splice(i, 1)">×</button>
          </div>
        </div>

        <!-- Foto opcional -->
        <label class="mt-4 block text-sm"><span class="text-slate-600">Foto del trabajo (opcional)</span>
          <input type="file" accept="image/*" capture="environment" class="mt-1 block w-full text-sm" @change="elegirFoto" />
          <img v-if="fotoVista" :src="fotoVista" alt="Vista previa de la foto" class="mt-2 max-h-40 rounded-lg object-cover" />
        </label>

        <!-- Firma en sitio de quien recibe el trabajo -->
        <div v-if="!cerrando.firmada" class="mt-4">
          <p class="text-sm text-slate-600">Firma de quien recibe el trabajo (opcional; si no firma aquí, el cliente firma después en su portal)</p>
          <input v-model="firmadoPor" placeholder="Nombre de quien firma" class="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm" />
          <FirmaPad class="mt-2" @cambio="firma = $event" />
        </div>

        <p v-if="error" class="mt-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
        <div class="mt-5 flex justify-end gap-3">
          <button type="button" class="rounded border border-slate-300 px-4 py-2 text-sm" @click="cerrando = null">Cancelar</button>
          <button :disabled="enviando" class="rounded bg-gradient-to-r from-oro-500 to-oro-400 px-5 py-2 text-sm font-bold text-marca-950 disabled:opacity-60">{{ enviando ? 'Guardando…' : 'Marcar como realizada' }}</button>
        </div>
      </form>
    </div>
  </div>
</template>
