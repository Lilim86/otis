<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import * as THREE from 'three'

/**
 * Escena 3D de la portada: un edificio de vidrio con un ascensor panorámico en la fachada.
 * - `progreso` (0 a 1) lleva la cabina del primer al último piso (la portada lo ata al scroll).
 * - Sin `progreso`, la cabina recorre pisos sola (lo usa el login).
 * - Gira suave con el mouse. Se pausa fuera de pantalla y respeta "reducir movimiento".
 * Si el equipo no tiene WebGL se muestra un fondo de respaldo y la página sigue funcionando.
 */
const props = defineProps({
  progreso: { type: Number, default: null },
  pisos: { type: Number, default: 10 },
  // Corre el edificio a la derecha (positivo) o a la izquierda dentro del cuadro, para dejar lugar al texto.
  desplazamiento: { type: Number, default: 0 },
})
const emit = defineEmits(['piso'])

const contenedor = ref(null)
const sinWebgl = ref(false)

const ALTO_PISO = 0.8
const ORO = 0xe2b13b
const AZUL = 0x6a7db8

let renderer, escena, camara, edificio, cabina, cable, puntos, indicadores
let cuadro = 0
let visible = true
let pisoActual = -1
const raton = { x: 0, y: 0, tx: 0, ty: 0 }
const quieto = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false
const reloj = new THREE.Clock()
let siguienteViaje = 0
let pisoAuto = 0

function material(opciones) {
  return new THREE.MeshStandardMaterial(opciones)
}

