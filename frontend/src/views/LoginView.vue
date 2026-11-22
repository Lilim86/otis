<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { RouterLink } from 'vue-router'
import { useSesionStore } from '@/stores/sesion'
import { leerError } from '@/services'
import { empresa } from '@/empresa'
import Ascensor3D from '@/components/Ascensor3D.vue'

const sesion = useSesionStore()
const router = useRouter()

const paso = ref(1) // 1: usuario y contraseña, 2: código del correo
const username = ref('')
const password = ref('')
const codigo = ref('')
const correo = ref('')
const error = ref('')
const errores = ref({})
const cargando = ref(false)
const verClave = ref(false)
const intento = ref(false)
const piso = ref(1)

const titulo = computed(() => (paso.value === 1 ? 'Iniciar sesión' : 'Verificación en dos pasos'))

async function ejecutar(accion) {
  error.value = ''
  errores.value = {}
  cargando.value = true
  try {
    await accion()
  } catch (e) {
    const { mensaje, campos } = leerError(e)
    errores.value = campos
    error.value = Object.keys(campos).length ? '' : mensaje
  } finally {
    cargando.value = false
  }
}

const usuarioVacio = computed(() => intento.value && !username.value.trim())
const claveVacia = computed(() => intento.value && !password.value)
const codigoInvalido = computed(() => intento.value && !/^\d{6}$/.test(codigo.value))

const pedirCodigo = () => {
  intento.value = true
  if (paso.value === 1 && (!username.value.trim() || !password.value)) return
  return ejecutar(async () => {
    const r = await sesion.pedirCodigo({ username: username.value, password: password.value })
    if (r.sin_codigo) {
      router.push({ name: 'dashboard' })
      return
    }
    correo.value = r.correo
    paso.value = 2
    intento.value = false
  })
}

const verificar = () => {
  intento.value = true
  if (!/^\d{6}$/.test(codigo.value)) return
  return ejecutar(async () => {
    await sesion.confirmarCodigo({ username: username.value, codigo: codigo.value })
    router.push({ name: 'dashboard' })
  })
}

function volver() {
  paso.value = 1
  intento.value = false
  codigo.value = ''
  error.value = ''
  errores.value = {}
}
</script>

