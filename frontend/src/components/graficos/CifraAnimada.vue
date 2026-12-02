<script setup>
import { ref, watch, onMounted } from 'vue'

/** Número que sube de 0 a su valor al aparecer (y al cambiar). */
const props = defineProps({ valor: { type: Number, default: 0 }, formato: { type: Function, default: (n) => new Intl.NumberFormat('es-BO').format(Math.round(n)) } })
const mostrado = ref(0)
let cuadro = 0
function animar(desde, hasta) {
  cancelAnimationFrame(cuadro)
  if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return (mostrado.value = hasta)
  const inicio = performance.now()
  const paso = (t) => {
    const f = Math.min((t - inicio) / 700, 1)
    mostrado.value = desde + (hasta - desde) * (1 - (1 - f) ** 3)
    if (f < 1) cuadro = requestAnimationFrame(paso)
  }
  cuadro = requestAnimationFrame(paso)
}
onMounted(() => animar(0, props.valor ?? 0))
watch(() => props.valor, (n, a) => animar(a ?? 0, n ?? 0))
</script>

<template><span class="tabular-nums">{{ formato(mostrado) }}</span></template>
