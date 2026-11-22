<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { personal, documentosRrhh, leerError } from '@/services'
import { useSesionStore } from '@/stores/sesion'
import { useCatalogosStore } from '@/stores/catalogos'
import { bs, fecha } from '@/modulos/comun'

/** Ficha del trabajador: antigüedad, bono, vacaciones, ausencias, asistencia del mes y su finiquito (simulado o real). */
const route = useRoute()
const router = useRouter()
const sesion = useSesionStore()
const catalogos = useCatalogosStore()

const lista = ref([])
const elegido = ref(route.query.id ? Number(route.query.id) : null)
const d = ref(null)
const aviso = ref({ tipo: '', texto: '' })
const hoy = new Date().toLocaleDateString('sv')
const sim = reactive({ fecha: hoy, motivo: 'RENUNCIA' })
const retirando = ref(false)

const p = computed(() => d.value?.personal)
const retirado = computed(() => !!p.value?.fecha_retiro)
const etiqueta = (cat, v) => catalogos.etiqueta(cat, v)
const nombre = (x) => (x ? `${x.apellidos} ${x.nombres}` : '')

async function cargar() {
  if (!elegido.value) return
  try {
    d.value = await personal.legajo(elegido.value, { fecha: sim.fecha, motivo: sim.motivo })
    aviso.value = { tipo: '', texto: '' }
  } catch (e) {
    aviso.value = { tipo: 'error', texto: leerError(e).mensaje }
  }
}

watch(elegido, (id) => {
  router.replace({ query: id ? { id } : {} })
  cargar()
})

async function retirar() {
  const motivo = etiqueta('motivos_retiro', sim.motivo)
  if (!confirm(`¿Dar de baja a ${nombre(p.value)} el ${fecha(sim.fecha)} por "${motivo}"? Se registrará su finiquito de ${bs(d.value.finiquito.total)}.`)) return
  retirando.value = true
  try {
    const r = await personal.retirar(p.value.id, sim.fecha, sim.motivo)
    aviso.value = { tipo: 'ok', texto: r.message }
    await cargar()
  } catch (e) {
    const err = leerError(e)
    aviso.value = { tipo: 'error', texto: Object.values(err.campos)[0] ?? err.mensaje }
  } finally {
    retirando.value = false
  }
}

const verFiniquito = () => documentosRrhh.finiquito(p.value.id, retirado.value ? {} : { fecha: sim.fecha, motivo: sim.motivo }).catch((e) => (aviso.value = { tipo: 'error', texto: leerError(e).mensaje }))

const ESTADO = { REG: 'Por aprobar', APR: 'Aprobada', ANL: 'Rechazada' }

onMounted(async () => {
  await catalogos.cargar().catch(() => {})
  lista.value = await personal.todos().catch(() => [])
  if (!elegido.value && lista.value.length) elegido.value = lista.value[0].id
  else cargar()
})
</script>