<template>
  <div class="relative grid min-h-screen overflow-hidden bg-noche text-white lg:grid-cols-[1.15fr_1fr]">
    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_25%_40%,rgba(68,87,154,0.35),transparent_60%),radial-gradient(ellipse_at_90%_100%,rgba(201,154,46,0.15),transparent_50%)]" />

    <!-- Escena: el ascensor recorre los pisos solo -->
    <aside class="relative hidden lg:block">
      <Ascensor3D :desplazamiento="2.6" @piso="piso = $event" />
      <div class="pointer-events-none absolute inset-x-0 bottom-0 h-1/2 bg-gradient-to-t from-noche/90 to-transparent" />
      <RouterLink :to="{ name: 'inicio' }" class="absolute left-10 top-8 flex items-center gap-3">
        <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-oro-300 to-oro-600 font-titulo text-sm font-extrabold text-noche">CGI</span>
        <span class="leading-tight"><span class="block font-titulo font-bold">{{ empresa.nombre }}</span><span class="block text-[10px] uppercase tracking-[0.3em] text-white/50">Sistema de gestión</span></span>
      </RouterLink>
      <div class="absolute bottom-10 left-10 max-w-sm">
        <p class="font-mono text-6xl font-bold tabular-nums text-oro-300/90">{{ String(piso).padStart(2, '0') }}</p>
        <p class="mt-2 font-titulo text-2xl font-semibold leading-snug">Contratos, mantenimiento, cobranza y personal en un solo lugar.</p>
        <p class="mt-3 text-xs text-white/40">© {{ new Date().getFullYear() }} {{ empresa.razonSocial }}</p>
      </div>
    </aside>

    <main class="relative flex items-center justify-center px-5 py-10">
      <div class="w-full max-w-md">
        <RouterLink :to="{ name: 'inicio' }" class="mb-8 flex items-center gap-3 lg:hidden">
          <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-oro-300 to-oro-600 font-titulo text-sm font-extrabold text-noche">CGI</span>
          <span class="font-titulo font-bold">{{ empresa.nombre }}</span>
        </RouterLink>

        <div class="rounded-3xl border border-white/10 bg-white/[0.04] p-8 shadow-2xl shadow-black/40 backdrop-blur-xl sm:p-10">
          <p class="text-xs font-semibold uppercase tracking-[0.3em] text-oro-300">{{ paso === 1 ? 'Bienvenido' : 'Paso 2 de 2' }}</p>
          <h1 class="mt-2 font-titulo text-3xl font-bold">{{ titulo }}</h1>

          <p v-if="error" class="mt-5 rounded-xl border border-rose-400/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-200" role="alert">{{ error }}</p>

          <form v-if="paso === 1" class="mt-7 space-y-5" novalidate @submit.prevent="pedirCodigo">
            <label class="block text-sm">
              <span class="font-medium text-white/70">Usuario o correo electrónico</span>
              <input
                v-model="username"
                autocomplete="username"
                placeholder="Ej: jperez o jperez@empresa.com"
                class="mt-1.5 w-full rounded-xl border bg-white/5 px-4 py-3 text-white placeholder:text-white/30 focus:outline-none focus:ring-2"
                :class="usuarioVacio || errores.username ? 'border-rose-400/70 focus:ring-rose-400/30' : 'border-white/15 focus:border-oro-400 focus:ring-oro-400/30'"
              />
              <span v-if="usuarioVacio" class="mt-1 block text-xs text-rose-300">Escribe tu usuario o correo.</span>
              <span v-else-if="errores.username" class="mt-1 block text-xs text-rose-300">{{ errores.username }}</span>
            </label>

            <label class="block text-sm">
              <span class="font-medium text-white/70">Contraseña</span>
              <div class="relative mt-1.5">
                <input
                  v-model="password"
                  :type="verClave ? 'text' : 'password'"
                  autocomplete="current-password"
                  placeholder="Tu contraseña"
                  class="w-full rounded-xl border bg-white/5 px-4 py-3 text-white placeholder:text-white/30 focus:outline-none focus:ring-2 pr-12"
                  :class="claveVacia || errores.password ? 'border-rose-400/70 focus:ring-rose-400/30' : 'border-white/15 focus:border-oro-400 focus:ring-oro-400/30'"
                />
                <button
                  type="button"
                  tabindex="-1"
                  class="absolute inset-y-0 right-0 flex items-center px-4 text-white/40 hover:text-oro-300"
                  :title="verClave ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                  :aria-label="verClave ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                  @click="verClave = !verClave"
                >
                  <svg v-if="!verClave" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="size-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.04 12.32a1 1 0 0 1 0-.64C3.42 7.51 7.36 4.5 12 4.5c4.64 0 8.57 3.01 9.96 7.18.07.21.07.43 0 .64C20.58 16.49 16.64 19.5 12 19.5c-4.64 0-8.57-3.01-9.96-7.18Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                  </svg>
                  <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="size-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.48 10.48 0 0 0 1.93 12c1.29 3.9 4.94 7.5 10.07 7.5 1.77 0 3.4-.43 4.83-1.17M6.23 6.23A10.45 10.45 0 0 1 12 4.5c5.13 0 8.78 3.6 10.07 7.5a10.5 10.5 0 0 1-4.3 5.54M6.23 6.23 3 3m3.23 3.23 3.65 3.65m7.89 7.89L21 21m-3.23-3.23-3.65-3.65m0 0a3 3 0 1 0-4.24-4.24m4.24 4.24L9.88 9.88" />
                  </svg>
                </button>
              </div>
              <span v-if="claveVacia" class="mt-1 block text-xs text-rose-300">Escribe tu contraseña.</span>
              <span v-else-if="errores.password" class="mt-1 block text-xs text-rose-300">{{ errores.password }}</span>
            </label>

            <button :disabled="cargando" class="w-full rounded-xl bg-gradient-to-r from-oro-400 to-oro-500 py-3.5 text-sm font-bold tracking-wide text-noche shadow-lg shadow-oro-500/25 transition hover:from-oro-300 hover:to-oro-400 disabled:opacity-60">
              {{ cargando ? 'Enviando código…' : 'Continuar' }}
            </button>
          </form>

          <form v-else class="mt-7 space-y-5" novalidate @submit.prevent="verificar">
            <p class="text-sm text-white/60">
              Te enviamos un código de 6 dígitos a <strong class="text-white">{{ correo }}</strong>. Vence en 5 minutos.
            </p>
            <label class="block text-sm">
              <span class="font-medium text-white/70">Código</span>
              <input
                v-model="codigo"
                inputmode="numeric"
                maxlength="6"
                autocomplete="one-time-code"
                class="mt-1.5 w-full rounded-xl border bg-white/5 px-4 py-3 text-white placeholder:text-white/30 focus:outline-none focus:ring-2 text-center font-mono text-2xl tracking-[0.5em]"
                :class="codigoInvalido || errores.codigo ? 'border-rose-400/70 focus:ring-rose-400/30' : 'border-white/15 focus:border-oro-400 focus:ring-oro-400/30'"
              />
              <span v-if="codigoInvalido" class="mt-1 block text-xs text-rose-300">El código tiene 6 dígitos.</span>
              <span v-else-if="errores.codigo" class="mt-1 block text-xs text-rose-300">{{ errores.codigo }}</span>
            </label>
            <button :disabled="cargando" class="w-full rounded-xl bg-gradient-to-r from-oro-400 to-oro-500 py-3.5 text-sm font-bold tracking-wide text-noche shadow-lg shadow-oro-500/25 transition hover:from-oro-300 hover:to-oro-400 disabled:opacity-60">
              {{ cargando ? 'Verificando…' : 'Ingresar' }}
            </button>
            <div class="flex justify-between text-sm">
              <button type="button" class="text-white/60 underline-offset-4 hover:text-oro-300 hover:underline" @click="volver">Volver</button>
              <button type="button" class="text-white/60 underline-offset-4 hover:text-oro-300 hover:underline" :disabled="cargando" @click="pedirCodigo">Reenviar código</button>
            </div>
          </form>
        </div>

        <p class="mt-6 text-center text-xs text-white/40">
          ¿Eres cliente y aún no tienes usuario? Llámanos al <a :href="`tel:${empresa.telefono}`" class="text-oro-200 hover:underline">{{ empresa.telefono }}</a>.
          <RouterLink :to="{ name: 'inicio' }" class="mt-2 block text-white/50 hover:text-white">← Volver a la portada</RouterLink>
        </p>
      </div>
    </main>
  </div>
</template>
