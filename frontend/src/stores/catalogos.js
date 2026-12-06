import { ref, watch } from 'vue'
import { defineStore } from 'pinia'
import http from '@/api/http'
import { useAuthStore } from '@/stores/auth'

// Listas que alimentan los desplegables de varios módulos (proveedores, marcas, líneas).
// Solo se piden si el usuario tiene permiso para verlas.
//
// Se reutilizan durante un minuto para no pedirlas en cada pantalla; pasado ese tiempo se
// vuelven a pedir, así lo que otra persona (u otra pantalla) acaba de crear aparece sin
// recargar la página. Una lista vacía nunca se guarda: si todavía no hay nada, se vuelve a pedir.
const VIGENCIA_MS = 60 * 1000

export const useCatalogosStore = defineStore('catalogos', () => {
  const auth = useAuthStore()

  const marcas = ref([])
  const lineas = ref([])
  const proveedores = ref([])

  const fuentes = {
    marcas: { modulo: 'marcas', ruta: 'marcas', params: {}, destino: marcas },
    lineas: { modulo: 'lineas', ruta: 'lineas', params: {}, destino: lineas },
    proveedores: { modulo: 'proveedores', ruta: 'proveedores', params: { per_page: 500, activo: 1 }, destino: proveedores },
  }

  // Quien maneja productos pero no ve la pantalla de Proveedores igual necesita la lista para el
  // formulario: se usa el catálogo liviano de proveedores activos (id, nombre, NIT)
  const RESPALDO = {
    proveedores: { modulo: 'productos', ruta: 'compras/proveedores', params: {} },
  }
  const pedidoEn = new Map() // nombre → momento en que se pidió con datos

  async function pedir(nombres, forzar) {
    await Promise.all(
      nombres.map(async (nombre) => {
        let fuente = fuentes[nombre]
        if (!auth.can(fuente.modulo, 'ver')) {
          const respaldo = RESPALDO[nombre]
          if (!respaldo || !auth.can(respaldo.modulo, 'ver')) return
          fuente = { ...fuente, ...respaldo }
        }

        const vigente = Date.now() - (pedidoEn.get(nombre) ?? 0) < VIGENCIA_MS
        if (!forzar && vigente) return

        const { data } = await http.get(fuente.ruta, { params: fuente.params })
        fuente.destino.value = data.data ?? data // algunos endpoints paginan y otros no

        if (fuente.destino.value.length > 0) pedidoEn.set(nombre, Date.now())
      }),
    )
  }

  // Usa lo que ya está pedido si sigue vigente
  const cargar = (...nombres) => pedir(nombres, false)

  // Pide siempre al servidor (por ejemplo, al abrir un formulario)
  const recargar = (...nombres) => pedir(nombres, true)

  // Tras crear o editar un registro, la próxima consulta lo trae de nuevo
  function invalidar(nombre) {
    pedidoEn.delete(nombre)
  }

  function reiniciar() {
    marcas.value = []
    lineas.value = []
    proveedores.value = []
    pedidoEn.clear()
  }

  // Al cerrar sesión no debe quedar nada en memoria para la siguiente persona
  watch(() => auth.autenticado, (autenticado) => {
    if (!autenticado) reiniciar()
  })

  return { marcas, lineas, proveedores, cargar, recargar, invalidar }
})