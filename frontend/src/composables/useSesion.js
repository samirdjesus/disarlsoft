import { TOKEN_EMITIDO_KEY } from '@/api/http'
import { useAuthStore } from '@/stores/auth'

const ACTIVIDAD_KEY = 'disarlsoft.actividad'
const LIMITE_INACTIVIDAD_MS = 15 * 60 * 1000 // a los 15 minutos sin actividad se pide iniciar sesión
const RENOVAR_CADA_MS = 5 * 60 * 1000 // mientras hay actividad, el token se renueva cada 5 minutos
const REVISAR_CADA_MS = 15 * 1000
const EVENTOS = ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart']

// Sesión deslizante: el token del servidor dura 15 minutos y se renueva solo mientras
// la persona trabaja. La actividad se guarda en localStorage para que varias pestañas
// abiertas cuenten como una sola sesión.
export function useSesion() {
  const auth = useAuthStore()
  let temporizador = null
  let ultimaEscritura = 0
  let renovando = false

  const ultimaActividad = () => Number(localStorage.getItem(ACTIVIDAD_KEY)) || 0
  const tokenEmitidoEn = () => Number(localStorage.getItem(TOKEN_EMITIDO_KEY)) || 0

  function marcarActividad() {
    const ahora = Date.now()
    if (ahora - ultimaEscritura < 5000) return // basta con anotar la actividad cada 5 segundos
    ultimaEscritura = ahora
    localStorage.setItem(ACTIVIDAD_KEY, String(ahora))
  }

  async function revisar() {
    const ahora = Date.now()

    if (ahora - ultimaActividad() >= LIMITE_INACTIVIDAD_MS) {
      auth.cerrarSesion('expirada')
      return
    }

    const huboActividadNueva = ultimaActividad() > tokenEmitidoEn()
    const tocaRenovar = ahora - tokenEmitidoEn() >= RENOVAR_CADA_MS

    if (!renovando && huboActividadNueva && tocaRenovar) {
      renovando = true
      try {
        await auth.refrescarToken()
      } catch {
        // Si el servidor responde 401, el interceptor ya cierra la sesión
      } finally {
        renovando = false
      }
    }
  }

  function iniciar() {
    marcarActividad()
    EVENTOS.forEach((evento) => window.addEventListener(evento, marcarActividad, { passive: true }))
    document.addEventListener('visibilitychange', revisar) // al volver a la pestaña, revisa de inmediato
    temporizador = setInterval(revisar, REVISAR_CADA_MS)
  }

  function detener() {
    EVENTOS.forEach((evento) => window.removeEventListener(evento, marcarActividad))
    document.removeEventListener('visibilitychange', revisar)
    clearInterval(temporizador)
  }

  return { iniciar, detener }
}