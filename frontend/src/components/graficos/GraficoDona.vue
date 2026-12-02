<script setup>
import { computed, ref } from 'vue'
import { plegar } from './paleta'

/** Dona con leyenda: items [{ etiqueta, n, valor? }]. Al hacer clic en una parte se emite «elegir» (filtro rápido). */
const props = defineProps({
  items: { type: Array, required: true },
  formato: { type: Function, default: (n) => String(n) },
  titulo: { type: String, default: 'Total' },
  clicable: { type: Boolean, default: false },
})
const emit = defineEmits(['elegir'])

const partes = computed(() => plegar(props.items.filter((x) => x.n > 0)))
const total = computed(() => partes.value.reduce((s, p) => s + p.n, 0))
const R = 52
const C = 2 * Math.PI * R
const arcos = computed(() => {
  let acum = 0
  const hueco = partes.value.length > 1 ? 2 : 0 // 2px de separación entre partes
  return partes.value.map((p) => {
    const largo = (p.n / total.value) * C
    const arco = { ...p, largo: Math.max(largo - hueco, 0.5), desde: acum }
    acum += largo
    return arco
  })
})
const activo = ref(null)
const centro = computed(() => (activo.value ? partes.value.find((p) => p.etiqueta === activo.value) : null))
const pct = (n) => (total.value ? Math.round((n / total.value) * 100) : 0)
</script>

<template>
  <div class="flex flex-wrap items-center gap-5">
    <svg viewBox="0 0 140 140" class="size-36 shrink-0 -rotate-90" role="img" :aria-label="titulo">
      <circle cx="70" cy="70" :r="R" fill="none" stroke="currentColor" stroke-width="16" class="text-white/[0.06]" />
      <circle
        v-for="a in arcos" :key="a.etiqueta" cx="70" cy="70" :r="R" fill="none" :stroke="a.color" stroke-linecap="butt"
        :stroke-width="activo === a.etiqueta ? 20 : 16" :stroke-dasharray="`${a.largo} ${C}`" :stroke-dashoffset="-a.desde"
        :opacity="!activo || activo === a.etiqueta ? 1 : 0.4" class="cursor-pointer transition-all"
        @mouseenter="activo = a.etiqueta" @mouseleave="activo = null" @click="clicable && emit('elegir', a)"
      />
      <g class="rotate-90" style="transform-origin: 70px 70px">
        <text x="70" y="68" text-anchor="middle" class="fill-white text-[18px] font-bold">{{ centro ? formato(centro.n) : formato(total) }}</text>
        <text x="70" y="84" text-anchor="middle" class="fill-slate-400 text-[9px]">{{ centro ? `${pct(centro.n)} %` : titulo }}</text>
      </g>
    </svg>
    <ul class="min-w-40 flex-1 space-y-1 text-sm">
      <li v-if="!partes.length" class="text-slate-400">Sin datos.</li>
      <li
        v-for="p in partes" :key="p.etiqueta"
        class="flex items-center justify-between gap-3 rounded-md px-2 py-1 transition"
        :class="[activo === p.etiqueta ? 'bg-white/5' : '', clicable ? 'cursor-pointer hover:bg-white/5' : '']"
        @mouseenter="activo = p.etiqueta" @mouseleave="activo = null" @click="clicable && emit('elegir', p)"
      >
        <span class="flex min-w-0 items-center gap-2"><span class="size-2.5 shrink-0 rounded-sm" :style="{ background: p.color }" /><span class="truncate text-slate-700">{{ p.etiqueta }}</span></span>
        <span class="whitespace-nowrap tabular-nums text-slate-500"><b class="font-semibold text-slate-800">{{ formato(p.n) }}</b> · {{ pct(p.n) }} %</span>
      </li>
    </ul>
  </div>
</template>
