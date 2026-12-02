<script setup>
import { empresa } from '@/empresa'
import { ref, computed, watch } from 'vue'
import { RouterLink, RouterView, useRouter, useRoute } from 'vue-router'
import { useSesionStore } from '@/stores/sesion'
import { menu } from '@/modulos'
import NotificacionesPedidos from '@/components/NotificacionesPedidos.vue'

const sesion = useSesionStore()
const router = useRouter()
const route = useRoute()
const menuAbierto = ref(false)

// Cada persona ve solo los módulos y pantallas que su rol puede consultar.
const menuVisible = computed(() =>
  menu
    .map((g) => ({
      ...g,
      items: g.items.filter((m) => sesion.puede(`${m.clave}.ver`)),
      enlaces: (g.enlaces ?? []).filter((e) => (e.soloTecnico ? sesion.usuario?.es_tecnico : sesion.puede(e.permiso))),
    }))
    .filter((g) => g.items.length || g.enlaces.length),
)

// Los grupos se despliegan solos: se abre el que contiene la pantalla actual (p. ej. "Técnico" al entrar a Mi ruta).
const abiertos = ref(new Set())
const grupoActual = computed(() =>
  menuVisible.value.find((g) => g.items.some((m) => route.name === 'modulo' && route.params.clave === m.clave) || g.enlaces.some((e) => e.ruta === route.name))?.grupo,
)
watch(grupoActual, (g) => g && abiertos.value.add(g), { immediate: true })
const alternar = (g) => (abiertos.value.has(g) ? abiertos.value.delete(g) : abiertos.value.add(g))
const iniciales = computed(() => (sesion.usuario?.name || sesion.usuario?.username || '?').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase())
const rol = computed(() => (sesion.usuario?.es_super_admin ? 'Super Administrador' : sesion.usuario?.roles?.join(', ') || 'Sin rol'))

