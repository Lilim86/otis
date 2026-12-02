<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { obtenerResumen, alertas } from '@/services'
import { useSesionStore } from '@/stores/sesion'
import TarjetaKpi from '@/components/TarjetaKpi.vue'
import Icono from '@/components/Icono.vue'
import GraficoBarras from '@/components/graficos/GraficoBarras.vue'
import GraficoDona from '@/components/graficos/GraficoDona.vue'
import { SERIES, OTROS, bs, bsCorto, mesCorto } from '@/components/graficos/paleta'

const sesion = useSesionStore()
const resumen = ref(null)
const avisos = ref({ contratos: null, repuestos: null, reparaciones: null })
const error = ref('')
const cargando = ref(true)

const fechaCorta = (v) => (v ? String(v).slice(0, 10).split('-').reverse().join('/') : '—')
const mesActual = new Date().toISOString().slice(0, 7)
const hoyLargo = new Date().toLocaleDateString('es-BO', { weekday: 'long', day: 'numeric', month: 'long' })
const saludo = (() => {
  const h = new Date().getHours()
  return h < 12 ? 'Buenos días' : h < 19 ? 'Buenas tardes' : 'Buenas noches'
})()
const nombre = computed(() => (sesion.usuario?.name || sesion.usuario?.username || '').split(' ')[0])

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    resumen.value = await obtenerResumen()
    // Cada alerta exige ver su módulo: la que el rol no puede ver queda sin dato y no rompe el panel.
    const [contratos, repuestos, reparaciones] = await Promise.all([
      alertas({ tipo: 'contratos', dias: 30 }).catch(() => null),
      alertas({ tipo: 'repuestos' }).catch(() => null),
      alertas({ tipo: 'reparaciones', dias: 30 }).catch(() => null),
    ])
    avisos.value = { contratos: contratos?.length ?? null, repuestos: repuestos?.length ?? null, reparaciones: reparaciones?.length ?? null }
  } catch {
    error.value = 'No se pudo cargar el resumen. Revisa que el backend esté corriendo.'
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const g = computed(() => resumen.value?.graficos ?? {})
const cobranza = computed(() => g.value.cobranza_mensual ?? [])
const cobradoAnio = computed(() => cobranza.value.reduce((s, m) => s + m.cobrado, 0))
const programadoAnio = computed(() => cobranza.value.filter((m) => m.mes <= mesActual).reduce((s, m) => s + m.programado, 0))
const eficiencia = computed(() => (programadoAnio.value ? Math.round((cobradoAnio.value / programadoAnio.value) * 100) : 0))

const cartera = computed(() => {
  const c = resumen.value?.cartera
  if (!c) return []
  return [
    { etiqueta: 'Cobrado', n: c.cobrado },
    { etiqueta: 'Por vencer', n: c.por_vencer },
    { etiqueta: 'Vencido', n: c.vencido },
  ]
})
const atrasos = computed(() => (resumen.value?.atrasos_criticos ? resumen.value.atrasos_criticos.emergencias.length + resumen.value.atrasos_criticos.visitas.length : 0))
const visitasHechas = computed(() => (g.value.visitas_mensual ?? []).map((m) => m.realizadas))

// Clientes: se ordenan con un clic en el encabezado.
const orden = ref({ clave: 'por_cobrar_bs', dir: -1 })
const clientes = computed(() => [...(resumen.value?.clientes ?? [])].sort((a, b) => {
  const x = a[orden.value.clave] ?? ''
  const y = b[orden.value.clave] ?? ''
  return (x > y ? 1 : x < y ? -1 : 0) * orden.value.dir
}))
const maxDeuda = computed(() => Math.max(...(resumen.value?.clientes ?? []).map((c) => c.por_cobrar_bs), 1))
const ordenarPor = (clave) => (orden.value = { clave, dir: orden.value.clave === clave ? -orden.value.dir : -1 })
const COLUMNAS = [['cliente', 'Cliente'], ['contratos', 'Contratos'], ['equipos', 'Equipos'], ['por_cobrar_bs', 'Por cobrar'], ['vencido_bs', 'Vencido'], ['proxima_visita', 'Próxima visita']]

const ALERTAS = [
  { clave: 'contratos', titulo: 'Contratos vencidos o por vencer', detalle: 'próximos 30 días', icono: 'contrato', a: { name: 'modulo', params: { clave: 'contratos' } } },
  { clave: 'repuestos', titulo: 'Repuestos con stock bajo', detalle: 'bajo el mínimo', icono: 'caja', a: { name: 'modulo', params: { clave: 'insumos' } } },
  { clave: 'reparaciones', titulo: 'Reparaciones abiertas', detalle: 'hace más de 30 días', icono: 'tecnico', a: { name: 'modulo', params: { clave: 'emergencias' } } },
]
</script>

<template>
  <div class="space-y-8">
    <!-- Encabezado -->
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-sm capitalize text-oro-300/80">{{ hoyLargo }}</p>
        <h1 class="font-titulo text-2xl font-bold text-marca-900 sm:text-3xl">{{ saludo }}{{ nombre ? `, ${nombre}` : '' }}</h1>
        <p class="text-sm text-slate-500">Así va la empresa hoy.</p>
      </div>
      <div class="flex gap-2">
        <button class="flex items-center gap-2 rounded-full border border-white/15 px-4 py-2 text-sm text-slate-700 transition hover:border-oro-300/50 hover:text-white" :disabled="cargando" @click="cargar">
          <Icono nombre="reloj" class="size-4" :class="cargando ? 'animate-spin' : ''" /> Actualizar
        </button>
        <RouterLink :to="{ name: 'reportes' }" class="flex items-center gap-2 rounded-full bg-gradient-to-r from-oro-400 to-oro-600 px-4 py-2 text-sm font-semibold text-noche shadow-lg shadow-oro-500/20 transition hover:brightness-110">
          <Icono nombre="reportes" class="size-4" /> Reportes
        </RouterLink>
      </div>
    </div>

    <p v-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{{ error }}</p>

    <!-- Indicadores -->
    <div v-if="!resumen && cargando" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <div v-for="i in 4" :key="i" class="h-32 animate-pulse rounded-2xl bg-white/[0.04]" />
    </div>
    <div v-if="resumen" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <TarjetaKpi titulo="Edificios" :valor="resumen.total_edificios" icono="edificio" tono="azul" :detalle="resumen.total_clientes != null ? `${resumen.total_clientes} clientes` : null" :a="{ name: 'modulo', params: { clave: 'edificios' } }" />
      <TarjetaKpi titulo="Equipos" :valor="resumen.total_equipos" icono="ascensor" tono="oro" detalle="ascensores registrados" :a="{ name: 'modulo', params: { clave: 'equipos' } }" />
      <TarjetaKpi titulo="Contratos vigentes" :valor="resumen.total_contratos" icono="contrato" tono="verde" :detalle="bs(resumen.monto_contratos)" :a="{ name: 'modulo', params: { clave: 'contratos' } }" />
      <TarjetaKpi
        v-if="resumen.cartera" titulo="Cobrado en 12 meses" :valor="cobradoAnio" icono="financiero" tono="oro" :formato="bs"
        :detalle="`${eficiencia} % de lo programado a la fecha`" :tendencia="cobranza.map((m) => m.cobrado)"
      />
      <TarjetaKpi v-else titulo="Dólar (Bs)" :valor="resumen.dolar_bob ?? 0" icono="dolar" tono="azul" :formato="(n) => n.toFixed(2)" :detalle="resumen.dolar_bob == null ? 'Servicio externo sin respuesta' : 'tipo de cambio de hoy'" />
    </div>

    <!-- Atrasos críticos (obs. 48): P1/P2 vencidas y visitas adelantadas por riesgo que no se hicieron -->
    <section v-if="atrasos" class="rounded-2xl border border-rose-400/40 bg-rose-50 p-4">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 font-semibold text-rose-700"><Icono nombre="alerta" class="size-5" /> Atrasos críticos ({{ atrasos }})</h2>
        <RouterLink :to="{ name: 'emergencias-bandeja' }" class="text-sm text-rose-700 underline">Ir a la bandeja →</RouterLink>
      </div>
      <ul class="mt-2 space-y-1 text-sm text-slate-700">
        <li v-for="e in resumen.atrasos_criticos.emergencias" :key="`e${e.id}`">Emergencia <b>{{ e.prioridad }}</b> en {{ e.edificio }} · {{ e.tecnico ?? 'sin técnico' }} · van {{ e.horas }} h de {{ e.objetivo_horas }} h</li>
        <li v-for="v in resumen.atrasos_criticos.visitas" :key="`v${v.id}`">Visita adelantada por riesgo en {{ v.edificio }} · {{ v.tecnico ?? 'sin técnico' }} · era para el {{ fechaCorta(v.fecha_programada) }} ({{ v.dias }} día(s) de atraso)</li>
      </ul>
    </section>

    <!-- Alertas -->
    <div class="grid gap-4 sm:grid-cols-3">
      <RouterLink
        v-for="al in ALERTAS.filter((x) => avisos[x.clave] !== null || cargando)" :key="al.clave" :to="al.a"
        class="group flex items-center gap-4 rounded-2xl border p-4 transition hover:-translate-y-0.5"
        :class="avisos[al.clave] ? 'border-amber-400/30 bg-amber-50 hover:border-amber-300/60' : 'border-white/[0.07] bg-white hover:border-emerald-300/40'"
      >
        <span class="grid size-11 shrink-0 place-items-center rounded-xl" :class="avisos[al.clave] ? 'bg-amber-200 text-amber-700' : 'bg-emerald-100 text-emerald-700'">
          <Icono :nombre="avisos[al.clave] ? 'alerta' : 'check'" class="size-5" />
        </span>
        <span class="min-w-0 flex-1">
          <span class="block text-sm text-slate-700">{{ al.titulo }}</span>
          <span class="block text-xs text-slate-500">{{ al.detalle }}</span>
        </span>
        <span class="font-titulo text-2xl font-bold" :class="avisos[al.clave] ? 'text-amber-700' : 'text-emerald-700'">{{ avisos[al.clave] ?? '…' }}</span>
      </RouterLink>
    </div>

    <!-- Cobranza -->
    <div v-if="cobranza.length" class="grid gap-4 xl:grid-cols-3">
      <section class="rounded-2xl border border-white/[0.07] bg-white p-5 shadow-sm xl:col-span-2">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 class="font-semibold text-marca-900">Cobranza mensual</h2>
          <span class="text-xs text-slate-500">Programado (cuotas) frente a cobrado (aprobado), últimos 12 meses</span>
        </div>
        <GraficoBarras
          class="mt-4" :datos="cobranza" :formato="bs" :formato-eje="bsCorto" :resaltar="mesActual"
          :series="[{ clave: 'programado', nombre: 'Programado', color: SERIES[1] }, { clave: 'cobrado', nombre: 'Cobrado', color: SERIES[0] }]"
        />
      </section>
      <section class="rounded-2xl border border-white/[0.07] bg-white p-5 shadow-sm">
        <div class="flex items-baseline justify-between">
          <h2 class="font-semibold text-marca-900">Cartera</h2>
          <RouterLink v-if="sesion.puede('cobranzas.ver')" :to="{ name: 'cobranza-analisis' }" class="text-xs text-oro-300 hover:underline">Análisis →</RouterLink>
        </div>
        <GraficoDona class="mt-4" :items="cartera" :formato="bsCorto" titulo="Bs en cuotas" />
        <div v-if="g.antiguedad_deuda" class="mt-5 border-t border-white/[0.06] pt-4">
          <p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">Vencido por antigüedad</p>
          <div v-for="t in g.antiguedad_deuda" :key="t.tramo" class="mb-2">
            <div class="flex justify-between text-xs"><span class="text-slate-600">{{ t.tramo }} <span class="text-slate-400">· {{ t.cuotas }} cuota(s)</span></span><span class="font-medium tabular-nums text-slate-800">{{ bs(t.monto) }}</span></div>
            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/[0.06]">
              <div class="h-full rounded-full bg-oro-500 transition-all duration-700" :style="{ width: `${(t.monto / Math.max(...g.antiguedad_deuda.map((x) => x.monto), 1)) * 100}%` }" />
            </div>
          </div>
        </div>
      </section>
    </div>

    <!-- Técnicos y visitas -->
    <template v-if="resumen?.tecnicos">
      <div class="flex items-center justify-between">
        <h2 class="font-titulo text-lg font-semibold text-marca-900">Técnicos y visitas</h2>
        <RouterLink :to="{ name: 'cronograma' }" class="text-sm text-oro-300 hover:underline">Ver cronograma →</RouterLink>
      </div>
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <TarjetaKpi titulo="Visitas hoy" :valor="resumen.visitas.hoy" icono="secretaria" tono="azul" :a="{ name: 'cronograma' }" />
        <TarjetaKpi titulo="En curso ahora" :valor="resumen.visitas.en_curso" icono="tecnico" tono="verde" detalle="técnicos en sitio" />
        <TarjetaKpi titulo="Sin técnico" :valor="resumen.visitas.sin_tecnico" icono="mano" :tono="resumen.visitas.sin_tecnico ? 'ambar' : 'verde'" detalle="próximos 7 días" :a="{ name: 'cronograma' }" />
        <TarjetaKpi titulo="Atrasadas" :valor="resumen.visitas.atrasadas" icono="reloj" :tono="resumen.visitas.atrasadas ? 'rojo' : 'verde'" detalle="pasó la fecha sin realizarse" :a="{ name: 'modulo', params: { clave: 'visitas-mantenimiento' } }" />
      </div>
      <div class="grid gap-4 xl:grid-cols-3">
        <section v-if="g.visitas_mensual" class="rounded-2xl border border-white/[0.07] bg-white p-5 shadow-sm xl:col-span-2">
          <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-semibold text-marca-900">Visitas por mes</h2>
            <span class="text-xs text-slate-500">según la fecha programada</span>
          </div>
          <GraficoBarras
            class="mt-4" apilado :datos="g.visitas_mensual" :resaltar="mesActual" :alto="200"
            :series="[{ clave: 'realizadas', nombre: 'Realizadas', color: SERIES[0] }, { clave: 'pendientes', nombre: 'Pendientes', color: SERIES[1] }, { clave: 'canceladas', nombre: 'Canceladas', color: OTROS }]"
          />
        </section>
        <section class="rounded-2xl border border-white/[0.07] bg-white p-5 shadow-sm">
          <h2 class="font-semibold text-marca-900">Equipo técnico</h2>
          <ul class="mt-3 space-y-1">
            <li v-for="t in resumen.tecnicos" :key="t.id" class="flex items-center gap-3 rounded-lg px-2 py-2 transition hover:bg-white/[0.04]">
              <span class="grid size-8 shrink-0 place-items-center rounded-full text-[11px] font-bold" :class="t.en_curso ? 'bg-emerald-100 text-emerald-700 ring-2 ring-emerald-400/40' : 'bg-marca-100 text-marca-700'">
                {{ t.nombre.split(' ').map((p) => p[0]).slice(0, 2).join('') }}
              </span>
              <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-medium text-marca-900">{{ t.nombre }}</span>
                <span v-if="t.en_curso" class="block truncate text-xs text-emerald-700">En {{ t.en_curso.edificio }}</span>
                <span v-else class="block text-xs text-slate-500">{{ t.hoy }} hoy · {{ t.pendientes }} pendientes</span>
              </span>
            </li>
          </ul>
        </section>
      </div>
    </template>

    <!-- Contratos por vencer -->
    <section v-if="g.contratos_por_vencer?.some((m) => m.n)" class="rounded-2xl border border-white/[0.07] bg-white p-5 shadow-sm">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="font-semibold text-marca-900">Renovaciones: contratos que terminan</h2>
        <span class="text-xs text-slate-500">próximos 6 meses</span>
      </div>
      <div class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-6">
        <RouterLink v-for="m in g.contratos_por_vencer" :key="m.mes" :to="{ name: 'modulo', params: { clave: 'contratos' } }" class="rounded-xl border px-3 py-3 text-center transition hover:border-oro-300/50" :class="m.n ? 'border-oro-400/30 bg-oro-100' : 'border-white/[0.06]'">
          <span class="block text-xs capitalize text-slate-500">{{ mesCorto(m.mes) }}</span>
          <span class="block font-titulo text-xl font-bold" :class="m.n ? 'text-oro-700' : 'text-slate-400'">{{ m.n }}</span>
        </RouterLink>
      </div>
    </section>

    <!-- Clientes -->
    <template v-if="resumen?.clientes">
      <div class="flex items-center justify-between">
        <h2 class="font-titulo text-lg font-semibold text-marca-900">Clientes con más por cobrar</h2>
        <RouterLink :to="{ name: 'modulo', params: { clave: 'empresas' } }" class="text-sm text-oro-300 hover:underline">Ver todos ({{ resumen.total_clientes }}) →</RouterLink>
      </div>
      <div class="overflow-x-auto rounded-2xl border border-white/[0.07] bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
          <thead class="text-xs uppercase tracking-wide text-slate-500">
            <tr>
              <th v-for="[clave, titulo] in COLUMNAS" :key="clave" class="px-4 py-3">
                <button class="inline-flex items-center gap-1 uppercase hover:text-white" @click="ordenarPor(clave)">
                  {{ titulo }}<Icono :nombre="orden.clave !== clave ? 'ordenar' : orden.dir > 0 ? 'arriba' : 'abajo'" class="size-3.5" :class="orden.clave === clave ? 'text-oro-300' : 'opacity-40'" />
                </button>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/[0.05]">
            <tr v-if="!clientes.length"><td colspan="6" class="px-4 py-6 text-center text-slate-400">Aún no hay clientes registrados.</td></tr>
            <tr v-for="c in clientes" :key="c.id" class="transition hover:bg-white/[0.03]">
              <td class="px-4 py-3 font-medium text-marca-900">{{ c.cliente }}</td>
              <td class="px-4 py-3 tabular-nums">{{ c.contratos }}</td>
              <td class="px-4 py-3 tabular-nums">{{ c.equipos }}</td>
              <td class="px-4 py-3">
                <span class="tabular-nums" :class="c.por_cobrar_bs > 0 ? 'font-semibold text-amber-700' : 'text-slate-500'">{{ bs(c.por_cobrar_bs) }}</span>
                <div class="mt-1 h-1 w-28 overflow-hidden rounded-full bg-white/[0.06]"><div class="h-full rounded-full bg-oro-500" :style="{ width: `${(c.por_cobrar_bs / maxDeuda) * 100}%` }" /></div>
              </td>
              <td class="px-4 py-3 tabular-nums" :class="c.vencido_bs > 0 ? 'font-semibold text-rose-700' : 'text-slate-500'">{{ bs(c.vencido_bs) }}</td>
              <td class="px-4 py-3">{{ fechaCorta(c.proxima_visita) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- Almacén -->
    <div v-if="resumen?.stock_bajo || resumen?.herramientas_en_poder" class="grid gap-4 lg:grid-cols-2">
      <section v-if="resumen.stock_bajo" class="rounded-2xl border border-white/[0.07] bg-white p-5 shadow-sm">
        <h2 class="font-semibold text-marca-900">Stock bajo el mínimo <span class="text-amber-700">({{ resumen.stock_bajo.length }})</span></h2>
        <p v-if="!resumen.stock_bajo.length" class="mt-2 text-sm text-emerald-700">Todo el inventario está sobre su mínimo.</p>
        <ul class="mt-3 space-y-2.5 text-sm">
          <li v-for="i in resumen.stock_bajo.slice(0, 6)" :key="i.id">
            <div class="flex justify-between"><span>{{ i.descripcion }} <span class="text-xs text-slate-400">{{ i.codigo }}</span></span><span class="font-semibold tabular-nums text-rose-700">{{ i.stock_actual }} / {{ i.stock_minimo }}</span></div>
            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/[0.06]"><div class="h-full rounded-full bg-rose-400/80" :style="{ width: `${Math.min((i.stock_actual / Math.max(i.stock_minimo, 1)) * 100, 100)}%` }" /></div>
          </li>
        </ul>
      </section>
      <section v-if="resumen.herramientas_en_poder" class="rounded-2xl border border-white/[0.07] bg-white p-5 shadow-sm">
        <div class="flex justify-between"><h2 class="font-semibold text-marca-900">Herramientas fuera del almacén</h2><RouterLink :to="{ name: 'herramientas' }" class="text-sm text-oro-300 hover:underline">Ver →</RouterLink></div>
        <p v-if="!resumen.herramientas_en_poder.length" class="mt-2 text-sm text-emerald-700">Todas están guardadas.</p>
        <ul class="mt-2 divide-y divide-white/[0.05] text-sm">
          <li v-for="h in resumen.herramientas_en_poder" :key="`${h.personal_id}-${h.insumo_id}`" class="flex justify-between py-2"><span>{{ h.herramienta }} × {{ h.cantidad }}</span><span class="text-slate-500">{{ h.persona }} · <b :class="h.dias > 7 ? 'text-amber-700' : ''">{{ h.dias }} d</b></span></li>
        </ul>
      </section>
    </div>
  </div>
</template>
