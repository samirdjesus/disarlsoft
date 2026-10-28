import { ref, watch } from 'vue'
import { defineStore } from 'pinia'
import http from '@/api/http'
import { useAuthStore } from '@/stores/auth'

// Catálogos que alimentan listas desplegables en varios módulos.
// Se piden una sola vez y solo si el usuario tiene permiso para verlos.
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
  const cargados = new Set()

  async function cargar(...nombres) {
    await Promise.all(
      nombres.map(async (nombre) => {
        const fuente = fuentes[nombre]
        if (cargados.has(nombre) || !auth.can(fuente.modulo, 'ver')) return

        const { data } = await http.get(fuente.ruta, { params: fuente.params })
        fuente.destino.value = data.data ?? data // algunos endpoints paginan y otros no
        cargados.add(nombre)
      }),
    )
  }

  // Tras crear o editar un registro del catálogo, se vuelve a pedir la próxima vez
  function invalidar(nombre) {
    cargados.delete(nombre)
  }

  function reiniciar() {
    marcas.value = []
    lineas.value = []
    proveedores.value = []
    cargados.clear()
  }

  // Al cerrar sesión no debe quedar nada en memoria para la siguiente persona
  watch(() => auth.autenticado, (autenticado) => {
    if (!autenticado) reiniciar()
  })

  return { marcas, lineas, proveedores, cargar, invalidar }
})