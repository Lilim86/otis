<script setup>
import { RouterLink } from 'vue-router'
import Icono from './Icono.vue'
import CifraAnimada from './graficos/CifraAnimada.vue'
import Chispa from './graficos/Chispa.vue'

// Tarjeta de indicador: ícono, cifra animada, detalle y (opcional) tendencia. Si trae `a`, toda la tarjeta es un enlace.
defineProps({
  titulo: String, valor: Number, icono: { type: String, default: 'grafico' }, detalle: String,
  formato: Function, tendencia: Array, tono: { type: String, default: 'oro' }, a: [Object, String],
})
const TONOS = {
  oro: 'from-oro-400/25 text-oro-200', azul: 'from-marca-400/30 text-marca-200', verde: 'from-emerald-400/20 text-emerald-300',
  ambar: 'from-amber-400/25 text-amber-300', rojo: 'from-rose-500/25 text-rose-300',
}
</script>

<template>
  <component
    :is="a ? RouterLink : 'div'" :to="a"
    class="group relative overflow-hidden rounded-2xl border border-white/[0.07] bg-white p-4 shadow-sm transition duration-200"
    :class="a ? 'hover:-translate-y-0.5 hover:border-oro-300/40 hover:shadow-lg' : ''"
  >
    <div class="flex items-start justify-between gap-3">
      <div class="min-w-0">
        <p class="text-[13px] text-slate-500">{{ titulo }}</p>
        <p class="mt-1 font-titulo text-[28px] font-bold leading-none text-marca-900"><CifraAnimada :valor="valor ?? 0" v-bind="formato ? { formato } : {}" /></p>
        <p v-if="detalle" class="mt-1.5 truncate text-xs text-slate-500">{{ detalle }}</p>
      </div>
      <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-gradient-to-br to-transparent" :class="TONOS[tono]"><Icono :nombre="icono" class="size-5" /></span>
    </div>
    <Chispa v-if="tendencia?.length" :valores="tendencia" class="mt-3" />
    <span v-if="a" class="absolute bottom-3 right-4 text-xs text-oro-300 opacity-0 transition group-hover:opacity-100">Ver →</span>
  </component>
</template>
