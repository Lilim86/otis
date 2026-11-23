<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { emergencias, leerError } from '@/services'
import { useSesionStore } from '@/stores/sesion'
import { CRITICIDAD, COMPONENTE, PRIORIDAD } from '@/modulos/tecnico'

/**
 * Bandeja del despacho: emergencias abiertas de la más crítica a la menos (y la más antigua primero).
 * "Asignar" muestra los 3 técnicos que propone el sistema con su motivo.
 */
const sesion = useSesionStore()
const puedeAsignar = computed(() => sesion.puede('emergencias.asignar'))

const lista = ref([])
const cargando = ref(true)
const aviso = ref({ tipo: '', texto: '' })
const reloj = ref(Date.now())
const modal = ref(null) // { emergencia, candidatos, cargando, eligiendo }

const COLOR = {
  CRITICA: 'bg-rose-600 text-white ring-rose-400/50',
  ALTA: 'bg-orange-500 text-white ring-orange-300/50',
  MEDIA: 'bg-amber-300 text-black ring-amber-200/50',
  BAJA: 'bg-slate-400 text-slate-950 ring-slate-300/50',
}
const BORDE = { CRITICA: 'border-l-rose-500', ALTA: 'border-l-orange-500', MEDIA: 'border-l-amber-400', BAJA: 'border-l-slate-400' }

async function cargar() {
  try {
    lista.value = await emergencias.bandeja()
  } catch (e) {
    aviso.value = { tipo: 'error', texto: leerError(e).mensaje }
  } finally {
    cargando.value = false
  }
}

// El tiempo transcurrido se actualiza solo y la bandeja se refresca cada minuto.
let temporizador
onMounted(() => {
  cargar()
  temporizador = setInterval(() => {
    reloj.value = Date.now()
    cargar()
  }, 60_000)
})
onBeforeUnmount(() => clearInterval(temporizador))

function transcurrido(iso) {
  const min = Math.max(0, Math.floor((reloj.value - new Date(iso).getTime()) / 60_000))
  if (min < 60) return `${min} min`
  const h = Math.floor(min / 60)
  return h < 24 ? `${h} h ${min % 60} min` : `${Math.floor(h / 24)} d ${h % 24} h`
}

// Una sola escala: P1..P4 (P1 = Crítica). El color sigue a la criticidad equivalente.
const CRIT_DE = { P1: 'CRITICA', P2: 'ALTA', P3: 'MEDIA', P4: 'BAJA' }
const critDe = (e) => CRIT_DE[e.prioridad] ?? e.criticidad
const resumen = computed(() => Object.keys(PRIORIDAD).map((p) => ({ codigo: p, n: lista.value.filter((e) => e.prioridad === p).length })))
const enAlerta = computed(() => lista.value.filter((e) => e.alerta).length)

async function abrir(e) {
  modal.value = { emergencia: e, candidatos: [], cargando: true, eligiendo: null }
  try {
    modal.value.candidatos = await emergencias.candidatos(e.id)
  } catch (err) {
    aviso.value = { tipo: 'error', texto: leerError(err).mensaje }
    modal.value = null
    return
  }
  modal.value.cargando = false
}