function construir() {
  const alto = props.pisos * ALTO_PISO
  escena = new THREE.Scene()
  escena.fog = new THREE.FogExp2(0x050816, 0.03)

  // Encuadre: el edificio entero, del suelo a la sala de máquinas.
  const d = props.desplazamiento
  camara = new THREE.PerspectiveCamera(34, 1, 0.1, 100)
  camara.position.set(10.5 - d, alto * 0.6, 17)
  camara.lookAt(-d, alto * 0.5, 0)

  escena.add(new THREE.AmbientLight(0x8a9ad0, 0.7))
  const sol = new THREE.DirectionalLight(0xffffff, 1.3)
  sol.position.set(6, 12, 8)
  escena.add(sol)
  const contraluz = new THREE.DirectionalLight(0x6a7db8, 0.8)
  contraluz.position.set(-8, 4, -6)
  escena.add(contraluz)

  edificio = new THREE.Group()
  escena.add(edificio)

  // Fachada de vidrio con aristas doradas.
  const caja = new THREE.BoxGeometry(3.2, alto, 3.2)
  const vidrio = new THREE.Mesh(caja, material({ color: 0x1d2b5e, transparent: true, opacity: 0.16, metalness: 0.7, roughness: 0.15, side: THREE.DoubleSide, depthWrite: false }))
  vidrio.position.y = alto / 2
  edificio.add(vidrio)
  const aristas = new THREE.LineSegments(new THREE.EdgesGeometry(caja), new THREE.LineBasicMaterial({ color: ORO, transparent: true, opacity: 0.75 }))
  aristas.position.y = alto / 2
  edificio.add(aristas)

  // Losas de cada piso.
  const losa = new THREE.BoxGeometry(3.2, 0.035, 3.2)
  const bordeLosa = new THREE.EdgesGeometry(losa)
  const matLosa = material({ color: 0x15214f, emissive: 0x0d1638, emissiveIntensity: 0.6, transparent: true, opacity: 0.55 })
  const matBorde = new THREE.LineBasicMaterial({ color: AZUL, transparent: true, opacity: 0.4 })
  for (let i = 0; i <= props.pisos; i++) {
    const m = new THREE.Mesh(losa, matLosa)
    m.position.y = i * ALTO_PISO
    edificio.add(m)
    const b = new THREE.LineSegments(bordeLosa, matBorde)
    b.position.y = i * ALTO_PISO
    edificio.add(b)
  }

  // Ventanas encendidas al azar en dos fachadas (luces de oficinas y departamentos).
  const ventana = new THREE.PlaneGeometry(0.34, 0.42)
  const calidas = new THREE.InstancedMesh(ventana, new THREE.MeshBasicMaterial({ color: 0xf4de9b, transparent: true, opacity: 0.85 }), props.pisos * 8)
  const frias = new THREE.InstancedMesh(ventana, new THREE.MeshBasicMaterial({ color: 0x9aa8d4, transparent: true, opacity: 0.5 }), props.pisos * 8)
  let nc = 0
  let nf = 0
  const m4 = new THREE.Matrix4()
  const q = new THREE.Quaternion()
  const s = new THREE.Vector3(1, 1, 1)
  for (let piso = 0; piso < props.pisos; piso++) {
    for (let col = 0; col < 4; col++) {
      const y = piso * ALTO_PISO + 0.4
      const x = -1.2 + col * 0.8
      // Fachada derecha (+x), mirando hacia afuera.
      q.setFromAxisAngle(new THREE.Vector3(0, 1, 0), Math.PI / 2)
      m4.compose(new THREE.Vector3(1.605, y, x), q, s)
      if (Math.random() < 0.45) calidas.setMatrixAt(nc++, m4)
      else if (Math.random() < 0.5) frias.setMatrixAt(nf++, m4)
      // Fachada frontal (+z), dejando libre la columna del ascensor.
      if (Math.abs(x) < 0.5) continue
      q.identity()
      m4.compose(new THREE.Vector3(x, y, 1.605), q, s)
      if (Math.random() < 0.4) calidas.setMatrixAt(nc++, m4)
      else if (Math.random() < 0.5) frias.setMatrixAt(nf++, m4)
    }
  }
  calidas.count = nc
  frias.count = nf
  edificio.add(calidas, frias)

  // Ducto panorámico en la fachada frontal: rieles y vidrio.
  const zDucto = 1.95
  const riel = new THREE.CylinderGeometry(0.025, 0.025, alto + 0.6, 8)
  const matRiel = material({ color: 0xc8d0ea, metalness: 0.9, roughness: 0.3 })
  for (const [x, z] of [[-0.45, zDucto - 0.32], [0.45, zDucto - 0.32], [-0.45, zDucto + 0.32], [0.45, zDucto + 0.32]]) {
    const r = new THREE.Mesh(riel, matRiel)
    r.position.set(x, (alto + 0.6) / 2, z)
    edificio.add(r)
  }
  const ducto = new THREE.Mesh(new THREE.BoxGeometry(0.9, alto + 0.6, 0.64), material({ color: 0x9aa8d4, transparent: true, opacity: 0.08, depthWrite: false }))
  ducto.position.set(0, (alto + 0.6) / 2, zDucto)
  edificio.add(ducto)

  // Sala de máquinas en el techo.
  const maquinas = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.45, 0.9), material({ color: 0x20306a, metalness: 0.5, roughness: 0.4 }))
  maquinas.position.set(0, alto + 0.83, zDucto - 0.15)
  edificio.add(maquinas)

  // Cabina dorada con su propia luz.
  cabina = new THREE.Group()
  const cuerpo = new THREE.Mesh(new THREE.BoxGeometry(0.78, 0.64, 0.56), material({ color: 0xc99a2e, metalness: 0.85, roughness: 0.22, emissive: 0x5a3a00, emissiveIntensity: 0.45 }))
  const frente = new THREE.Mesh(new THREE.PlaneGeometry(0.6, 0.5), new THREE.MeshBasicMaterial({ color: 0xfdf0c0, transparent: true, opacity: 0.9 }))
  frente.position.z = 0.285
  const luz = new THREE.PointLight(ORO, 8, 3.5, 1.6)
  luz.position.z = 0.6
  cabina.add(cuerpo, frente, luz)
  cabina.position.set(0, 0.36, zDucto)
  edificio.add(cabina)

  // Cable que baja de la sala de máquinas a la cabina.
  cable = new THREE.Line(new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(0, alto + 0.6, zDucto), new THREE.Vector3(0, 0.7, zDucto)]), new THREE.LineBasicMaterial({ color: 0xc8d0ea, transparent: true, opacity: 0.7 }))
  edificio.add(cable)

  // Indicadores de piso al costado del ducto.
  indicadores = []
  const punto = new THREE.SphereGeometry(0.045, 12, 12)
  for (let i = 0; i < props.pisos; i++) {
    const m = new THREE.Mesh(punto, new THREE.MeshBasicMaterial({ color: 0x44579a }))
    m.position.set(0.62, i * ALTO_PISO + 0.4, zDucto + 0.34)
    edificio.add(m)
    indicadores.push(m)
  }

  // Anillos luminosos en el suelo y cuadrícula de la ciudad.
  for (const [r, op] of [[3.4, 0.5], [4.6, 0.25], [6.2, 0.12]]) {
    const anillo = new THREE.Mesh(new THREE.RingGeometry(r, r + 0.03, 96), new THREE.MeshBasicMaterial({ color: ORO, transparent: true, opacity: op, side: THREE.DoubleSide }))
    anillo.rotation.x = -Math.PI / 2
    escena.add(anillo)
  }
  const cuadricula = new THREE.GridHelper(40, 40, 0x20306a, 0x15214f)
  cuadricula.material.transparent = true
  cuadricula.material.opacity = 0.35
  escena.add(cuadricula)

  // Polvo de luces alrededor.
  const n = 500
  const pos = new Float32Array(n * 3)
  for (let i = 0; i < n; i++) {
    const r = 5 + Math.random() * 12
    const a = Math.random() * Math.PI * 2
    pos[i * 3] = Math.cos(a) * r
    pos[i * 3 + 1] = Math.random() * alto * 1.6
    pos[i * 3 + 2] = Math.sin(a) * r
  }
  const geo = new THREE.BufferGeometry()
  geo.setAttribute('position', new THREE.BufferAttribute(pos, 3))
  puntos = new THREE.Points(geo, new THREE.PointsMaterial({ color: 0xc8d0ea, size: 0.05, transparent: true, opacity: 0.7, depthWrite: false }))
  escena.add(puntos)
}

