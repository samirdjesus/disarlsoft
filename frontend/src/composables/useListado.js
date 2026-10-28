import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import http, { mensajeError } from '@/api/http'

// Listado paginado con filtros, reutilizable por todos los módulos.
// Espera la respuesta paginada de Laravel: { data, last_page, total }.
export function useListado(ruta, filtrosIniciales = {}, porPagina = 20) {
  const filas = ref([])
  const pagina = ref(1)
  const ultimaPagina = ref(1)
  const total = ref(0)
  const cargando = ref(false)
  const error = ref('')
  const filtros = reactive({ ...filtrosIniciales })

  let temporizador = null
  let consultaVigente = 0

  async function cargar() {
    const consulta = ++consultaVigente
    cargando.value = true
    error.value = ''

    // Los filtros vacíos no se envían
    const params = { per_page: porPagina, page: pagina.value }
    for (const [clave, valor] of Object.entries(filtros)) {
      if (valor !== '' && valor !== null && valor !== undefined) params[clave] = valor
    }

    try {
      const { data } = await http.get(ruta, { params })
      if (consulta !== consultaVigente) return // llegó una respuesta vieja: se descarta
      filas.value = data.data
      ultimaPagina.value = data.last_page
      total.value = data.total
    } catch (e) {
      if (consulta === consultaVigente) error.value = mensajeError(e)
    } finally {
      if (consulta === consultaVigente) cargando.value = false
    }
  }

  // Un filtro cambió: se vuelve a la primera página
  function aplicarFiltros() {
    clearTimeout(temporizador)
    pagina.value = 1
    return cargar()
  }

  // Para el cuadro de búsqueda: espera a que la persona deje de escribir
  function buscarConRetraso() {
    clearTimeout(temporizador)
    temporizador = setTimeout(aplicarFiltros, 350)
  }

  function irA(numero) {
    pagina.value = numero
    return cargar()
  }

  onMounted(cargar)
  onBeforeUnmount(() => clearTimeout(temporizador))

  return { filas, pagina, ultimaPagina, total, cargando, error, filtros, cargar, aplicarFiltros, buscarConRetraso, irA }
}