async function salir() {
  await sesion.salir()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="tema-oscuro min-h-screen lg:flex">
    <!-- Barra superior en celular: los técnicos usan el sistema en campo -->
    <header class="sticky top-0 z-20 flex items-center justify-between border-b border-white/10 bg-noche/80 px-4 py-3 backdrop-blur-md lg:hidden">
      <RouterLink :to="{ name: 'dashboard' }" class="flex items-center gap-2">
        <span class="grid size-8 place-items-center rounded-lg bg-gradient-to-br from-oro-300 to-oro-600 font-titulo text-[11px] font-extrabold text-noche">CGI</span>
        <span class="font-titulo text-sm font-bold text-white">{{ empresa.nombre }}</span>
      </RouterLink>
      <div class="flex items-center gap-1 text-white">
        <NotificacionesPedidos v-if="sesion.puede('pedidos-catalogo.ver')" />
        <button class="rounded-lg p-2 hover:bg-white/10" aria-label="Abrir menú" :aria-expanded="menuAbierto" @click="menuAbierto = !menuAbierto">☰</button>
      </div>
    </header>

    <aside
      class="w-full shrink-0 border-r border-white/10 bg-noche-2/80 backdrop-blur-xl lg:sticky lg:top-0 lg:block lg:h-screen lg:w-68 lg:overflow-y-auto"
      :class="menuAbierto ? 'block' : 'hidden'"
    >
      <RouterLink :to="{ name: 'inicio' }" class="hidden items-center gap-3 border-b border-white/10 px-5 py-5 lg:flex" title="Ver la portada">
        <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-oro-300 to-oro-600 font-titulo text-sm font-extrabold text-noche shadow-lg shadow-oro-500/20">CGI</span>
        <span class="leading-tight"><span class="block font-titulo font-bold text-white">{{ empresa.nombre }}</span><span class="block text-[10px] uppercase tracking-[0.3em] text-white/40">Sistema de gestión</span></span>
      </RouterLink>

      <nav class="space-y-1 px-3 py-5 text-sm" aria-label="Menú del sistema">
        <RouterLink :to="{ name: 'dashboard' }" class="relative block rounded-lg px-3 py-2 text-white/65 transition hover:bg-white/5 hover:text-white" exact-active-class="!bg-gradient-to-r !from-oro-400/20 !to-transparent !text-oro-100 before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full before:bg-oro-300" @click="menuAbierto = false">Inicio</RouterLink>
        <RouterLink :to="{ name: 'reportes' }" class="relative block rounded-lg px-3 py-2 text-white/65 transition hover:bg-white/5 hover:text-white" active-class="!bg-gradient-to-r !from-oro-400/20 !to-transparent !text-oro-100 before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full before:bg-oro-300" @click="menuAbierto = false">Reportes</RouterLink>

        <div v-for="grupo in menuVisible" :key="grupo.grupo" class="pt-3">
          <button
            class="flex w-full items-center justify-between rounded-lg px-3 pb-1.5 pt-1 text-left text-[11px] font-semibold uppercase tracking-[0.22em] text-oro-300/70 hover:text-oro-200"
            :aria-expanded="abiertos.has(grupo.grupo)"
            @click="alternar(grupo.grupo)"
          >
            {{ grupo.grupo }}
            <span class="text-base transition-transform" :class="abiertos.has(grupo.grupo) ? 'rotate-90' : ''">›</span>
          </button>
          <div v-show="abiertos.has(grupo.grupo)" class="space-y-0.5">
            <RouterLink v-for="enlace in grupo.enlaces" :key="enlace.ruta" :to="{ name: enlace.ruta }" class="relative block rounded-lg px-3 py-2 text-white/65 transition hover:bg-white/5 hover:text-white" active-class="!bg-gradient-to-r !from-oro-400/20 !to-transparent !text-oro-100 before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full before:bg-oro-300" @click="menuAbierto = false">
              {{ enlace.titulo }}
            </RouterLink>
            <RouterLink v-for="modulo in grupo.items" :key="modulo.clave" :to="{ name: 'modulo', params: { clave: modulo.clave } }" class="relative block rounded-lg px-3 py-2 text-white/65 transition hover:bg-white/5 hover:text-white" active-class="!bg-gradient-to-r !from-oro-400/20 !to-transparent !text-oro-100 before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full before:bg-oro-300" @click="menuAbierto = false">
              {{ modulo.titulo }}
            </RouterLink>
          </div>
        </div>
      </nav>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
      <header class="sticky top-0 z-10 hidden items-center justify-end gap-4 border-b border-white/10 bg-noche/60 px-6 py-3 backdrop-blur-md lg:flex">
        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-transparent via-oro-400/50 to-transparent" />
        <NotificacionesPedidos v-if="sesion.puede('pedidos-catalogo.ver')" class="text-white" />
        <div class="flex items-center gap-3">
          <div class="text-right leading-tight">
            <div class="text-sm font-semibold text-white">{{ sesion.usuario?.name || sesion.usuario?.username }}</div>
            <div class="text-xs text-white/50">{{ rol }}</div>
          </div>
          <span class="grid size-9 place-items-center rounded-full bg-gradient-to-br from-marca-500 to-marca-800 text-xs font-bold text-oro-100 ring-1 ring-white/15" aria-hidden="true">{{ iniciales }}</span>
        </div>
        <button class="rounded-full border border-white/15 px-4 py-1.5 text-sm text-white/80 transition hover:border-white/40 hover:bg-white/5 hover:text-white" @click="salir">Salir</button>
      </header>

      <main class="flex-1 p-4 lg:p-8">
        <RouterView />
      </main>

      <footer class="flex items-center justify-between border-t border-white/10 px-4 py-3 text-xs text-white/50 lg:hidden">
        <span>{{ sesion.usuario?.name }}</span>
        <button class="underline" @click="salir">Salir</button>
      </footer>
    </div>
  </div>
</template>
