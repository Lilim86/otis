<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { RouterLink } from 'vue-router'
import { useSesionStore } from '@/stores/sesion'
import { empresa, zonas } from '@/empresa'
import Ascensor3D from '@/components/Ascensor3D.vue'

/** Portada pública: qué hace la empresa, cómo trabaja y la puerta de entrada al sistema y al portal de clientes. */
const sesion = useSesionStore()
const destino = computed(() => {
  const u = sesion.usuario
  if (!sesion.autenticado || !u) return { name: 'login' }
  return { name: u.es_cliente ? 'portal-inicio' : u.es_cobrador ? 'cobrador-ruta' : 'dashboard' }
})

// ---- recorrido: el scroll de la primera sección sube el ascensor piso por piso ----
const recorrido = ref(null)
const progreso = ref(0)
const piso = ref(1)
const PISOS = 10
const PARADAS = [
  { hasta: 2, titulo: 'Venta e instalación', texto: 'Equipos nuevos para edificios en construcción, del proyecto a la puesta en marcha.' },
  { hasta: 5, titulo: 'Mantenimiento preventivo', texto: 'Una visita programada cada 30 días hábiles, con informe firmado por el cliente.' },
  { hasta: 8, titulo: 'Emergencias priorizadas', texto: 'Personas atrapadas o equipo detenido: la falla se clasifica sola y se atiende primero lo crítico.' },
  { hasta: 10, titulo: 'Reparación y modernización', texto: 'Repuestos, ajustes y actualización de equipos antiguos para que sigan seguros.' },
]
const parada = computed(() => PARADAS.find((p) => piso.value <= p.hasta) ?? PARADAS[PARADAS.length - 1])

function medir() {
  const el = recorrido.value
  if (!el) return
  const r = el.getBoundingClientRect()
  const total = el.offsetHeight - window.innerHeight
  progreso.value = total > 0 ? Math.min(1, Math.max(0, -r.top / total)) : 0
}

// ---- aparición suave de las secciones al entrar en pantalla ----
const quieto = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false
let observador
const vAparecer = {
  mounted(el) {
    if (quieto) return
    el.classList.add('aparecer')
    observador?.observe(el)
  },
}

onMounted(() => {
  document.title = `${empresa.nombre} · Ascensores en La Paz`
  medir()
  window.addEventListener('scroll', medir, { passive: true })
  window.addEventListener('resize', medir)
})
observador = typeof IntersectionObserver === 'undefined'
  ? null
  : new IntersectionObserver((entradas) => entradas.forEach((e) => e.isIntersecting && (e.target.classList.add('visto'), observador.unobserve(e.target))), { threshold: 0.15 })
onBeforeUnmount(() => {
  window.removeEventListener('scroll', medir)
  window.removeEventListener('resize', medir)
  observador?.disconnect()
})

