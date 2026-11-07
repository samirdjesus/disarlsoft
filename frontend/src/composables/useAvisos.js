import { onBeforeUnmount, ref } from 'vue'

// Mensaje de confirmación que desaparece solo, más un lugar para errores de acciones puntuales.
export function useAvisos(duracionMs = 5000) {
  const aviso = ref('')
  const errorAccion = ref('')
  let temporizador = null

  function avisar(texto) {
    aviso.value = texto
    clearTimeout(temporizador)
    temporizador = setTimeout(() => (aviso.value = ''), duracionMs)
  }

  onBeforeUnmount(() => clearTimeout(temporizador))

  return { aviso, errorAccion, avisar }
}