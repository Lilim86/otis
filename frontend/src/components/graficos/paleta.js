// Colores de las series de los gráficos (validados para el fondo nocturno del sistema: contraste y daltonismo).
// Se asignan siempre en este orden; a partir de la 5.ª serie todo se junta en «Otros» (gris).
export const SERIES = ['#c4952a', '#7c93e6', '#0f9e8f', '#b77cf0']
export const OTROS = '#5d6688'

export const bs = (n) => new Intl.NumberFormat('es-BO', { style: 'currency', currency: 'BOB', maximumFractionDigits: 0 }).format(n ?? 0)
export const bsCorto = (n) => (Math.abs(n) >= 1e6 ? `${(n / 1e6).toFixed(1)} M` : Math.abs(n) >= 1e3 ? `${Math.round(n / 1e3)} mil` : String(Math.round(n ?? 0)))
export const entero = (n) => new Intl.NumberFormat('es-BO').format(n ?? 0)

// «2026-12» → «dic 26»
export const mesCorto = (m) => {
  const [a, mm] = String(m).split('-').map(Number)
  return `${new Date(a, mm - 1, 1).toLocaleDateString('es-BO', { month: 'short' }).replace('.', '')} ${String(a).slice(2)}`
}

// Dona: las 4 categorías mayores con color propio; el resto, «Otros».
export function plegar(items, max = 4) {
  const orden = [...items].sort((a, b) => b.n - a.n)
  const top = orden.slice(0, max).map((it, i) => ({ ...it, color: SERIES[i] }))
  const resto = orden.slice(max)
  if (resto.length) top.push({ etiqueta: 'Otros', n: resto.reduce((s, x) => s + x.n, 0), color: OTROS, valores: resto.map((r) => r.valor) })
  return top
}
