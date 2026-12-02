<script setup>
import { empresa } from '@/empresa'
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { RouterLink, RouterView, useRouter, useRoute } from 'vue-router'
import { useSesionStore } from '@/stores/sesion'
import { menu } from '@/modulos'
import NotificacionesPedidos from '@/components/NotificacionesPedidos.vue'
import Icono from '@/components/Icono.vue'

const ICONOS = { Comercial: 'comercial', Técnico: 'tecnico', Almacenes: 'almacenes', Financiero: 'financiero', 'Recursos humanos': 'rrhh', Secretaría: 'secretaria', Planificación: 'planificacion', Seguridad: 'seguridad' }

const sesion = useSesionStore()
const router = useRouter()
const route = useRoute()
const menuAbierto = ref(false)
const campo = computed(() => !!sesion.usuario?.es_tecnico_campo)
const inicio = computed(() => ({ name: campo.value ? 'tecnico-ruta' : 'dashboard' }))

// Cada persona ve solo los módulos y pantallas que su rol puede consultar.
const menuVisible = computed(() =>
  menu
    .map((g) => ({
      ...g,
      items: g.items.filter((m) => sesion.puede(`${m.clave}.ver`)),
      // El técnico de campo no ve las pantallas de despacho ni el cronograma de todos (la API también se lo niega).
      enlaces: (g.enlaces ?? []).filter((e) => (e.soloTecnico ? sesion.usuario?.es_tecnico : sesion.puede(e.permiso)) && !(e.noCampo && campo.value)),
    }))
    .filter((g) => g.items.length || g.enlaces.length),
)

// Buscador del menú (Ctrl+K o /): filtra pantallas por nombre y abre los grupos que coinciden.
const busqueda = ref('')
const buscador = ref(null)
const sinTildes = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
const menuFiltrado = computed(() => {
  const q = sinTildes(busqueda.value.trim())
  if (!q) return menuVisible.value
  return menuVisible.value
    .map((g) => ({ ...g, items: g.items.filter((m) => sinTildes(m.titulo).includes(q) || sinTildes(g.grupo).includes(q)), enlaces: g.enlaces.filter((e) => sinTildes(e.titulo).includes(q) || sinTildes(g.grupo).includes(q)) }))
    .filter((g) => g.items.length || g.enlaces.length)
})
const coincidencias = computed(() => menuFiltrado.value.flatMap((g) => [...g.enlaces.map((e) => ({ name: e.ruta })), ...g.items.map((m) => ({ name: 'modulo', params: { clave: m.clave } }))]))
function irPrimera() {
  const destino = coincidencias.value[0]
  if (!destino) return
  router.push(destino)
  busqueda.value = ''
  menuAbierto.value = false
  buscador.value?.blur()
}
function atajo(e) {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
    e.preventDefault()
    menuAbierto.value = true
    buscador.value?.focus()
  }
}
onMounted(() => window.addEventListener('keydown', atajo))
onBeforeUnmount(() => window.removeEventListener('keydown', atajo))

