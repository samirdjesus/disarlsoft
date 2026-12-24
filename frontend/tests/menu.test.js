import test from 'node:test'
import assert from 'node:assert/strict'
import { MENU, abiertosIniciales, accesosRapidos, grupoDeRuta, menuVisible } from '../src/config/menu.js'
import { ICONOS } from '../src/components/ui/iconos.js'

// Cajero: solo vender y ver ventas
const cajero = (modulo, accion) => modulo === 'ventas' && ['ver', 'crear'].includes(accion)
const admin = () => true

test('cada grupo y cada entrada tiene un ícono que existe', () => {
  for (const g of MENU) {
    assert.ok(ICONOS[g.icono], `grupo ${g.grupo}: ícono ${g.icono}`)
    for (const item of g.items) assert.ok(ICONOS[item.icono], `${g.grupo} › ${item.nombre}: ícono ${item.icono}`)
  }
  for (const [nombre, trazos] of Object.entries(ICONOS)) {
    assert.ok(trazos.length > 0 && trazos.every((d) => typeof d === 'string' && /^M/.test(d)), `ícono ${nombre}`)
  }
})

test('las rutas del menú no se repiten', () => {
  const rutas = MENU.flatMap((g) => g.items.map((i) => i.ruta))
  assert.equal(new Set(rutas).size, rutas.length)
})

test('solo se ve lo permitido y sin grupos vacíos', () => {
  const grupos = menuVisible(MENU, cajero)
  assert.deepEqual(grupos.map((g) => g.grupo), ['Ventas'])
  assert.deepEqual(grupos[0].items.map((i) => i.nombre), ['Vender', 'Ventas realizadas'])
  assert.equal(menuVisible(MENU, admin).length, MENU.length)
  assert.deepEqual(menuVisible(MENU, () => false), [])
})

test('grupo de la pantalla abierta', () => {
  const grupos = menuVisible(MENU, admin)
  assert.equal(grupoDeRuta(grupos, '/inventario/tomas'), 'Inventario')
  assert.equal(grupoDeRuta(grupos, '/ventas'), 'Ventas')
  assert.equal(grupoDeRuta(grupos, '/'), null)
})

test('grupos abiertos al entrar', () => {
  const todos = menuVisible(MENU, admin)
  assert.deepEqual(abiertosIniciales(todos, null, null), [], 'muchos grupos: cerrados en Inicio')
  assert.deepEqual(abiertosIniciales(todos, null, 'Compras'), ['Compras'], 'se abre el de la pantalla actual')
  assert.deepEqual(abiertosIniciales(todos, ['Informes', 'Ya no existe'], 'Compras'), ['Informes', 'Compras'], 'se respeta lo guardado')
  assert.deepEqual(abiertosIniciales(menuVisible(MENU, cajero), null, null), ['Ventas'], 'pocos grupos: abiertos')
  assert.deepEqual(abiertosIniciales(todos, 'basura', null), [], 'lo guardado dañado no rompe')
})

test('accesos rápidos según permisos', () => {
  assert.deepEqual(accesosRapidos(MENU, cajero).map((a) => a.nombre), ['Vender', 'Ventas realizadas'])
  const deAdmin = accesosRapidos(MENU, admin)
  assert.ok(deAdmin.length >= 6 && deAdmin.every((a) => a.grupo && a.icono))
})
