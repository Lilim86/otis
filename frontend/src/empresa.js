/**
 * Datos públicos de la empresa para la portada y el login. Son los mismos que usa el backend como emisor
 * de facturas y recibos (config/sofia.php → emisor); si cambian allá, cambiarlos aquí.
 */
export const empresa = {
  nombre: 'CGI Ltda. – OTIS',
  razonSocial: 'Compañía Comercial General Industrial Limitada',
  nit: '1018533029',
  actividad: 'Venta, instalación y mantenimiento de ascensores',
  direccion: 'Calle Reyes Ortiz Nº 73, esq. Federico Suazo · Edificio Torres Gundlach, Torre Oeste, piso 15 · Zona Central',
  ciudad: 'La Paz, Bolivia',
  telefono: '2337676',
  // Oficina central: punto de partida de las rutas de técnicos y cobradores.
  mapa: 'https://www.google.com/maps/search/?api=1&query=-16.5008,-68.1302',
}

/** Zonas de La Paz donde están los edificios que atiende el sistema. */
export const zonas = ['Centro', 'Sopocachi', 'San Jorge', 'Bajo Llojeta', 'Calacoto', 'Irpavi', 'Bajo Següencoma', 'Achumani', 'El Prado']
