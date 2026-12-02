<script setup>
import { computed, ref } from 'vue'
import { mesCorto } from './paleta'

/**
 * Barras por mes (agrupadas o apiladas), en SVG, sin librerías.
 * datos: [{ mes, ...valores }] · series: [{ clave, nombre, color }]
 */
const props = defineProps({
  datos: { type: Array, required: true },
  series: { type: Array, required: true },
  apilado: { type: Boolean, default: false },
  formato: { type: Function, default: (n) => String(n) },
  formatoEje: { type: Function, default: null },
  etiquetaX: { type: Function, default: mesCorto },
  alto: { type: Number, default: 220 },
  resaltar: { type: String, default: '' }, // valor de x que se marca (p. ej. el mes actual)
})

const ANCHO = 640
const M = { arriba: 12, abajo: 26, izq: 44, der: 8 }
const alto = computed(() => props.alto)
const areaAlto = computed(() => alto.value - M.arriba - M.abajo)
const paso = computed(() => (ANCHO - M.izq - M.der) / Math.max(props.datos.length, 1))

const maximo = computed(() => {
  const valores = props.datos.map((d) => (props.apilado ? props.series.reduce((s, x) => s + (d[x.clave] ?? 0), 0) : Math.max(...props.series.map((x) => d[x.clave] ?? 0))))
  const max = Math.max(...valores, 0)
  if (!max) return 1
  const mag = 10 ** Math.floor(Math.log10(max))
  return Math.ceil(max / mag) * mag
})
const y = (v) => M.arriba + areaAlto.value - (v / maximo.value) * areaAlto.value
const lineas = computed(() => [0, 0.25, 0.5, 0.75, 1].map((f) => ({ v: maximo.value * f, y: y(maximo.value * f) })))

// Barra con las puntas de datos redondeadas (4px) y la base recta.
function barra(x, y0, y1, w) {
  const h = y0 - y1
  if (h <= 0.5) return ''
  const r = Math.min(4, w / 2, h)
  return `M${x},${y0}V${y1 + r}Q${x},${y1} ${x + r},${y1}H${x + w - r}Q${x + w},${y1} ${x + w},${y1 + r}V${y0}Z`
}

const marcas = computed(() =>
  props.datos.flatMap((d, i) => {
    const x0 = M.izq + i * paso.value
    if (props.apilado) {
      const w = Math.min(paso.value * 0.56, 34)
      let acum = 0
      return props.series.map((s, k) => {
        const v = d[s.clave] ?? 0
        const base = y(acum)
        acum += v
        const tope = k === props.series.length - 1 || props.series.slice(k + 1).every((o) => !(d[o.clave] > 0))
        const yt = y(acum) + (v > 0 && !tope ? 2 : 0) // 2px de separación entre segmentos
        return { key: `${i}-${s.clave}`, d: tope ? barra(x0 + (paso.value - w) / 2, base, yt, w) : `M${x0 + (paso.value - w) / 2},${base}V${yt}h${w}V${base}Z`, color: s.color, i }
      })
    }
    const n = props.series.length
    const w = Math.min((paso.value * 0.7) / n - 2, 22)
    const total = n * w + (n - 1) * 2
    return props.series.map((s, k) => {
      const x = x0 + (paso.value - total) / 2 + k * (w + 2)
      return { key: `${i}-${s.clave}`, d: barra(x, y(0), y(d[s.clave] ?? 0), w), color: s.color, i }
    })
  }),
)

const activo = ref(-1)
const tip = computed(() => (activo.value < 0 ? null : props.datos[activo.value]))
const tipX = computed(() => ((M.izq + (activo.value + 0.5) * paso.value) / ANCHO) * 100)
const eje = (v) => (props.formatoEje ?? props.formato)(v)
</script>

<template>
  <div class="relative">
    <div v-if="series.length > 1" class="mb-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
      <span v-for="s in series" :key="s.clave" class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm" :style="{ background: s.color }" />{{ s.nombre }}</span>
    </div>
    <svg :viewBox="`0 0 ${ANCHO} ${alto}`" class="w-full" role="img" :aria-label="series.map((s) => s.nombre).join(', ')" @mouseleave="activo = -1">
      <g class="text-[10px]">
        <g v-for="l in lineas" :key="l.v">
          <line :x1="M.izq" :x2="ANCHO - M.der" :y1="l.y" :y2="l.y" stroke="currentColor" class="text-white/[0.07]" />
          <text :x="M.izq - 6" :y="l.y + 3" text-anchor="end" class="fill-slate-400">{{ eje(l.v) }}</text>
        </g>
        <text v-for="(d, i) in datos" :key="i" :x="M.izq + (i + 0.5) * paso" :y="alto - 8" text-anchor="middle" :class="d.mes === resaltar ? 'fill-oro-300 font-semibold' : 'fill-slate-400'">{{ etiquetaX(d.mes ?? d.x) }}</text>
      </g>
      <rect v-if="activo >= 0" :x="M.izq + activo * paso" :y="M.arriba" :width="paso" :height="areaAlto" class="fill-white/[0.04]" />
      <path v-for="m in marcas" :key="m.key" :d="m.d" :fill="m.color" :opacity="activo < 0 || activo === m.i ? 1 : 0.45" class="transition-opacity" />
      <!-- Zonas de hover más grandes que las barras -->
      <rect v-for="(d, i) in datos" :key="`h${i}`" :x="M.izq + i * paso" :y="M.arriba" :width="paso" :height="areaAlto + M.abajo" fill="transparent" @mouseenter="activo = i" @focus="activo = i" />
    </svg>
    <div
      v-if="tip"
      class="pointer-events-none absolute top-6 z-10 min-w-36 -translate-x-1/2 rounded-lg border border-white/10 bg-noche-3/95 px-3 py-2 text-xs shadow-xl backdrop-blur"
      :style="{ left: `${Math.min(Math.max(tipX, 14), 86)}%` }"
    >
      <p class="mb-1 font-semibold text-white">{{ etiquetaX(tip.mes ?? tip.x) }}</p>
      <p v-for="s in series" :key="s.clave" class="flex items-center justify-between gap-3 text-slate-600">
        <span class="flex items-center gap-1.5"><span class="size-2 rounded-sm" :style="{ background: s.color }" />{{ s.nombre }}</span>
        <span class="font-medium text-white tabular-nums">{{ formato(tip[s.clave] ?? 0) }}</span>
      </p>
    </div>
  </div>
</template>
