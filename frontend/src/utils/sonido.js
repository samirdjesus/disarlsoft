// Sonidos de aviso generados en el navegador (Web Audio), sin archivos de audio.
// El navegador solo deja sonar después de que la persona interactuó con la página; en caja eso ya
// pasó (escaneó, cobró), así que el aviso suena. Si el navegador no lo permite, no pasa nada.

let contexto = null

function obtenerContexto() {
  const Contexto = globalThis.AudioContext ?? globalThis.webkitAudioContext
  if (!Contexto) return null
  contexto ??= new Contexto()
  if (contexto.state === 'suspended') contexto.resume().catch(() => {})
  return contexto
}

// Una nota corta con subida y caída suaves (sin "clic")
function nota(ctx, frecuencia, inicio, duracion, volumen = 0.25) {
  const osc = ctx.createOscillator()
  const ganancia = ctx.createGain()
  osc.type = 'sine'
  osc.frequency.value = frecuencia
  ganancia.gain.setValueAtTime(0.0001, inicio)
  ganancia.gain.exponentialRampToValueAtTime(volumen, inicio + 0.02)
  ganancia.gain.exponentialRampToValueAtTime(0.0001, inicio + duracion)
  osc.connect(ganancia).connect(ctx.destination)
  osc.start(inicio)
  osc.stop(inicio + duracion + 0.05)
}

/** Transferencia recibida y validada: tres notas que suben (do, mi, sol), claras sobre el ruido de la tienda. */
export function sonarPagoValidado() {
  try {
    const ctx = obtenerContexto()
    if (!ctx) return
    const t = ctx.currentTime + 0.05
    nota(ctx, 1046.5, t, 0.18)
    nota(ctx, 1318.5, t + 0.15, 0.18)
    nota(ctx, 1568, t + 0.3, 0.45)
  } catch {
    // Sin audio disponible: el aviso en pantalla sigue
  }
}

/** Prepara el audio con un gesto de la persona (por ejemplo, al cobrar), para que el aviso pueda sonar luego. */
export function prepararSonido() {
  try {
    obtenerContexto()
  } catch {
    // nada
  }
}
