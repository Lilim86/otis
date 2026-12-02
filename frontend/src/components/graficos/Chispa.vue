<script setup>
import { computed } from 'vue'

/** Mini línea de tendencia para las tarjetas (sin ejes). */
const props = defineProps({ valores: { type: Array, required: true }, color: { type: String, default: '#c4952a' } })
const puntos = computed(() => {
  const v = props.valores.length ? props.valores : [0]
  const max = Math.max(...v, 1)
  const paso = 100 / Math.max(v.length - 1, 1)
  return v.map((n, i) => [i * paso, 28 - (n / max) * 24])
})
const linea = computed(() => puntos.value.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`).join(''))
const area = computed(() => `${linea.value}L100,30L0,30Z`)
const ultimo = computed(() => puntos.value.at(-1))
</script>

<template>
  <svg viewBox="-2 0 104 30" preserveAspectRatio="none" class="h-8 w-full overflow-visible" aria-hidden="true">
    <path :d="area" :fill="color" opacity="0.14" />
    <path :d="linea" fill="none" :stroke="color" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round" />
    <circle :cx="ultimo[0]" :cy="ultimo[1]" r="2.5" :fill="color" />
  </svg>
</template>
