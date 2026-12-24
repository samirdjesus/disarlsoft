// Íconos del sistema: trazos SVG propios en una cuadrícula de 24×24 (línea, sin relleno).
// Cada ícono es una lista de trazos `d` de <path>. Se dibujan con <Icono nombre="…" />.

// Círculo como trazo (centro x, y y radio)
const circulo = (x, y, r) => `M${x - r} ${y}a${r} ${r} 0 1 0 ${2 * r} 0a${r} ${r} 0 1 0 ${-2 * r} 0`

export const ICONOS = {
  // Generales
  casa: ['M3 10.5 12 3l9 7.5', 'M5 9.5V21h14V9.5', 'M10 21v-6h4v6'],
  menu: ['M4 7h16', 'M4 12h16', 'M4 17h16'],
  flecha: ['M9 6l6 6-6 6'],
  contraer: ['M3 4h18v16H3z', 'M9 4v16', 'M16 9l-3 3 3 3'],
  expandir: ['M3 4h18v16H3z', 'M9 4v16', 'M13 9l3 3-3 3'],
  salir: ['M15 4h4v16h-4', 'M10 8l-4 4 4 4', 'M6 12h10'],

  // Ventas
  ventas: ['M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L21 8H6.2', circulo(9.5, 20, 1.3), circulo(17.5, 20, 1.3)],
  vender: ['M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L21 8H6.2', circulo(9.5, 20, 1.3), circulo(17.5, 20, 1.3), 'M13 9v4', 'M11 11h4'],
  recibo: ['M6 3h12v18l-3-2-3 2-3-2-3 2z', 'M9 8h6', 'M9 12h6', 'M9 16h3'],
  transferencia: ['M4 8h14', 'M14 4l4 4-4 4', 'M20 16H6', 'M10 12l-4 4 4 4'],

  // Compras
  compras: ['M2 5h11v11H2z', 'M13 9h4l4 4v3h-8', circulo(6, 18, 2), circulo(17, 18, 2)],
  orden: ['M9 3h6v3H9z', 'M9 4.5H6V21h12V4.5h-3', 'M9 11h6', 'M9 15h6'],
  factura: ['M14 3H6v18h12V7z', 'M14 3v4h4', 'M9 12h6', 'M9 16h6'],
  recibir: ['M4 13v7h16v-7', 'M12 3v11', 'M8 10l4 4 4-4'],
  alerta: ['M12 3 2 20h20z', 'M12 10v4', 'M12 17h.01'],

  // Inventario
  caja: ['M3 7.5 12 3l9 4.5-9 4.5z', 'M3 7.5V17l9 4.5 9-4.5V7.5', 'M12 12v9.5'],
  movimientos: ['M7 4v16', 'M3 8l4-4 4 4', 'M17 20V4', 'M13 16l4 4 4-4'],
  escaner: ['M3 7V4h3', 'M18 4h3v3', 'M21 17v3h-3', 'M6 20H3v-3', 'M7 8v8', 'M10 8v8', 'M13 8v8', 'M17 8v8'],
  ajustes: ['M4 6h10', 'M18 6h2', circulo(16, 6, 2), 'M4 12h2', 'M10 12h10', circulo(8, 12, 2), 'M4 18h12', circulo(18, 18, 2)],
  embalaje: ['M3 12h8v8H3z', 'M13 12h8v8h-8z', 'M8 4h8v8H8z'],
  traslado: ['M2 5h11v11H2z', 'M13 9h4l4 4v3h-8', circulo(6, 18, 2), circulo(17, 18, 2), 'M5 10.5h5', 'M8 8.5l2 2-2 2'],

  // Devoluciones
  devoluciones: ['M9 14 4 9l5-5', 'M4 9h11a5 5 0 0 1 0 10h-3'],
  devolucionProveedor: ['M3 7.5 12 3l9 4.5-9 4.5z', 'M3 7.5V17l9 4.5 9-4.5V7.5', 'M12 12v9.5', 'M9 8.5 6.5 7'],
  devolucionCliente: [circulo(9, 7, 3.5), 'M3 20c0-3.3 2.7-6 6-6', 'M17 12l-3 3 3 3', 'M14 15h4a3 3 0 0 1 0 6h-1'],

  // Informes
  informes: ['M4 4v16h16', 'M8 16v-4', 'M12 16V8', 'M16 16v-6'],
  tendencia: ['M3 17l6-6 4 4 8-8', 'M15 7h6v6'],
  barras: ['M3 20h18', 'M6 20V11', 'M11 20V5', 'M16 20v-6'],

  // Administración
  administracion: ['M3 7h18v13H3z', 'M8 7V4h8v3', 'M3 12h18', 'M11 12v2h2v-2'],
  etiqueta: ['M3 3h8l10 10-8 8L3 11z', circulo(7.5, 7.5, 1.3)],
  marca: ['M6 3h12v18l-6-4-6 4z'],
  capas: ['M12 3 2 8l10 5 10-5z', 'M2 13l10 5 10-5'],
  fabrica: ['M2 21h20', 'M3 21V10l6 4v-4l6 4V4h5v17'],
  clientes: [circulo(9, 8, 3.5), 'M2 20c0-3.9 3.1-7 7-7s7 3.1 7 7', 'M16 4.5a3.5 3.5 0 0 1 0 7', 'M18 13.5c2.4.8 4 3.1 4 6.5'],
  almacen: ['M3 9l1.5-5h15L21 9', 'M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0', 'M5 12v9h14v-9', 'M10 21v-5h4v5'],
  usuario: [circulo(12, 8, 4), 'M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8'],
  escudo: ['M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z', 'M9 12l2 2 4-4'],
}
