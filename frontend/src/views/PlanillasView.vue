<script setup>
import { ref, computed, onMounted } from 'vue'
import { planillas, documentosRrhh, leerError } from '@/services'
import { useSesionStore } from '@/stores/sesion'
import { bs } from '@/modulos/comun'

/**
 * Planillas de sueldos y de aguinaldo: RRHH elige el mes, el sistema calcula a todo el personal con los descuentos de
 * ley, RRHH carga anticipos u otros ingresos, revisa, aprueba e imprime la planilla y las boletas de pago.
 */
const sesion = useSesionStore()
const puede = (op) => sesion.puede(`planillas.${op}`)

const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
const ESTADO = { REG: ['Por aprobar', 'bg-amber-100 text-amber-800'], APR: ['Aprobada', 'bg-emerald-100 text-emerald-800'], ANL: ['Anulada', 'bg-slate-200 text-slate-600'] }

const mesPasado = new Date(new Date().getFullYear(), new Date().getMonth() - 1, 1)
const periodo = ref(`${mesPasado.getFullYear()}-${String(mesPasado.getMonth() + 1).padStart(2, '0')}`)
const tipo = ref('SUELDOS')
const lista = ref([])
const actual = ref(null)
const aviso = ref({ tipo: '', texto: '' })
const ocupado = ref(false)
const edicion = ref({}) // detalleId -> { otros_ingresos_bs, anticipos_bs }

const nombrePeriodo = (p) => {
  if (!p) return ''
  const [a, m] = p.periodo.split('-')
  return p.tipo === 'AGUINALDO' ? `Aguinaldo ${a}` : `${MESES[Number(m) - 1]} ${a}`
}
const nombre = (p) => (p ? `${p.apellidos} ${p.nombres}` : '—')
const esSueldos = computed(() => actual.value?.tipo !== 'AGUINALDO')
const editable = computed(() => actual.value?.estado_registro === 'REG' && esSueldos.value && puede('editar'))
const suma = (campo) => (actual.value?.detalles ?? []).reduce((s, f) => s + Number(f[campo] || 0), 0)

function avisar(t, texto) {
  aviso.value = { tipo: t, texto }
}

async function cargarLista() {
  try {
    lista.value = (await planillas.listar({ per_page: 24 })).data
  } catch (e) {
    avisar('error', leerError(e).mensaje)
  }
}

async function abrir(id) {
  try {
    actual.value = await planillas.obtener(id)
    edicion.value = Object.fromEntries(actual.value.detalles.map((f) => [f.id, { otros_ingresos_bs: Number(f.otros_ingresos_bs), anticipos_bs: Number(f.anticipos_bs) }]))
  } catch (e) {
    avisar('error', leerError(e).mensaje)
  }
}

async function generar() {
  ocupado.value = true
  try {
    const r = await planillas.generar(periodo.value, tipo.value)
    avisar('ok', r.message)
    await cargarLista()
    await abrir(r.data.id)
  } catch (e) {
    const err = leerError(e)
    avisar('error', Object.values(err.campos)[0] ?? err.mensaje)
  } finally {
    ocupado.value = false
  }
}

async function guardarFila(f) {
  const e = edicion.value[f.id]
  if (Number(e.otros_ingresos_bs) === Number(f.otros_ingresos_bs) && Number(e.anticipos_bs) === Number(f.anticipos_bs)) return
  try {
    await planillas.ajustarFila(actual.value.id, f.id, { otros_ingresos_bs: Number(e.otros_ingresos_bs) || 0, anticipos_bs: Number(e.anticipos_bs) || 0 })
    await abrir(actual.value.id)
    avisar('ok', `Fila de ${nombre(f.personal)} recalculada.`)
  } catch (err) {
    const x = leerError(err)
    avisar('error', Object.values(x.campos)[0] ?? x.mensaje)
  }
}

async function cambiarEstado(accion) {
  const texto = accion === 'aprobar' ? '¿Aprobar la planilla? Ya no se podrá modificar.' : '¿Anular la planilla? Podrás generarla de nuevo.'
  if (!confirm(texto)) return
  try {
    await planillas[accion](actual.value.id)
    avisar('ok', accion === 'aprobar' ? 'Planilla aprobada.' : 'Planilla anulada.')
    await Promise.all([cargarLista(), abrir(actual.value.id)])
  } catch (e) {
    const err = leerError(e)
    avisar('error', Object.values(err.campos)[0] ?? err.mensaje)
  }
}

const pdf = (fn) => fn(actual.value.id).catch((e) => avisar('error', leerError(e).mensaje))

onMounted(async () => {
  await cargarLista()
  if (lista.value.length) await abrir(lista.value[0].id)
})
</script>