const SERVICIOS = [
  { titulo: 'Mantenimiento preventivo', texto: 'Revisión de cabina, puertas, cables, frenos y tablero; lubricación general. Cronograma de 30 días hábiles que salta feriados.', icono: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM9 16l2 2 4-4' },
  { titulo: 'Emergencias', texto: 'El cliente avisa desde su portal y el sistema clasifica la falla: lo crítico (personas atrapadas) tiene prioridad máxima.', icono: 'M12 3 2 20h20L12 3Zm0 6v5m0 3h.01' },
  { titulo: 'Reparación y modernización', texto: 'Cambio de piezas y actualización de equipos, con informe técnico de cada trabajo.', icono: 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9l-3.8 3.8Z' },
  { titulo: 'Venta e instalación', texto: 'Ascensores de pasajeros para edificios de departamentos, oficinas, hoteles, hospitales y centros comerciales.', icono: 'M6 21V3h12v18M9 7h2m2 0h2M9 11h2m2 0h2M9 15h2m2 0h2M10 21v-3h4v3' },
  { titulo: 'Repuestos', texto: 'Catálogo de piezas que el cliente pide desde su portal, con fecha estimada de entrega.', icono: 'M3 7l9-4 9 4-9 4-9-4Zm0 0v10l9 4 9-4V7M12 11v10' },
]

const PASOS = [
  { n: '01', titulo: 'Contrato', texto: 'Firmamos el contrato del edificio y registramos sus equipos y sus cuotas.' },
  { n: '02', titulo: 'Cronograma', texto: 'El sistema programa las visitas y asigna técnicos con rutas cortas por la ciudad.' },
  { n: '03', titulo: 'Visita e informe', texto: 'El técnico trabaja y el administrador del edificio firma el informe desde su celular.' },
  { n: '04', titulo: 'Cobro con recibo oficial', texto: 'Nuestro cobrador pasa por el edificio o pagas desde el portal. Siempre recibes tu recibo.' },
]

const PAGOS = [
  { titulo: 'QR', texto: 'Generado con el monto exacto de tu cuota.' },
  { titulo: 'Transferencia', texto: 'Subes tu boucher y lo verificamos.' },
  { titulo: 'Cheque', texto: 'Lo recibe el cobrador con su recibo.' },
  { titulo: 'Efectivo', texto: 'Contra recibo oficial firmado.' },
]

// QR de muestra (ilustrativo): tres marcas de esquina y módulos al azar fijos, para que se vea como un QR real.
const qrMuestra = (() => {
  const m = []
  const marca = (x, y, i, j) => i === 0 || j === 0 || i === 6 || j === 6 || (i >= 2 && i <= 4 && j >= 2 && j <= 4)
  for (let y = 0; y < 21; y++) {
    for (let x = 0; x < 21; x++) {
      const esquinas = [[0, 0], [14, 0], [0, 14]].find(([a, b]) => x >= a && x < a + 7 && y >= b && y < b + 7)
      if (esquinas) {
        if (marca(x, y, x - esquinas[0], y - esquinas[1])) m.push([x, y])
      } else if (!(x <= 7 && y <= 7) && !(x >= 13 && y <= 7) && !(x <= 7 && y >= 13) && ((x * 31 + y * 17 + x * y * 7) % 11) < 5) {
        m.push([x, y])
      }
    }
  }
  return m
})()

const PREGUNTAS = [
  { p: '¿Cada cuánto visitan mi edificio?', r: 'El mantenimiento preventivo se programa cada 30 días hábiles; el sistema salta fines de semana y feriados. Puedes ver tu cronograma en el portal.' },
  { p: '¿Qué pasa si el ascensor se detiene?', r: 'Avísanos desde el portal de clientes o por teléfono. La falla se clasifica por gravedad y las más críticas, como personas atrapadas, se atienden primero.' },
  { p: '¿Cómo pago mis cuotas?', r: 'Con QR, transferencia, cheque o efectivo. Los pagos por QR y transferencia se hacen desde el portal subiendo el comprobante; el cheque y el efectivo los recibe nuestro cobrador.' },
  { p: '¿Recibo comprobante de cada pago?', r: 'Sí. Cada cobro tiene su recibo oficial y su factura; los puedes descargar e imprimir desde la sección «Mis recibos» del portal.' },
]
</script>

<template>
  <div class="tema-portada min-h-screen bg-noche text-white">
    <!-- Encabezado -->
    <header class="fixed inset-x-0 top-0 z-30 border-b border-white/10 bg-noche/90 backdrop-blur-md">
      <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
        <a href="#inicio" class="flex items-center gap-3">
          <span class="grid size-9 place-items-center rounded-lg bg-gradient-to-br from-oro-300 to-oro-600 font-titulo text-sm font-extrabold text-noche">CGI</span>
          <span class="leading-tight"><span class="block font-titulo text-sm font-bold tracking-wide">CGI Ltda. – OTIS</span><span class="block text-[10px] uppercase tracking-[0.3em] text-white/50">Ascensores · La Paz</span></span>
        </a>
        <nav class="hidden items-center gap-7 text-sm text-white/70 md:flex" aria-label="Secciones">
          <a href="#servicios" class="hover:text-white">Servicios</a>
          <a href="#como" class="hover:text-white">Cómo trabajamos</a>
          <a href="#portal" class="hover:text-white">Portal de clientes</a>
          <a href="#contacto" class="hover:text-white">Contacto</a>
        </nav>
        <RouterLink :to="destino" class="rounded-full bg-white px-4 py-2 text-sm font-semibold text-noche transition hover:bg-oro-300">
          {{ sesion.autenticado ? 'Ir al sistema' : 'Ingresar' }}
        </RouterLink>
      </div>
    </header>

    <!-- Recorrido 3D: la escena queda fija mientras el scroll sube el ascensor -->
    <section id="inicio" ref="recorrido" class="relative h-[260vh]">
      <div class="sticky top-0 h-[100svh] overflow-hidden">
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_70%_45%,rgba(68,87,154,0.35),transparent_60%),radial-gradient(ellipse_at_15%_90%,rgba(201,154,46,0.18),transparent_55%)]" />
        <div class="absolute inset-0 lg:left-[38%]">
          <Ascensor3D :progreso="progreso" :pisos="PISOS" @piso="piso = $event" />
        </div>
        <!-- En celular el texto va sobre la escena: se oscurece la parte de abajo para que se lea. -->
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-noche via-noche/70 to-transparent lg:hidden" />

        <div class="relative mx-auto flex h-full max-w-7xl flex-col justify-end px-4 pb-10 pt-24 sm:px-6 lg:justify-center lg:pb-0">
          <div class="max-w-xl">
            <p class="inline-flex items-center gap-2 rounded-full border border-oro-400/40 bg-oro-400/10 px-3 py-1 text-xs font-medium uppercase tracking-[0.2em] text-oro-200">
              <span class="size-1.5 rounded-full bg-oro-300" /> {{ empresa.actividad }}
            </p>
            <h1 class="mt-5 font-titulo text-4xl font-extrabold leading-[1.05] tracking-tight sm:text-6xl">
              Ascensores que<br /><span class="bg-gradient-to-r from-oro-200 via-oro-300 to-oro-500 bg-clip-text text-transparent">no te dejan a medio camino.</span>
            </h1>
            <p class="mt-5 max-w-lg text-base leading-relaxed text-white/70 sm:text-lg">
              Instalamos, mantenemos y modernizamos ascensores en edificios de La Paz. Visitas programadas, emergencias priorizadas y cobro transparente, todo en línea.
            </p>
            <div class="mt-7 flex flex-wrap gap-3">
              <a href="#contacto" class="rounded-full bg-gradient-to-r from-oro-400 to-oro-500 px-6 py-3 text-sm font-bold text-noche shadow-lg shadow-oro-500/30 transition hover:from-oro-300 hover:to-oro-400">Solicitar mantenimiento</a>
              <RouterLink :to="destino" class="rounded-full border border-white/20 px-6 py-3 text-sm font-semibold text-white transition hover:border-white/50 hover:bg-white/5">Portal de clientes</RouterLink>
            </div>
          </div>
        </div>

        <!-- Tablero del ascensor: piso actual y servicio de ese tramo -->
        <div class="absolute bottom-6 right-4 hidden w-72 rounded-2xl border border-white/10 bg-noche/80 p-4 shadow-2xl shadow-black/50 backdrop-blur-md sm:right-6 lg:block" aria-live="polite">
          <div class="flex items-baseline justify-between">
            <span class="text-[10px] uppercase tracking-[0.3em] text-white/50">Piso</span>
            <span class="font-mono text-4xl font-bold tabular-nums text-oro-300">{{ String(piso).padStart(2, '0') }}</span>
          </div>
          <div class="mt-2 h-1 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-gradient-to-r from-oro-400 to-oro-200 transition-[width] duration-300" :style="{ width: `${(piso / PISOS) * 100}%` }" /></div>
          <p class="mt-3 font-titulo font-semibold">{{ parada.titulo }}</p>
          <p class="mt-1 text-xs leading-relaxed text-white/60">{{ parada.texto }}</p>
        </div>
        <p class="absolute bottom-6 left-1/2 hidden -translate-x-1/2 text-[10px] uppercase tracking-[0.35em] text-white/40 lg:block">Baja para subir ↓</p>
      </div>
    </section>

    <!-- Zonas -->
    <section class="border-y border-white/10 bg-white/[0.02] py-8" aria-label="Zonas donde trabajamos">
      <div class="mx-auto max-w-7xl px-4 sm:px-6">
        <p class="text-center text-[11px] uppercase tracking-[0.35em] text-white/40">Edificios atendidos en toda la ciudad</p>
        <ul class="mt-5 flex flex-wrap justify-center gap-x-8 gap-y-3 font-titulo text-lg font-semibold uppercase tracking-wider text-white/70">
          <li v-for="z in zonas" :key="z">{{ z }}</li>
        </ul>
      </div>
    </section>

    <!-- Servicios -->
    <section id="servicios" class="mx-auto max-w-7xl scroll-mt-20 px-4 py-24 sm:px-6">
      <div v-aparecer class="max-w-2xl">
        <p class="text-xs font-semibold uppercase tracking-[0.3em] text-oro-300">Servicios</p>
        <h2 class="mt-3 font-titulo text-3xl font-bold sm:text-5xl">Todo lo que tu ascensor necesita, de la instalación al último repuesto.</h2>
      </div>
      <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <article v-for="(s, i) in SERVICIOS" :key="s.titulo" v-aparecer class="tarjeta group relative overflow-hidden rounded-3xl border border-white/10 bg-white/[0.03] p-7" :class="i === 0 ? 'lg:row-span-2' : ''" :style="{ transitionDelay: `${i * 70}ms` }">
          <div class="pointer-events-none absolute -right-16 -top-16 size-48 rounded-full bg-oro-400/10 blur-3xl transition group-hover:bg-oro-400/25" />
          <div class="relative grid size-12 place-items-center rounded-2xl bg-gradient-to-br from-marca-500 to-marca-800 ring-1 ring-white/15">
            <svg class="size-6 text-oro-200" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="s.icono" /></svg>
          </div>
          <h3 class="relative mt-6 font-titulo text-xl font-semibold">{{ s.titulo }}</h3>
          <p class="relative mt-2 text-sm leading-relaxed text-white/60">{{ s.texto }}</p>
          <div v-if="i === 0" class="relative mt-8 rounded-2xl border border-white/10 bg-noche/60 p-4 text-sm">
            <p class="text-[10px] uppercase tracking-[0.3em] text-white/40">Próximas visitas</p>
            <ul class="mt-3 space-y-2">
              <li v-for="(d, k) in ['Lunes · 08:30', 'Lunes +30 días hábiles', 'Lunes +60 días hábiles']" :key="k" class="flex items-center justify-between">
                <span class="text-white/70">{{ d }}</span><span class="rounded-full px-2 py-0.5 text-[10px]" :class="k === 0 ? 'bg-emerald-400/15 text-emerald-300' : 'bg-white/10 text-white/50'">{{ k === 0 ? 'Asignada' : 'Programada' }}</span>
              </li>
            </ul>
          </div>
        </article>
      </div>
    </section>

    <!-- Cifras del servicio -->
    <section class="mx-auto max-w-7xl px-4 sm:px-6">
      <div v-aparecer class="grid gap-px overflow-hidden rounded-3xl border border-white/10 bg-white/10 sm:grid-cols-3">
        <div class="bg-noche p-8"><div class="font-titulo text-5xl font-extrabold text-oro-300">30</div><p class="mt-2 text-sm text-white/60">días hábiles entre cada visita preventiva</p></div>
        <div class="bg-noche p-8"><div class="font-titulo text-5xl font-extrabold text-oro-300">2 h</div><p class="mt-2 text-sm text-white/60">tiempo objetivo de respuesta para una emergencia crítica</p></div>
        <div class="bg-noche p-8"><div class="font-titulo text-5xl font-extrabold text-oro-300">4</div><p class="mt-2 text-sm text-white/60">formas de pago, siempre con recibo oficial</p></div>
      </div>
    </section>

    <!-- Cómo trabajamos -->
    <section id="como" class="mx-auto max-w-7xl scroll-mt-20 px-4 py-24 sm:px-6">
      <div v-aparecer class="max-w-2xl">
        <p class="text-xs font-semibold uppercase tracking-[0.3em] text-oro-300">Cómo trabajamos</p>
        <h2 class="mt-3 font-titulo text-3xl font-bold sm:text-5xl">Un solo sistema, del contrato al recibo.</h2>
      </div>
      <ol class="mt-12 grid gap-4 md:grid-cols-4">
        <li v-for="(p, i) in PASOS" :key="p.n" v-aparecer class="relative rounded-3xl border border-white/10 bg-gradient-to-b from-white/[0.05] to-transparent p-6" :style="{ transitionDelay: `${i * 90}ms` }">
          <span class="font-mono text-sm text-oro-300">{{ p.n }}</span>
          <h3 class="mt-8 font-titulo text-lg font-semibold">{{ p.titulo }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-white/60">{{ p.texto }}</p>
          <span v-if="i < PASOS.length - 1" class="absolute -right-3 top-1/2 hidden h-px w-6 bg-gradient-to-r from-oro-400 to-transparent md:block" aria-hidden="true" />
        </li>
      </ol>
    </section>

    <!-- Portal de clientes -->
    <section id="portal" class="relative scroll-mt-20 overflow-hidden border-y border-white/10 bg-gradient-to-br from-marca-900/60 via-noche to-noche py-24">
      <div class="pointer-events-none absolute -left-40 top-10 size-[34rem] rounded-full bg-marca-500/20 blur-3xl" />
      <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-2">
        <div v-aparecer>
          <p class="text-xs font-semibold uppercase tracking-[0.3em] text-oro-300">Portal de clientes</p>
          <h2 class="mt-3 font-titulo text-3xl font-bold sm:text-5xl">Tu edificio, en tu celular.</h2>
          <ul class="mt-8 space-y-4 text-white/70">
            <li v-for="t in ['Mira el cronograma de visitas y los informes firmados.', 'Pide mantenimiento o avisa una emergencia en un minuto.', 'Paga tu cuota con QR o transferencia y sube tu comprobante.', 'Descarga tus recibos oficiales y tus facturas.']" :key="t" class="flex gap-3">
              <span class="mt-1 grid size-5 shrink-0 place-items-center rounded-full bg-oro-400/20 text-xs text-oro-200">✓</span>{{ t }}
            </li>
          </ul>
          <RouterLink :to="destino" class="mt-9 inline-block rounded-full bg-white px-6 py-3 text-sm font-semibold text-noche transition hover:bg-oro-300">Entrar al portal</RouterLink>
        </div>

        <!-- Vista del celular (ilustrativa) -->
        <div v-aparecer class="mx-auto w-full max-w-sm">
          <div class="rotate-[-4deg] rounded-[2.5rem] border border-white/15 bg-gradient-to-b from-marca-800 to-noche p-3 shadow-2xl shadow-marca-950">
            <div class="rounded-[2rem] bg-noche/80 p-5">
              <p class="text-[10px] uppercase tracking-[0.3em] text-white/40">Cuota 3 · Contrato de mantenimiento</p>
              <p class="mt-2 font-titulo text-3xl font-bold">Bs 3.000,00</p>
              <div class="mt-5 grid grid-cols-4 gap-2 text-center text-[11px]">
                <span v-for="(m, k) in PAGOS" :key="m.titulo" class="rounded-xl px-1 py-2" :class="k === 0 ? 'bg-oro-400 font-semibold text-noche' : 'bg-white/5 text-white/60'">{{ m.titulo }}</span>
              </div>
              <svg class="mx-auto mt-5 size-40 rounded-xl bg-white p-2" viewBox="0 0 21 21" shape-rendering="crispEdges" aria-hidden="true">
                <rect v-for="m in qrMuestra" :key="`${m[0]}-${m[1]}`" :x="m[0]" :y="m[1]" width="1" height="1" fill="#050816" />
                <circle cx="10.5" cy="10.5" r="2.6" fill="#fff" /><text x="10.5" y="11.6" text-anchor="middle" font-size="2.6" font-weight="700" fill="#050816">Bs</text>
              </svg>
              <p class="mt-4 text-center text-xs text-white/50">Escanéalo con la app de tu banco</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Formas de pago -->
    <section class="mx-auto max-w-7xl px-4 py-24 sm:px-6">
      <div v-aparecer class="flex flex-wrap items-end justify-between gap-6">
        <div class="max-w-xl">
          <p class="text-xs font-semibold uppercase tracking-[0.3em] text-oro-300">Pagos</p>
          <h2 class="mt-3 font-titulo text-3xl font-bold sm:text-4xl">Paga como te sea más cómodo.</h2>
        </div>
        <p class="max-w-sm text-sm text-white/60">Cada pago se revisa con su respaldo antes de registrarse. Así tu cuenta siempre está clara.</p>
      </div>
      <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div v-for="(m, i) in PAGOS" :key="m.titulo" v-aparecer class="tarjeta rounded-3xl border border-white/10 bg-white/[0.03] p-6" :style="{ transitionDelay: `${i * 70}ms` }">
          <p class="font-titulo text-2xl font-bold">{{ m.titulo }}</p>
          <p class="mt-2 text-sm text-white/60">{{ m.texto }}</p>
        </div>
      </div>
    </section>

    <!-- Preguntas -->
    <section class="mx-auto max-w-4xl px-4 pb-24 sm:px-6">
      <h2 v-aparecer class="text-center font-titulo text-3xl font-bold sm:text-4xl">Preguntas frecuentes</h2>
      <div class="mt-10 divide-y divide-white/10 rounded-3xl border border-white/10 bg-white/[0.02]">
        <details v-for="q in PREGUNTAS" :key="q.p" class="group px-6 py-5">
          <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-titulo text-lg font-semibold">
            {{ q.p }}<span class="grid size-8 shrink-0 place-items-center rounded-full border border-white/15 text-oro-300 transition group-open:rotate-45">+</span>
          </summary>
          <p class="mt-3 text-sm leading-relaxed text-white/60">{{ q.r }}</p>
        </details>
      </div>
    </section>

    <!-- Contacto -->
    <section id="contacto" class="scroll-mt-20 px-4 pb-24 sm:px-6">
      <div v-aparecer class="relative mx-auto max-w-7xl overflow-hidden rounded-[2.5rem] border border-oro-400/20 bg-gradient-to-br from-marca-700 via-marca-900 to-noche p-8 sm:p-14">
        <div class="pointer-events-none absolute -right-24 -top-24 size-96 rounded-full border border-oro-300/20" />
        <div class="pointer-events-none absolute -right-8 -top-8 size-64 rounded-full border border-oro-300/15" />
        <div class="relative grid gap-10 lg:grid-cols-2">
          <div>
            <h2 class="font-titulo text-3xl font-bold sm:text-5xl">¿Tu edificio necesita mantenimiento?</h2>
            <p class="mt-4 max-w-md text-white/70">Llámanos o visítanos en nuestra oficina central. Si ya eres cliente, entra al portal y pide la visita desde ahí.</p>
            <div class="mt-8 flex flex-wrap gap-3">
              <a :href="`tel:${empresa.telefono}`" class="rounded-full bg-gradient-to-r from-oro-400 to-oro-500 px-6 py-3 text-sm font-bold text-noche hover:from-oro-300 hover:to-oro-400">Llamar al {{ empresa.telefono }}</a>
              <a :href="empresa.mapa" target="_blank" rel="noopener" class="rounded-full border border-white/25 px-6 py-3 text-sm font-semibold hover:bg-white/5">Cómo llegar ↗</a>
            </div>
          </div>
          <dl class="grid gap-5 text-sm">
            <div><dt class="text-[11px] uppercase tracking-[0.3em] text-white/40">Oficina central</dt><dd class="mt-1 text-white/80">{{ empresa.direccion }}<br />{{ empresa.ciudad }}</dd></div>
            <div><dt class="text-[11px] uppercase tracking-[0.3em] text-white/40">Teléfono</dt><dd class="mt-1 text-white/80">{{ empresa.telefono }}</dd></div>
            <div><dt class="text-[11px] uppercase tracking-[0.3em] text-white/40">Clientes y personal</dt><dd class="mt-1"><RouterLink :to="destino" class="text-oro-200 underline-offset-4 hover:underline">Ingresar al sistema →</RouterLink></dd></div>
          </dl>
        </div>
      </div>
    </section>

    <footer class="border-t border-white/10 px-4 py-8 text-xs text-white/40 sm:px-6">
      <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
        <span>© {{ new Date().getFullYear() }} {{ empresa.razonSocial }} · NIT {{ empresa.nit }}</span>
        <span>{{ empresa.ciudad }}</span>
      </div>
    </footer>
  </div>
</template>

<style scoped>
.aparecer {
  opacity: 0;
  transform: translateY(28px);
  transition: opacity 0.7s ease, transform 0.7s cubic-bezier(0.2, 0.7, 0.2, 1);
}
.aparecer.visto {
  opacity: 1;
  transform: none;
}
.tarjeta {
  transition: opacity 0.7s ease, transform 0.35s ease, border-color 0.35s ease, background-color 0.35s ease;
}
.tarjeta:hover {
  transform: translateY(-4px);
  border-color: rgb(236 200 98 / 0.35);
  background-color: rgb(255 255 255 / 0.05);
}
</style>
