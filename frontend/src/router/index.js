import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { MENU } from '@/config/menu'

const EstadoView = () => import('@/modules/shared/EstadoView.vue')

// Pantallas ya construidas: ruta → componente. Cada módulo nuevo se registra aquí.
// Las rutas del menú que no están en esta lista muestran el aviso "en construcción".
const IMPLEMENTADAS = {
  '/ventas': () => import('@/modules/ventas/VentasView.vue'),
  '/ventas/vender': () => import('@/modules/ventas/VenderView.vue'),
  '/ventas/transferencias': () => import('@/modules/ventas/PagosTransferenciaView.vue'),
  '/compras/ordenes': () => import('@/modules/compras/OrdenesView.vue'),
  '/compras/facturas': () => import('@/modules/compras/FacturasView.vue'),
  '/compras/recibir': () => import('@/modules/compras/RecibirView.vue'),
  '/compras/novedades': () => import('@/modules/compras/NovedadesView.vue'),
  '/inventario': () => import('@/modules/inventario/ExistenciasView.vue'),
  '/inventario/movimientos': () => import('@/modules/inventario/MovimientosView.vue'),
  '/inventario/tomas': () => import('@/modules/inventario/TomasView.vue'),
  '/inventario/ajustes': () => import('@/modules/inventario/AjustesView.vue'),
  '/inventario/traslados': () => import('@/modules/traslados/TrasladosView.vue'),
  '/inventario/embalajes': () => import('@/modules/embalajes/EmbalajesView.vue'),
  '/devoluciones/proveedores': () => import('@/modules/devoluciones/DevolucionesProveedorView.vue'),
  '/devoluciones/clientes': () => import('@/modules/devoluciones/DevolucionesClienteView.vue'),
  '/informes/ventas': () => import('@/modules/informes/InformeView.vue'),
  '/informes/compras': () => import('@/modules/informes/InformeView.vue'),
  '/informes/devoluciones': () => import('@/modules/informes/InformeView.vue'),
  '/informes/traslados': () => import('@/modules/informes/InformeView.vue'),
  '/informes/inventario': () => import('@/modules/informes/InformeView.vue'),
  '/informes/transferencias': () => import('@/modules/informes/InformeView.vue'),
  '/admin/productos': () => import('@/modules/productos/ProductosView.vue'),
  '/admin/marcas': () => import('@/modules/marcas/MarcasView.vue'),
  '/admin/lineas': () => import('@/modules/lineas/LineasView.vue'),
  '/admin/proveedores': () => import('@/modules/proveedores/ProveedoresView.vue'),
  '/admin/clientes': () => import('@/modules/clientes/ClientesView.vue'),
  '/admin/almacenes': () => import('@/modules/usuarios/AlmacenesView.vue'),
  '/admin/usuarios': () => import('@/modules/usuarios/UsuariosView.vue'),
  '/admin/roles': () => import('@/modules/usuarios/RolesView.vue'),
}

const rutasDelMenu = MENU.flatMap((grupo) => grupo.items).map((item) => ({
  path: item.ruta,
  component: IMPLEMENTADAS[item.ruta] ?? EstadoView,
  meta: {
    modulo: item.modulo,
    accion: item.accion ?? 'ver',
    titulo: item.nombre,
    estado: IMPLEMENTADAS[item.ruta] ? null : 'construccion',
  },
}))

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('@/modules/auth/LoginView.vue'),
      meta: { publica: true, titulo: 'Iniciar sesión' },
    },
    {
      path: '/',
      component: () => import('@/layouts/AppLayout.vue'),
      children: [
        { path: '', name: 'inicio', component: () => import('@/modules/inicio/InicioView.vue'), meta: { titulo: 'Inicio' } },
        ...rutasDelMenu,
        { path: 'sin-acceso', name: 'sin-acceso', component: EstadoView, meta: { estado: 'sin-acceso', titulo: 'Sin acceso' } },
        { path: ':pathMatch(.*)*', name: 'no-encontrada', component: EstadoView, meta: { estado: 'no-encontrada', titulo: 'Página no encontrada' } },
      ],
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (to.meta.publica) {
    return to.name === 'login' && auth.autenticado ? { name: 'inicio' } : true
  }

  if (!auth.autenticado) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  // Al recargar la página se confirma el token con el servidor y se traen los permisos al día
  if (!auth.sesionVerificada) {
    try {
      await auth.cargarSesion()
    } catch (error) {
      // Si el token venció, el interceptor ya cerró la sesión; si el servidor no responde, se vuelve al login
      return { name: 'login', query: error.response?.status === 401 ? { expirada: 1 } : {} }
    }
  }

  if (to.meta.modulo && !auth.can(to.meta.modulo, to.meta.accion)) {
    return { name: 'sin-acceso' }
  }

  return true
})

router.afterEach((to) => {
  document.title = to.meta.titulo ? `${to.meta.titulo} - Disarlsoft` : 'Disarlsoft'
})

export default router