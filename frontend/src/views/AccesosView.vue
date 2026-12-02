<script setup>
import { ref, reactive, onMounted } from 'vue'
import { accesos, leerError } from '@/services'

// Bitácora de accesos (obs. 58): ingresos, salidas e intentos fallidos al sistema.
const EVENTOS = { LOGIN: 'Ingreso', LOGOUT: 'Salida', FALLO: 'Intento fallido', TOKEN: 'Acceso con token', OTP_SOLICITADO: 'Código solicitado', OTP_FALLO: 'Código incorrecto' }
const TONO = { FALLO: 'bg-red-100 text-red-800', OTP_FALLO: 'bg-red-100 text-red-800', LOGIN: 'bg-emerald-100 text-emerald-800', LOGOUT: 'bg-slate-100 text-slate-700' }

const filtros = reactive({ evento: '', desde: '', hasta: '' })
const filas = ref([])
const meta = ref({ current_page: 1, last_page: 1, total: 0 })
const cargando = ref(false)
const error = ref('')

async function cargar(pagina = 1) {
  cargando.value = true
  error.value = ''
  try {
    const params = Object.fromEntries(Object.entries({ ...filtros, page: pagina, per_page: 25 }).filter(([, v]) => v !== ''))
    const r = await accesos(params)
    filas.value = r.data
    meta.value = { current_page: r.current_page, last_page: r.last_page, total: r.total }
  } catch (e) {
    error.value = leerError(e).mensaje
  } finally {
    cargando.value = false
  }
}

const fechaHora = (v) => (v ? new Date(v).toLocaleString('es-BO', { dateStyle: 'short', timeStyle: 'short' }) : '—')

onMounted(() => cargar())
</script>

<template>
  <div>
    <h1 class="text-2xl font-bold text-white">Bitácora de accesos</h1>
    <p class="text-sm text-white/60">Quién entró al sistema, cuándo y desde dónde; también los intentos fallidos.</p>

    <form class="mt-6 flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm" @submit.prevent="cargar(1)">
      <label class="text-xs text-slate-500">Evento
        <select v-model="filtros.evento" class="mt-1 block rounded border border-slate-300 px-3 py-2 text-sm text-slate-800">
          <option value="">Todos</option>
          <option v-for="(t, c) in EVENTOS" :key="c" :value="c">{{ t }}</option>
        </select>
      </label>
      <label class="text-xs text-slate-500">Desde<input v-model="filtros.desde" type="date" class="mt-1 block rounded border border-slate-300 px-3 py-2 text-sm text-slate-800" /></label>
      <label class="text-xs text-slate-500">Hasta<input v-model="filtros.hasta" type="date" class="mt-1 block rounded border border-slate-300 px-3 py-2 text-sm text-slate-800" /></label>
      <button class="rounded bg-marca-900 px-4 py-2 text-sm font-medium text-white hover:bg-marca-700">Filtrar</button>
      <span class="ml-auto text-sm text-slate-500">{{ meta.total }} registro(s)</span>
    </form>

    <p v-if="error" class="mt-4 rounded bg-red-50 px-3 py-2 text-sm text-red-800">{{ error }}</p>

    <div class="mt-4 overflow-x-auto rounded-lg bg-white shadow-sm">
      <table class="min-w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
          <tr><th class="px-4 py-3">Fecha</th><th class="px-4 py-3">Evento</th><th class="px-4 py-3">Usuario</th><th class="px-4 py-3">IP</th><th class="px-4 py-3">Navegador</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="!filas.length"><td colspan="5" class="px-4 py-8 text-center text-slate-400">{{ cargando ? 'Cargando…' : 'Sin registros con esos filtros.' }}</td></tr>
          <tr v-for="a in filas" :key="a.id">
            <td class="whitespace-nowrap px-4 py-2">{{ fechaHora(a.created_at) }}</td>
            <td class="px-4 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="TONO[a.evento] ?? 'bg-amber-100 text-amber-800'">{{ EVENTOS[a.evento] ?? a.evento }}</span></td>
            <td class="px-4 py-2">{{ a.usuario?.name ?? a.username_intentado ?? '—' }}<div v-if="a.usuario" class="text-xs text-slate-400">{{ a.usuario.username }}</div></td>
            <td class="px-4 py-2 font-mono text-xs">{{ a.ip ?? '—' }}</td>
            <td class="max-w-xs truncate px-4 py-2 text-xs text-slate-500" :title="a.user_agent">{{ a.user_agent ?? '—' }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="meta.last_page > 1" class="mt-3 flex items-center justify-end gap-2 text-sm text-white/80">
      <button :disabled="meta.current_page <= 1" class="rounded border border-white/20 px-3 py-1 disabled:opacity-40" @click="cargar(meta.current_page - 1)">Anterior</button>
      <span>Página {{ meta.current_page }} de {{ meta.last_page }}</span>
      <button :disabled="meta.current_page >= meta.last_page" class="rounded border border-white/20 px-3 py-1 disabled:opacity-40" @click="cargar(meta.current_page + 1)">Siguiente</button>
    </div>
  </div>
</template>