async function asignar(c) {
  modal.value.eligiendo = c.id
  try {
    await emergencias.asignar(modal.value.emergencia.id, c.id)
    aviso.value = { tipo: 'ok', texto: `${c.nombre} quedó a cargo de la emergencia en ${modal.value.emergencia.equipo?.edificio}. Se le avisó por correo si tiene uno registrado.` }
    modal.value = null
    await cargar()
  } catch (err) {
    const x = leerError(err)
    aviso.value = { tipo: 'error', texto: Object.values(x.campos)[0] ?? x.mensaje }
    modal.value.eligiendo = null
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-xl font-bold text-marca-900">Bandeja de emergencias</h1>
        <p class="text-sm text-slate-500">Abiertas por prioridad (P1 a P4) y, dentro de cada una, la que más espera. P1 y P2 se asignan solas al técnico más cercano. Se actualiza cada minuto.</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <span v-for="r in resumen" :key="r.codigo" class="rounded-full px-3 py-1 text-xs font-semibold ring-2" :class="COLOR[CRIT_DE[r.codigo]]">{{ PRIORIDAD[r.codigo].texto }}: {{ r.n }}</span>
        <span v-if="enAlerta" class="animate-pulse rounded-full bg-rose-600 px-3 py-1 text-xs font-bold text-white">⚠ {{ enAlerta }} pasaron la mitad de su tiempo sin técnico</span>
      </div>
    </div>

    <p v-if="aviso.texto" class="mt-3 rounded px-3 py-2 text-sm" :class="aviso.tipo === 'error' ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-800'" role="status">{{ aviso.texto }}</p>

    <p v-if="cargando" class="py-10 text-center text-slate-400">Cargando…</p>
    <p v-else-if="!lista.length" class="mt-4 rounded-lg bg-white p-10 text-center text-slate-500 shadow-sm">No hay emergencias abiertas.</p>

    <ol class="mt-4 space-y-3">
      <li v-for="(e, i) in lista" :key="e.id" class="rounded-lg border-l-4 bg-white p-4 shadow-sm" :class="[BORDE[critDe(e)] ?? 'border-l-slate-300', e.alerta ? 'ring-2 ring-rose-500' : '']">
        <div class="flex flex-wrap items-start gap-4">
          <div class="w-8 text-center font-mono text-lg font-bold text-slate-400">{{ i + 1 }}</div>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="rounded-full px-2.5 py-0.5 text-xs font-bold uppercase tracking-wide" :class="COLOR[critDe(e)] ?? 'bg-slate-200 text-slate-700'">{{ PRIORIDAD[e.prioridad]?.texto ?? CRITICIDAD[e.criticidad]?.texto ?? e.gravedad }}</span>
              <span v-if="e.objetivo_horas" class="text-xs text-slate-500">atender en {{ e.objetivo_horas }} h</span>
              <span v-if="e.alerta" class="rounded-full bg-rose-600 px-2.5 py-0.5 text-xs font-bold text-white">⚠ más de la mitad del tiempo sin técnico</span>
              <span v-if="e.sin_contrato" class="rounded-full bg-slate-800 px-2.5 py-0.5 text-xs font-bold text-white">Sin contrato vigente</span>
              <span v-else-if="e.visita" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-600">Visita #{{ e.visita.id }} · {{ e.visita.situacion }}</span>
              <span v-if="e.personas_atrapadas" class="animate-pulse rounded-full bg-rose-500/15 px-2.5 py-0.5 text-xs font-bold text-rose-700">Personas atrapadas</span>
              <span class="text-sm font-semibold text-marca-900">{{ e.equipo?.edificio }}</span>
              <span class="text-xs text-slate-500">{{ e.equipo?.codigo }}<template v-if="e.zona"> · zona {{ e.zona }}</template></span>
            </div>
            <p class="mt-1 text-sm text-slate-700">{{ e.descripcion }}</p>
            <p class="mt-1 text-xs text-slate-500">
              Componente probable: <b>{{ COMPONENTE[e.sugerencia.componente] ?? '—' }}</b>
              <template v-if="e.sugerencia.repuesto"> · repuesto: {{ e.sugerencia.repuesto.nombre }} ({{ e.sugerencia.repuesto.stock > 0 ? `${e.sugerencia.repuesto.stock} en almacén` : 'sin stock' }})</template>
              <template v-if="e.sugerencia.criticidad"> · confianza {{ Math.round(e.sugerencia.confianza ?? 0) }} % ({{ e.sugerencia.origen === 'MODELO' ? 'modelo' : 'reglas' }})</template>
            </p>
          </div>
          <div class="text-right">
            <!-- Dos contadores: «esperando» (sin técnico) y «en atención desde» (con técnico). -->
            <template v-if="!e.tecnico">
              <div class="font-mono text-lg font-bold tabular-nums" :class="e.alerta || e.prioridad === 'P1' ? 'text-rose-600' : 'text-marca-900'">{{ transcurrido(e.reportada_en) }}</div>
              <div class="text-xs text-slate-500">esperando técnico</div>
            </template>
            <template v-else>
              <div class="font-mono text-lg font-bold tabular-nums text-emerald-700">{{ transcurrido(e.fecha_asignacion) }}</div>
              <div class="text-xs text-slate-500">en atención desde {{ new Date(e.fecha_asignacion).toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit' }) }}</div>
            </template>
          </div>
          <div class="w-44 text-right">
            <template v-if="e.tecnico">
              <div class="text-xs text-slate-500">{{ e.situacion }}</div>
              <div class="text-sm font-semibold text-marca-900">{{ e.tecnico.nombre }}</div>
              <button v-if="puedeAsignar" class="mt-1 text-xs text-marca-600 underline hover:text-oro-600" @click="abrir(e)">Reasignar</button>
            </template>
            <button v-else-if="puedeAsignar" class="rounded bg-marca-900 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-700" @click="abrir(e)">Asignar</button>
            <span v-else class="text-xs text-slate-400">Sin asignar</span>
          </div>
        </div>
      </li>
    </ol>

    <!-- Candidatos -->
    <div v-if="modal" class="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-black/50 p-4" @mousedown.self="modal = null">
      <div class="my-10 w-full max-w-xl rounded-lg bg-white p-6 shadow-xl" role="dialog" aria-modal="true" aria-label="Asignar técnico">
        <div class="flex items-start justify-between gap-3">
          <div>
            <h2 class="text-lg font-bold text-marca-900">Asignar técnico</h2>
            <p class="text-sm text-slate-500">{{ modal.emergencia.equipo?.edificio }} · {{ PRIORIDAD[modal.emergencia.prioridad]?.texto ?? CRITICIDAD[modal.emergencia.criticidad]?.texto }}<template v-if="modal.emergencia.zona"> · zona {{ modal.emergencia.zona }}</template></p>
          </div>
          <button class="text-2xl leading-none text-slate-400 hover:text-slate-600" aria-label="Cerrar" @click="modal = null">×</button>
        </div>

        <p v-if="modal.cargando" class="py-8 text-center text-slate-400">Buscando técnicos…</p>
        <p v-else-if="!modal.candidatos.length" class="mt-4 rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">No hay técnicos vigentes. Revisa el cargo y la situación del personal en RRHH.</p>
        <ul v-else class="mt-4 space-y-2">
          <li v-for="(c, k) in modal.candidatos" :key="c.id" class="flex items-start justify-between gap-3 rounded-lg border p-3" :class="k === 0 ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200'">
            <div class="min-w-0">
              <div class="font-semibold text-marca-900">{{ c.nombre }} <span v-if="k === 0" class="ml-1 rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-bold uppercase text-white">Recomendado</span></div>
              <p class="mt-0.5 text-xs text-slate-600">{{ c.motivo }}</p>
            </div>
            <button :disabled="!!modal.eligiendo" class="shrink-0 rounded px-3 py-1.5 text-sm font-semibold text-white disabled:opacity-50" :class="k === 0 ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-marca-900 hover:bg-marca-700'" @click="asignar(c)">
              {{ modal.eligiendo === c.id ? 'Asignando…' : 'Asignar' }}
            </button>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
