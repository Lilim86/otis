<script setup>
// Íconos de trazo (24×24) para el menú, las tarjetas y las acciones. Uso: <Icono nombre="edificio" class="size-5" />
defineProps({ nombre: { type: String, required: true } })
const TRAZOS = {
  inicio: 'M3 10.5 12 3l9 7.5M5 9v11h5v-6h4v6h5V9',
  reportes: 'M4 20V10m6 10V4m6 16v-7m4 7H2',
  comercial: 'M9 6V4.5A1.5 1.5 0 0 1 10.5 3h3A1.5 1.5 0 0 1 15 4.5V6M3 8.5A1.5 1.5 0 0 1 4.5 7h15A1.5 1.5 0 0 1 21 8.5v10a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5ZM3 12.5h18',
  tecnico: 'M14.7 6.3a4 4 0 0 0-5.4 5.2L3.5 17.3a1.4 1.4 0 0 0 2 2l5.8-5.8a4 4 0 0 0 5.2-5.4l-2.4 2.4-2.1-.6-.6-2.1Z',
  almacenes: 'M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5ZM3.5 7.5 12 12l8.5-4.5M12 12v9',
  financiero: 'M3 6.5h18v11H3ZM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5ZM6 9.5v.01M18 14.5v.01',
  rrhh: 'M16 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 17.5V19M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM20 19v-1.5a3.5 3.5 0 0 0-2.5-3.3M15.5 4.2a3.5 3.5 0 0 1 0 6.6',
  secretaria: 'M4 6.5A1.5 1.5 0 0 1 5.5 5h13A1.5 1.5 0 0 1 20 6.5v12a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18.5ZM4 10h16M8 3v4m8-4v4',
  planificacion: 'M9 4 3 6.5v13.5l6-2.5 6 2.5 6-2.5V4l-6 2.5ZM9 4v13.5m6-11V20',
  seguridad: 'M12 3 4.5 6v5.5c0 4.4 3.1 8.2 7.5 9.5 4.4-1.3 7.5-5.1 7.5-9.5V6ZM9 12l2 2 4-4',
  edificio: 'M5 21V4.5A1.5 1.5 0 0 1 6.5 3h7A1.5 1.5 0 0 1 15 4.5V21m0-11h3.5A1.5 1.5 0 0 1 20 11.5V21M3 21h18M8.5 7h3m-3 4h3m-3 4h3',
  ascensor: 'M5 3h14v18H5ZM12 3v18M8.5 9.5 10 8l1.5 1.5m5 4L15 15l-1.5-1.5',
  contrato: 'M7 3h7l5 5v12.5A.5.5 0 0 1 18.5 21h-11.5A1 1 0 0 1 6 20V4a1 1 0 0 1 1-1Zm7 0v5h5M9 13h6m-6 4h4',
  dolar: 'M12 3v18m4-14.5c-.8-1-2.2-1.5-4-1.5-2.5 0-4 1.2-4 3s1.5 2.6 4 3.2 4 1.4 4 3.3-1.6 3-4 3c-1.9 0-3.4-.6-4.2-1.7',
  alerta: 'M12 9v4m0 3.5v.01M10.3 4.2 2.8 17.5A2 2 0 0 0 4.5 20.5h15a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0Z',
  reloj: 'M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
  buscar: 'm20 20-4.2-4.2M11 18a7 7 0 1 1 0-14 7 7 0 0 1 0 14Z',
  mas: 'M12 5v14m-7-7h14',
  check: 'm5 12.5 4.5 4.5L19 7.5',
  caja: 'M20 7.5v9L12 21l-8-4.5v-9L12 3ZM12 12l8-4.5M12 12 4 7.5M12 12v9',
  grafico: 'M4 19h16M7 15.5v-4m5 4V7m5 8.5v-6',
  filtro: 'M4 5h16l-6 7.5V19l-4 1.5v-8Z',
  ordenar: 'm8 9 4-4 4 4m0 6-4 4-4-4',
  arriba: 'm7 14 5-5 5 5',
  abajo: 'm7 10 5 5 5-5',
  cerrar: 'm6 6 12 12M18 6 6 18',
  mano: 'M7 11V5.5a1.5 1.5 0 0 1 3 0V11m0-1V4.5a1.5 1.5 0 0 1 3 0V11m0-.5v-4a1.5 1.5 0 0 1 3 0V13c0 4.4-2.5 8-7 8-3 0-4.2-1.5-6-4.5l-1.3-2.2a1.4 1.4 0 0 1 2.3-1.6L7 14',
}
</script>

<template>
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path :d="TRAZOS[nombre] ?? TRAZOS.caja" />
  </svg>
</template>
