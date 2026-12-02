<script setup>
import { ref, computed, onMounted } from 'vue'
import { http, leerError } from '@/services'

// Roles y permisos (obs. 58): cada rol con su matriz de privilegios, agrupada por módulo.
const roles = ref([])
const grupos = ref([]) // [{ modulo, permisos: [] }]
const elegido = ref(null) // { id|null, name, permisos: Set }
const filtro = ref('')
const aviso = ref(null)
const guardando = ref(false)

const ACCIONES = ['ver', 'crear', 'editar', 'eliminar', 'aprobar', 'anular', 'restaurar']
const accionDe = (permiso) => permiso.split('.').slice(1).join('.')
const PROTEGIDO = 'Administrador'

async function cargar() {
  const [r, p] = await Promise.all([http.get('/api/seguridad/roles'), http.get('/api/seguridad/permisos')])
  roles.value = r.data.data
  grupos.value = p.data.data
}

function elegir(rol) {
  aviso.value = null
  elegido.value = rol ? { id: rol.id, name: rol.name, usuarios: rol.usuarios, permisos: new Set(rol.permisos) } : { id: null, name: '', usuarios: 0, permisos: new Set() }
}

const visibles = computed(() => grupos.value.filter((g) => !filtro.value || g.modulo.includes(filtro.value.toLowerCase().trim())))
const soloLectura = computed(() => elegido.value?.name === PROTEGIDO)

function alternar(permiso) {
  if (soloLectura.value) return
  const s = elegido.value.permisos
  s.has(permiso) ? s.delete(permiso) : s.add(permiso)
}
function todoElModulo(g, marcar) {
  if (soloLectura.value) return
  g.permisos.forEach((p) => (marcar ? elegido.value.permisos.add(p) : elegido.value.permisos.delete(p)))
}
const marcadosDe = (g) => g.permisos.filter((p) => elegido.value.permisos.has(p)).length

async function guardar() {
  guardando.value = true
  aviso.value = null
  try {
    const datos = { name: elegido.value.name.trim(), permisos: [...elegido.value.permisos] }
    const r = elegido.value.id ? await http.put(`/api/seguridad/roles/${elegido.value.id}`, datos) : await http.post('/api/seguridad/roles', datos)
    await cargar()
    elegir(roles.value.find((x) => x.id === r.data.data.id))
    aviso.value = { tipo: 'ok', texto: 'Rol guardado.' }
  } catch (e) {
    const { mensaje, campos } = leerError(e)
    aviso.value = { tipo: 'error', texto: Object.values(campos)[0] ?? mensaje }
  } finally {
    guardando.value = false
  }
}

async function eliminar() {
  if (!window.confirm(`¿Eliminar el rol «${elegido.value.name}»?`)) return
  try {
    await http.delete(`/api/seguridad/roles/${elegido.value.id}`)
    elegido.value = null
    await cargar()
  } catch (e) {
    aviso.value = { tipo: 'error', texto: leerError(e).mensaje }
  }
}

onMounted(cargar)
</script>

<template>
  <div>
    <h1 class="text-2xl font-bold text-white">Roles y permisos</h1>
    <p class="text-sm text-white/60">Qué puede ver y hacer cada rol. Los permisos se generan desde las rutas del sistema.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[16rem_1fr]">
      <aside class="rounded-lg bg-white p-3 shadow-sm">
        <button class="mb-2 w-full rounded bg-marca-900 px-3 py-2 text-sm font-medium text-white hover:bg-marca-700" @click="elegir(null)">+ Nuevo rol</button>
        <button v-for="r in roles" :key="r.id" class="flex w-full items-center justify-between rounded px-3 py-2 text-left text-sm hover:bg-slate-50" :class="elegido?.id === r.id ? 'bg-oro-50 font-semibold text-marca-900' : 'text-slate-700'" @click="elegir(r)">
          <span>{{ r.name }}</span>
          <span class="text-xs text-slate-400">{{ r.usuarios }} usuario(s)</span>
        </button>
      </aside>

      <section v-if="elegido" class="rounded-lg bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-end gap-3">
          <label class="text-sm">
            <span class="text-slate-600">Nombre del rol</span>
            <input v-model="elegido.name" :disabled="soloLectura" class="mt-1 block w-64 rounded border border-slate-300 px-3 py-2 disabled:bg-slate-100" />
          </label>
          <label class="text-sm">
            <span class="text-slate-600">Buscar módulo</span>
            <input v-model="filtro" class="mt-1 block w-48 rounded border border-slate-300 px-3 py-2" placeholder="p. ej. cobranzas" />
          </label>
          <span class="text-sm text-slate-500">{{ elegido.permisos.size }} permiso(s) marcados</span>
          <div class="ml-auto flex gap-2">
            <button v-if="elegido.id && !soloLectura" class="rounded border border-red-200 px-3 py-2 text-sm text-red-700 hover:bg-red-50" @click="eliminar">Eliminar</button>
            <button v-if="!soloLectura" :disabled="guardando || !elegido.name.trim()" class="rounded bg-marca-900 px-4 py-2 text-sm font-medium text-white hover:bg-marca-700 disabled:opacity-60" @click="guardar">{{ guardando ? 'Guardando…' : 'Guardar' }}</button>
          </div>
        </div>
        <p v-if="soloLectura" class="mt-3 rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">El rol Administrador tiene todos los permisos y no se modifica.</p>
        <p v-if="aviso" class="mt-3 rounded px-3 py-2 text-sm" :class="aviso.tipo === 'ok' ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800'">{{ aviso.texto }}</p>

        <div class="mt-4 overflow-x-auto">
          <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
              <tr>
                <th class="px-3 py-2">Módulo</th>
                <th v-for="a in ACCIONES" :key="a" class="px-2 py-2 text-center">{{ a }}</th>
                <th class="px-3 py-2">Otros</th>
                <th class="px-3 py-2" />
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="g in visibles" :key="g.modulo">
                <td class="px-3 py-1.5 font-medium text-marca-900">{{ g.modulo }}</td>
                <td v-for="a in ACCIONES" :key="a" class="px-2 py-1.5 text-center">
                  <input v-if="g.permisos.includes(`${g.modulo}.${a}`)" type="checkbox" class="size-4" :checked="elegido.permisos.has(`${g.modulo}.${a}`)" :disabled="soloLectura" :aria-label="`${g.modulo}.${a}`" @change="alternar(`${g.modulo}.${a}`)" />
                </td>
                <td class="px-3 py-1.5">
                  <label v-for="p in g.permisos.filter((x) => !ACCIONES.includes(accionDe(x)))" :key="p" class="mr-3 inline-flex items-center gap-1 text-xs text-slate-600">
                    <input type="checkbox" class="size-3.5" :checked="elegido.permisos.has(p)" :disabled="soloLectura" @change="alternar(p)" />{{ accionDe(p) }}
                  </label>
                </td>
                <td class="whitespace-nowrap px-3 py-1.5 text-right text-xs">
                  <span class="mr-2 text-slate-400">{{ marcadosDe(g) }}/{{ g.permisos.length }}</span>
                  <template v-if="!soloLectura">
                    <button class="mr-1 text-marca-600 hover:underline" @click="todoElModulo(g, true)">todo</button>
                    <button class="text-slate-500 hover:underline" @click="todoElModulo(g, false)">nada</button>
                  </template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
      <section v-else class="grid place-items-center rounded-lg border border-dashed border-white/20 p-10 text-sm text-white/60">Elige un rol para ver y cambiar sus permisos.</section>
    </div>
  </div>
</template>