function pisoObjetivo(t) {
  if (props.progreso !== null) return Math.round(Math.min(1, Math.max(0, props.progreso)) * (props.pisos - 1))
  if (t >= siguienteViaje) {
    let nuevo = pisoAuto
    while (nuevo === pisoAuto) nuevo = Math.floor(Math.random() * props.pisos)
    pisoAuto = nuevo
    siguienteViaje = t + 3.2
  }
  return pisoAuto
}

function animar() {
  cuadro = requestAnimationFrame(animar)
  if (!visible) return
  const dt = Math.min(reloj.getDelta(), 0.05)
  const t = reloj.elapsedTime

  // Cabina: viaja al piso objetivo con aceleración y frenado suaves, como un ascensor real.
  const objetivo = pisoObjetivo(t) * ALTO_PISO + 0.36
  cabina.position.y = quieto ? objetivo : cabina.position.y + (objetivo - cabina.position.y) * Math.min(1, dt * 2.4)
  const p = cable.geometry.attributes.position
  p.setY(1, cabina.position.y + 0.32)
  p.needsUpdate = true

  const piso = Math.round((cabina.position.y - 0.36) / ALTO_PISO)
  if (piso !== pisoActual) {
    pisoActual = piso
    indicadores.forEach((m, i) => m.material.color.setHex(i === piso ? ORO : 0x44579a))
    emit('piso', piso + 1)
  }

  // Giro: lento por sí solo y siguiendo al mouse.
  raton.x += (raton.tx - raton.x) * Math.min(1, dt * 3)
  raton.y += (raton.ty - raton.y) * Math.min(1, dt * 3)
  edificio.rotation.y = (quieto ? 0 : t * 0.08) + raton.x * 0.55 - 0.35
  edificio.rotation.x = raton.y * 0.06
  if (!quieto) puntos.rotation.y = t * 0.02

  renderer.render(escena, camara)
}

function ajustar() {
  const { clientWidth: w, clientHeight: h } = contenedor.value
  if (!w || !h) return
  renderer.setSize(w, h, false)
  camara.aspect = w / h
  // En pantallas angostas la cámara se aleja para que entre todo el edificio.
  camara.zoom = w / h < 0.9 ? 0.85 : 1
  camara.updateProjectionMatrix()
}

function moverRaton(e) {
  raton.tx = (e.clientX / window.innerWidth) * 2 - 1
  raton.ty = (e.clientY / window.innerHeight) * 2 - 1
}

let observador, observadorVista
const cambiarVisibilidad = () => (visible = !document.hidden)

onMounted(() => {
  try {
    renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'low-power' })
  } catch {
    sinWebgl.value = true
    return
  }
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2))
  renderer.outputColorSpace = THREE.SRGBColorSpace
  renderer.domElement.setAttribute('aria-hidden', 'true')
  renderer.domElement.className = 'block h-full w-full'
  contenedor.value.appendChild(renderer.domElement)

  construir()
  ajustar()
  observador = new ResizeObserver(ajustar)
  observador.observe(contenedor.value)
  observadorVista = new IntersectionObserver(([e]) => (visible = e.isIntersecting && !document.hidden))
  observadorVista.observe(contenedor.value)
  document.addEventListener('visibilitychange', cambiarVisibilidad)
  window.addEventListener('pointermove', moverRaton, { passive: true })
  animar()
})

onBeforeUnmount(() => {
  cancelAnimationFrame(cuadro)
  observador?.disconnect()
  observadorVista?.disconnect()
  document.removeEventListener('visibilitychange', cambiarVisibilidad)
  window.removeEventListener('pointermove', moverRaton)
  escena?.traverse((o) => {
    o.geometry?.dispose()
    const mats = Array.isArray(o.material) ? o.material : o.material ? [o.material] : []
    mats.forEach((m) => m.dispose())
  })
  renderer?.dispose()
})
</script>

<template>
  <div ref="contenedor" class="relative h-full w-full">
    <!-- Respaldo sin WebGL: el mismo ambiente, sin la escena. -->
    <div v-if="sinWebgl" class="absolute inset-0 bg-[radial-gradient(circle_at_60%_40%,rgba(226,177,59,0.25),transparent_55%),radial-gradient(circle_at_30%_70%,rgba(106,125,184,0.25),transparent_60%)]" aria-hidden="true" />
  </div>
</template>
