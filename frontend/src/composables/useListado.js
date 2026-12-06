import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import http, { mensajeError } from '@/api/http'

// Listado paginado con filtros, reutilizable por todos los módulos.
// Espera la respuesta paginada de Laravel: { data, last_page, total }.
// `ruta` puede ser un texto o una función que la arma en cada consulta (p. ej. según el almacén);
// si la función devuelve null, no se consulta.
// `opciones.inmediato = false` evita la primera consulta al montar.
export function useListado(ruta, filtrosIniciales = {}, porPagina = 20, opciones = {}) {
  const { inmediato = true } = opciones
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
    const url = typeof ruta === 'function' ? ruta() : ruta
    if (!url) {
      filas.value = []
      total.value = 0
      ultimaPagina.value = 1
      cargando.value = false
      return
    }
    cargando.value = true
    error.value = ''

    // Los filtros vacíos no se envían
    const params = { per_page: porPagina, page: pagina.value }
    for (const [clave, valor] of Object.entries(filtros)) {
      if (valor !== '' && valor !== null && valor !== undefined) params[clave] = valor
    }

    try {
      const { data } = await http.get(url, { params })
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

  if (inmediato) onMounted(cargar)
  onBeforeUnmount(() => clearTimeout(temporizador))

  return { filas, pagina, ultimaPagina, total, cargando, error, filtros, cargar, aplicarFiltros, buscarConRetraso, irA }
}