<template>
  <div>
    <h1 class="text-xl font-bold text-marca-900">Planillas de sueldos</h1>
    <p class="text-sm text-slate-500">
      El sistema calcula a todo el personal con su legajo completo: días trabajados (descuenta faltas y permisos sin goce), bono de antigüedad, horas extra,
      aportes al sistema de pensiones (12,71 %), aporte nacional solidario, RC-IVA, atrasos y anticipos. Revisa, aprueba e imprime las boletas.
    </p>

    <p v-if="aviso.texto" class="mt-3 rounded px-3 py-2 text-sm" :class="aviso.tipo === 'error' ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-800'" role="status">{{ aviso.texto }}</p>

    <!-- Generar -->
    <form v-if="puede('crear')" class="mt-4 flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm" @submit.prevent="generar">
      <label class="text-sm">Planilla
        <select v-model="tipo" class="mt-1 block rounded border-slate-300 text-sm">
          <option value="SUELDOS">Sueldos y salarios</option>
          <option value="AGUINALDO">Aguinaldo de Navidad</option>
        </select>
      </label>
      <label class="text-sm">{{ tipo === 'AGUINALDO' ? 'Gestión (cualquier mes del año)' : 'Mes' }}
        <input v-model="periodo" type="month" required class="mt-1 block rounded border-slate-300 text-sm" />
      </label>
      <button :disabled="ocupado" class="rounded bg-marca-900 px-4 py-2 text-sm font-semibold text-white hover:bg-marca-700 disabled:opacity-50">{{ ocupado ? 'Calculando…' : 'Generar / recalcular' }}</button>
      <p class="text-xs text-slate-400">Si la planilla ya existe sin aprobar, se recalcula con la asistencia actual y conserva los anticipos cargados.</p>
    </form>

    <div class="mt-4 grid gap-4 lg:grid-cols-[14rem_1fr]">
      <!-- Historial -->
      <nav class="rounded-lg bg-white p-2 shadow-sm" aria-label="Planillas">
        <p v-if="!lista.length" class="p-3 text-sm text-slate-400">Aún no hay planillas.</p>
        <button v-for="p in lista" :key="p.id" class="flex w-full items-center justify-between gap-2 rounded px-3 py-2 text-left text-sm" :class="actual?.id === p.id ? 'bg-marca-50 font-semibold text-marca-900' : 'text-slate-600 hover:bg-slate-50'" @click="abrir(p.id)">
          <span>{{ nombrePeriodo(p) }}</span>
          <span class="rounded-full px-2 text-[10px]" :class="ESTADO[p.estado_registro]?.[1]">{{ ESTADO[p.estado_registro]?.[0] }}</span>
        </button>
      </nav>

      <!-- Detalle -->
      <section v-if="actual" class="min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2 class="text-lg font-bold text-marca-900">{{ nombrePeriodo(actual) }} <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-medium" :class="ESTADO[actual.estado_registro]?.[1]">{{ ESTADO[actual.estado_registro]?.[0] }}</span></h2>
          <div class="flex flex-wrap gap-2">
            <button class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50" @click="pdf(documentosRrhh.planilla)">Planilla PDF</button>
            <button class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50" @click="pdf(documentosRrhh.boletas)">Boletas de pago</button>
            <button v-if="actual.estado_registro === 'REG' && puede('aprobar')" class="rounded bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-emerald-700" @click="cambiarEstado('aprobar')">Aprobar</button>
            <button v-if="actual.estado_registro !== 'ANL' && puede('anular')" class="rounded px-3 py-1.5 text-sm text-rose-700 hover:bg-rose-50" @click="cambiarEstado('anular')">Anular</button>
          </div>
        </div>

        <div class="mt-3 grid grid-cols-2 gap-3 md:grid-cols-4">
          <div class="rounded-lg bg-white p-3 shadow-sm"><div class="text-xs uppercase text-slate-400">Total ganado</div><div class="text-lg font-bold tabular-nums text-marca-900">{{ bs(actual.total_haberes_bs) }}</div></div>
          <div class="rounded-lg bg-white p-3 shadow-sm"><div class="text-xs uppercase text-slate-400">Descuentos</div><div class="text-lg font-bold tabular-nums text-rose-700">{{ bs(actual.total_descuentos_bs) }}</div></div>
          <div class="rounded-lg bg-emerald-600 p-3 text-white shadow-sm"><div class="text-xs uppercase text-emerald-100">Líquido a pagar</div><div class="text-lg font-bold tabular-nums">{{ bs(actual.total_liquido_bs) }}</div></div>
          <div class="rounded-lg bg-white p-3 shadow-sm"><div class="text-xs uppercase text-slate-400">Aportes patronales</div><div class="text-lg font-bold tabular-nums text-marca-900">{{ bs(actual.total_patronal_bs) }}</div><div class="text-[11px] text-slate-400">Costo total: {{ bs(Number(actual.total_haberes_bs) + Number(actual.total_patronal_bs)) }}</div></div>
        </div>

        <div class="mt-3 overflow-x-auto rounded-lg bg-white shadow-sm">
          <table class="min-w-full text-right text-xs">
            <thead class="bg-slate-50 uppercase text-slate-500">
              <tr>
                <th class="px-3 py-2 text-left">Trabajador</th><th class="px-2 py-2">Días</th><th class="px-2 py-2">Haber básico</th>
                <template v-if="esSueldos"><th class="px-2 py-2">Bono antig.</th><th class="px-2 py-2">Horas extra</th><th class="px-2 py-2">Otros ingresos</th></template>
                <th class="px-2 py-2">{{ esSueldos ? 'Total ganado' : 'Aguinaldo' }}</th>
                <template v-if="esSueldos"><th class="px-2 py-2">AFP</th><th class="px-2 py-2">Solidario</th><th class="px-2 py-2">RC-IVA</th><th class="px-2 py-2">Atrasos</th><th class="px-2 py-2">Anticipos</th></template>
                <th class="px-3 py-2">Líquido</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 tabular-nums">
              <tr v-for="f in actual.detalles" :key="f.id">
                <td class="px-3 py-2 text-left"><div class="font-medium text-marca-900">{{ nombre(f.personal) }}</div><div class="text-slate-400">{{ f.personal?.cargo?.nombre }}</div></td>
                <td class="px-2 py-2">{{ f.dias_trabajados }}</td>
                <td class="px-2 py-2">{{ bs(f.haber_basico_bs) }}</td>
                <template v-if="esSueldos">
                  <td class="px-2 py-2">{{ bs(f.bono_antiguedad_bs) }}</td>
                  <td class="px-2 py-2">{{ bs(f.horas_extra_bs) }}</td>
                  <td class="px-2 py-2">
                    <input v-if="editable" v-model.number="edicion[f.id].otros_ingresos_bs" type="number" min="0" step="0.01" class="w-24 rounded border-slate-300 py-1 text-right text-xs" :aria-label="`Otros ingresos de ${nombre(f.personal)}`" @change="guardarFila(f)" />
                    <span v-else>{{ bs(f.otros_ingresos_bs) }}</span>
                  </td>
                </template>
                <td class="px-2 py-2 font-semibold">{{ bs(f.total_ganado_bs || f.haber_basico_bs) }}</td>
                <template v-if="esSueldos">
                  <td class="px-2 py-2 text-rose-700">{{ bs(f.afp_bs) }}</td>
                  <td class="px-2 py-2 text-rose-700">{{ bs(f.aporte_solidario_bs) }}</td>
                  <td class="px-2 py-2 text-rose-700">{{ bs(f.rc_iva_bs) }}</td>
                  <td class="px-2 py-2 text-rose-700">{{ bs(f.faltas_atrasos_bs) }}</td>
                  <td class="px-2 py-2">
                    <input v-if="editable" v-model.number="edicion[f.id].anticipos_bs" type="number" min="0" step="0.01" class="w-24 rounded border-slate-300 py-1 text-right text-xs" :aria-label="`Anticipo de ${nombre(f.personal)}`" @change="guardarFila(f)" />
                    <span v-else class="text-rose-700">{{ bs(f.anticipos_bs) }}</span>
                  </td>
                </template>
                <td class="px-3 py-2 font-bold text-emerald-700">{{ bs(f.liquido_bs) }}</td>
              </tr>
              <tr class="bg-slate-50 font-semibold">
                <td class="px-3 py-2 text-left" colspan="2">Totales ({{ actual.detalles.length }})</td>
                <td class="px-2 py-2">{{ bs(suma('haber_basico_bs')) }}</td>
                <template v-if="esSueldos"><td class="px-2 py-2">{{ bs(suma('bono_antiguedad_bs')) }}</td><td class="px-2 py-2">{{ bs(suma('horas_extra_bs')) }}</td><td class="px-2 py-2">{{ bs(suma('otros_ingresos_bs')) }}</td></template>
                <td class="px-2 py-2">{{ bs(actual.total_haberes_bs) }}</td>
                <template v-if="esSueldos"><td class="px-2 py-2">{{ bs(suma('afp_bs')) }}</td><td class="px-2 py-2">{{ bs(suma('aporte_solidario_bs')) }}</td><td class="px-2 py-2">{{ bs(suma('rc_iva_bs')) }}</td><td class="px-2 py-2">{{ bs(suma('faltas_atrasos_bs')) }}</td><td class="px-2 py-2">{{ bs(suma('anticipos_bs')) }}</td></template>
                <td class="px-3 py-2 text-emerald-700">{{ bs(actual.total_liquido_bs) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-if="editable" class="mt-2 text-xs text-slate-500">Escribe los anticipos u otros ingresos (bonos, comisiones) y la fila se recalcula al salir del campo.</p>
      </section>
    </div>
  </div>
</template>