<template>
  <div>
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-xl font-bold text-marca-900">Legajo y finiquito</h1>
        <p class="text-sm text-slate-500">La ficha laboral de cada trabajador: antigüedad, bono, vacaciones y lo que le correspondería al retirarse.</p>
      </div>
      <label class="text-sm">Trabajador
        <select v-model="elegido" class="mt-1 block min-w-64 rounded border-slate-300 text-sm">
          <option v-for="x in lista" :key="x.id" :value="x.id">{{ nombre(x) }}{{ x.fecha_retiro ? ' (retirado)' : '' }}</option>
        </select>
      </label>
    </div>

    <p v-if="aviso.texto" class="mt-3 rounded px-3 py-2 text-sm" :class="aviso.tipo === 'error' ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-800'" role="status">{{ aviso.texto }}</p>

    <template v-if="d">
      <p v-if="!p.fecha_ingreso" class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Le falta la <b>fecha de ingreso</b> y el <b>haber básico</b>: complétalos en <RouterLink :to="{ name: 'modulo', params: { clave: 'personal' } }" class="underline">Personal</RouterLink> para que entre en la planilla.
      </p>

      <!-- Ficha -->
      <section class="mt-4 grid gap-3 md:grid-cols-4">
        <div class="rounded-lg bg-marca-900 p-4 text-white shadow-sm md:col-span-2">
          <div class="text-lg font-bold">{{ nombre(p) }}</div>
          <div class="text-sm text-marca-100">{{ p.cargo?.nombre }} · CI {{ p.ci }}</div>
          <div class="mt-2 text-xs text-marca-200">
            {{ etiqueta('tipos_contrato_laboral', p.tipo_contrato) }} · ingresó el {{ fecha(p.fecha_ingreso) }}
            <span v-if="p.fin_contrato"> · contrato hasta {{ fecha(p.fin_contrato) }}</span>
          </div>
          <div v-if="retirado" class="mt-2 inline-block rounded bg-rose-500/90 px-2 py-0.5 text-xs font-semibold">Retirado el {{ fecha(p.fecha_retiro) }} · {{ etiqueta('motivos_retiro', p.motivo_retiro) }}</div>
        </div>
        <div class="rounded-lg bg-white p-4 shadow-sm">
          <div class="text-xs uppercase text-slate-400">Antigüedad</div>
          <div class="text-lg font-bold text-marca-900">{{ d.antiguedad.anios }} a · {{ d.antiguedad.meses }} m · {{ d.antiguedad.dias }} d</div>
          <div class="text-xs text-slate-500">Bono {{ d.porcentaje_antiguedad }} %: {{ bs(d.bono_antiguedad) }}/mes</div>
        </div>
        <div class="rounded-lg bg-white p-4 shadow-sm">
          <div class="text-xs uppercase text-slate-400">Haber básico</div>
          <div class="text-lg font-bold text-marca-900">{{ bs(p.haber_basico_bs) }}</div>
          <div class="text-xs text-slate-500">NUA/CUA {{ p.nua_cua || '—' }} · CNS {{ p.nro_asegurado_cns || '—' }}</div>
        </div>
      </section>

      <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <!-- Vacaciones -->
        <section class="rounded-lg bg-white p-4 shadow-sm">
          <h2 class="font-semibold text-marca-900">Vacaciones</h2>
          <div class="mt-2 grid grid-cols-3 gap-2 text-center">
            <div class="rounded bg-slate-50 p-2"><div class="text-xl font-bold text-marca-900">{{ d.vacaciones.ganadas }}</div><div class="text-xs text-slate-500">ganadas</div></div>
            <div class="rounded bg-slate-50 p-2"><div class="text-xl font-bold text-marca-900">{{ d.vacaciones.gozadas }}</div><div class="text-xs text-slate-500">gozadas</div></div>
            <div class="rounded bg-emerald-50 p-2"><div class="text-xl font-bold text-emerald-700">{{ d.vacaciones.saldo }}</div><div class="text-xs text-emerald-800">saldo (días hábiles)</div></div>
          </div>
          <p v-if="d.vacaciones.vencidas > 0" class="mt-2 text-xs text-amber-700">{{ d.vacaciones.vencidas }} día(s) ya prescribieron: solo se acumulan las últimas 2 gestiones.</p>
          <p v-if="d.vacaciones.proximo_aniversario && !retirado" class="mt-2 text-xs text-slate-500">El {{ fecha(d.vacaciones.proximo_aniversario) }} suma {{ d.vacaciones.dias_por_anio }} días más.</p>
          <h3 class="mt-4 text-xs font-semibold uppercase text-slate-500">Vacaciones, permisos y licencias</h3>
          <ul class="mt-1 divide-y divide-slate-100 text-sm">
            <li v-if="!d.ausencias.length" class="py-2 text-slate-400">Sin registros.</li>
            <li v-for="a in d.ausencias" :key="a.id" class="flex justify-between gap-2 py-1.5">
              <span>{{ etiqueta('tipos_ausencia', a.tipo) }} · {{ fecha(a.fecha_inicio) }}–{{ fecha(a.fecha_fin) }}<span v-if="!a.con_goce" class="text-rose-700"> · sin goce</span></span>
              <span class="whitespace-nowrap text-slate-500">{{ Number(a.dias_habiles) }} d · {{ ESTADO[a.estado_registro] }}</span>
            </li>
          </ul>
          <h3 class="mt-4 text-xs font-semibold uppercase text-slate-500">Asistencia de este mes</h3>
          <p class="mt-1 flex flex-wrap gap-x-4 text-sm text-slate-600">
            <span v-if="!d.asistencia_mes.length" class="text-slate-400">Sin registros.</span>
            <span v-for="a in d.asistencia_mes" :key="a.tipo">{{ etiqueta('tipos_asistencia', a.tipo) }}: <b>{{ a.dias }}</b><template v-if="a.tipo === 'PRESENTE'"> · atrasos {{ a.atraso }} min · extra {{ Number(a.extra) }} h</template></span>
          </p>
        </section>

        <!-- Finiquito -->
        <section v-if="d.finiquito" class="rounded-lg bg-white p-4 shadow-sm">
          <h2 class="font-semibold text-marca-900">{{ retirado ? 'Finiquito' : 'Simular finiquito' }}</h2>
          <div v-if="!retirado" class="mt-2 flex flex-wrap items-end gap-2">
            <label class="text-sm">Fecha de retiro<input v-model="sim.fecha" type="date" class="mt-1 block rounded border-slate-300 text-sm" @change="cargar" /></label>
            <label class="text-sm">Motivo
              <select v-model="sim.motivo" class="mt-1 block rounded border-slate-300 text-sm" @change="cargar">
                <option v-for="o in catalogos.datos.motivos_retiro ?? []" :key="o.codigo" :value="o.codigo">{{ o.etiqueta }}</option>
              </select>
            </label>
          </div>
          <p class="mt-2 text-xs text-slate-500">Sueldo promedio indemnizable: {{ bs(d.finiquito.promedio) }}</p>
          <table class="mt-2 w-full text-sm">
            <tbody class="divide-y divide-slate-100">
              <tr v-if="!d.finiquito.conceptos.length"><td class="py-2 text-slate-400">No corresponden beneficios.</td></tr>
              <tr v-for="c in d.finiquito.conceptos" :key="c.concepto"><td class="py-1.5">{{ c.concepto }}<div class="text-xs text-slate-400">{{ c.detalle }}</div></td><td class="py-1.5 text-right tabular-nums">{{ bs(c.monto) }}</td></tr>
              <tr class="font-bold"><td class="py-2">Total</td><td class="py-2 text-right tabular-nums text-emerald-700">{{ bs(d.finiquito.total) }}</td></tr>
            </tbody>
          </table>
          <div class="mt-3 flex flex-wrap gap-2">
            <button class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50" @click="verFiniquito">{{ retirado ? 'Imprimir finiquito' : 'Ver simulación en PDF' }}</button>
            <button v-if="!retirado && sesion.puede('personal.editar')" :disabled="retirando" class="rounded bg-rose-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-50" @click="retirar">Dar de baja con este finiquito</button>
          </div>
        </section>
      </div>
    </template>
  </div>
</template>