// Dónde estoy: «Grupo / Pantalla» en la barra superior.
const migas = computed(() => {
  for (const g of menuVisible.value) {
    const m = g.items.find((x) => route.name === 'modulo' && route.params.clave === x.clave) ?? g.enlaces.find((x) => x.ruta === route.name)
    if (m) return [g.grupo, m.titulo]
  }
  return [route.name === 'reportes' ? 'Reportes' : 'Inicio']
})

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
      <RouterLink :to="inicio" class="flex items-center gap-2">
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

      <div class="px-3 pt-4">
        <div class="relative">
          <Icono nombre="buscar" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-white/35" />
          <input
            ref="buscador" v-model="busqueda" type="search" placeholder="Buscar pantalla…" aria-label="Buscar en el menú"
            class="w-full rounded-lg border border-white/10 !bg-white/[0.04] py-2 pl-9 pr-12 text-sm text-white placeholder:text-white/35 focus:border-oro-300/50 focus:outline-none"
            @keydown.enter.prevent="irPrimera" @keydown.esc="busqueda = ''"
          />
          <kbd class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 rounded border border-white/15 px-1.5 text-[10px] text-white/40">Ctrl K</kbd>
        </div>
      </div>
      <nav class="space-y-1 px-3 py-4 text-sm" aria-label="Menú del sistema">
        <RouterLink v-if="!campo" :to="{ name: 'dashboard' }" class="relative flex items-center gap-3 rounded-lg px-3 py-2 text-white/65 transition hover:bg-white/5 hover:text-white" exact-active-class="!bg-gradient-to-r !from-oro-400/20 !to-transparent !text-oro-100 before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full before:bg-oro-300" @click="menuAbierto = false"><Icono nombre="inicio" class="size-[18px] opacity-80" />Inicio</RouterLink>
        <RouterLink v-if="!campo" :to="{ name: 'reportes' }" class="relative flex items-center gap-3 rounded-lg px-3 py-2 text-white/65 transition hover:bg-white/5 hover:text-white" active-class="!bg-gradient-to-r !from-oro-400/20 !to-transparent !text-oro-100 before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full before:bg-oro-300" @click="menuAbierto = false"><Icono nombre="reportes" class="size-[18px] opacity-80" />Reportes</RouterLink>

        <p v-if="busqueda && !menuFiltrado.length" class="px-3 py-4 text-xs text-white/40">Ninguna pantalla se llama así.</p>
        <div v-for="grupo in menuFiltrado" :key="grupo.grupo" class="pt-2">
          <button
            class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-[13px] font-medium transition hover:bg-white/5"
            :class="grupo.grupo === grupoActual ? 'text-oro-200' : 'text-white/75 hover:text-white'"
            :aria-expanded="abiertos.has(grupo.grupo) || !!busqueda"
            @click="alternar(grupo.grupo)"
          >
            <Icono :nombre="ICONOS[grupo.grupo] ?? 'caja'" class="size-[18px] opacity-80" />
            <span class="flex-1">{{ grupo.grupo }}</span>
            <span class="rounded-full bg-white/[0.06] px-1.5 text-[10px] text-white/40">{{ grupo.items.length + grupo.enlaces.length }}</span>
            <span class="text-base text-white/40 transition-transform" :class="abiertos.has(grupo.grupo) || busqueda ? 'rotate-90' : ''">›</span>
          </button>
          <div v-show="abiertos.has(grupo.grupo) || busqueda" class="ml-[21px] space-y-0.5 border-l border-white/10 pl-3">
            <RouterLink v-for="enlace in grupo.enlaces" :key="enlace.ruta" :to="{ name: enlace.ruta }" class="relative block rounded-lg px-3 py-1.5 text-[13px] text-white/55 transition hover:bg-white/5 hover:text-white" active-class="!bg-gradient-to-r !from-oro-400/20 !to-transparent !text-oro-100 before:absolute before:inset-y-1.5 before:-left-[13px] before:w-0.5 before:rounded-full before:bg-oro-300" @click="menuAbierto = false; busqueda = ''">
              {{ enlace.titulo }}
            </RouterLink>
            <RouterLink v-for="modulo in grupo.items" :key="modulo.clave" :to="{ name: 'modulo', params: { clave: modulo.clave } }" class="relative block rounded-lg px-3 py-1.5 text-[13px] text-white/55 transition hover:bg-white/5 hover:text-white" active-class="!bg-gradient-to-r !from-oro-400/20 !to-transparent !text-oro-100 before:absolute before:inset-y-1.5 before:-left-[13px] before:w-0.5 before:rounded-full before:bg-oro-300" @click="menuAbierto = false; busqueda = ''">
              {{ modulo.titulo }}
            </RouterLink>
          </div>
        </div>
      </nav>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
      <header class="sticky top-0 z-10 hidden items-center justify-end gap-4 border-b border-white/10 bg-noche/60 px-6 py-3 backdrop-blur-md lg:flex">
        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-transparent via-oro-400/50 to-transparent" />
        <nav class="mr-auto flex items-center gap-2 text-sm" aria-label="Ubicación">
          <template v-for="(m, i) in migas" :key="m">
            <span v-if="i" class="text-white/25">/</span>
            <span :class="i === migas.length - 1 ? 'font-medium text-white' : 'text-white/45'">{{ m }}</span>
          </template>
        </nav>
        <button class="flex items-center gap-2 rounded-full border border-white/10 px-3 py-1.5 text-xs text-white/45 transition hover:border-white/30 hover:text-white" @click="buscador?.focus()">
          <Icono nombre="buscar" class="size-3.5" /> Ir a… <kbd class="rounded border border-white/15 px-1 text-[10px]">Ctrl K</kbd>
        </button>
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
