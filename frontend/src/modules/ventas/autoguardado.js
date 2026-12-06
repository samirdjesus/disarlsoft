// Guardado automático del borrador de UNA venta (también lo usa Traslados, pasando `serializar`,
// `vacio` e `idDe` propios). Es lo que protege la venta si se va la luz:
// cada cambio llega a la base de datos segundos después, sin que el cajero haga nada.
//
// Garantías:
//  - Varios cambios seguidos se juntan en un solo guardado (espera corta).
//  - Nunca hay dos peticiones a la vez para la misma venta. Importa porque la primera crea el
//    borrador y devuelve su id; si salieran dos juntas se crearían dos borradores.
//  - Si algo cambia mientras se guarda, se guarda otra vez al terminar, con el id ya conocido.
//  - Sin conexión o error del servidor: reintenta solo, con pausas crecientes, sin perder nada.
//  - Si el servidor rechaza los datos (producto desactivado, por ejemplo) no reintenta: avisa, y
//    el siguiente cambio del cajero lo vuelve a intentar.
//  - Si el borrador ya no existe o ya fue cobrado (otra pestaña) se detiene y avisa: no lo
//    vuelve a crear, para no duplicar una venta cobrada.
//  - Un carrito que queda vacío elimina el borrador del servidor.
//
// Estados: 'guardado' | 'pendiente' | 'guardando' | 'error' | 'rechazado' | 'perdido'

import { aPayload, estaVacia } from './carrito.js'

const PAUSAS_REINTENTO = [2000, 5000, 10000, 30000] // la última se repite

// transitorio: vale la pena reintentar · rechazado: los datos no sirven · perdido: el borrador ya no existe
export function clasificarError(e) {
  const status = e?.response?.status
  if (!status) return 'transitorio' // sin respuesta: red caída, servidor apagado
  if (status === 401 || status === 408 || status === 429 || status >= 500) return 'transitorio'
  // El servidor responde 422 sin 'errors' cuando el borrador no existe o ya fue cobrado
  if (status === 403 || (status === 422 && !e.response.data?.errors)) return 'perdido'
  return 'rechazado'
}

function mensajeDe(e) {
  const data = e?.response?.data
  const primero = data?.errors ? Object.values(data.errors).flat()[0] : null
  return primero ?? data?.message ?? 'No se pudo guardar la venta.'
}

export function crearAutoguardado({
  guardar, //   (payload) => Promise<{ id_venta, total, requiere_autorizacion, ... }>
  eliminar, //  (idVenta)  => Promise
  espera = 700, // ms de calma antes de guardar
  pausasReintento = PAUSAS_REINTENTO,
  alCambiarEstado = () => {}, // (estado, detalle)
  alGuardar = () => {}, //       (respuesta del servidor)
  alPerderse = () => {}, //      el borrador ya no existe en el servidor
  idVenta: idInicial = null,
  // Cómo se arma lo que se envía, cuándo está vacío y dónde viene el id en la respuesta.
  // Por defecto, los de una venta.
  serializar = (foto, id) => aPayload({ ...foto, id_venta: id }),
  vacio = estaVacia,
  idDe = (respuesta) => respuesta.id_venta,
}) {
  let idVenta = idInicial
  let ultima = null // foto más reciente de la venta
  let sucia = false // hay cambios sin confirmar en el servidor
  let estado = 'guardado'
  let temporizador = null
  let corriendo = null // promesa del ciclo de guardado en marcha
  let intentos = 0
  let cancelado = false

  const poner = (nuevo, detalle) => {
    estado = nuevo
    alCambiarEstado(nuevo, detalle)
  }
  const parar = () => {
    clearTimeout(temporizador)
    temporizador = null
  }

  async function ciclo() {
    while (sucia && !cancelado) {
      const foto = ultima
      sucia = false
      poner('guardando')

      try {
        if (vacio(foto)) {
          if (idVenta !== null) {
            try {
              await eliminar(idVenta)
            } catch (e) {
              if (e?.response?.status !== 404) throw e // 404: ya no estaba, da igual
            }
            idVenta = null
          }
        } else {
          const respuesta = await guardar(serializar(foto, idVenta))
          idVenta = idDe(respuesta)
          alGuardar(respuesta)
        }
        intentos = 0
      } catch (e) {
        const tipo = clasificarError(e)

        if (tipo === 'transitorio') {
          sucia = true // la foto sigue pendiente; ultima ya es la más nueva
          const pausa = pausasReintento[Math.min(intentos, pausasReintento.length - 1)]
          intentos++
          poner('error', { reintentoEn: pausa })
          temporizador = setTimeout(() => {
            temporizador = null
            vaciar()
          }, pausa)
          return false
        }

        intentos = 0
        if (tipo === 'perdido') {
          idVenta = null
          poner('perdido', { mensaje: mensajeDe(e) })
          alPerderse()
        } else {
          poner('rechazado', { mensaje: mensajeDe(e), errores: e?.response?.data?.errors ?? null })
        }
        return false
      }
    }

    if (!cancelado && !sucia) poner('guardado')
    return true
  }

  function vaciar() {
    if (!corriendo) {
      corriendo = ciclo().finally(() => {
        corriendo = null
      })
    }
    return corriendo
  }

  return {
    // Avisa que la venta cambió. `inmediato` guarda en cuanto termine lo que se esté haciendo
    // (para agregar o quitar productos); sin él espera a que el cajero deje de escribir.
    programar(venta, { inmediato = false } = {}) {
      if (cancelado) return
      ultima = venta
      sucia = true
      intentos = 0
      parar()
      if (!corriendo) poner('pendiente')
      temporizador = setTimeout(
        () => {
          temporizador = null
          vaciar()
        },
        inmediato ? 0 : espera,
      )
    },

    // Guarda ya y espera a que termine. Úsalo antes de cobrar. Devuelve true si quedó guardado.
    async guardarYa() {
      if (cancelado) return false
      parar()
      if (corriendo) await corriendo
      if (sucia) await vaciar()
      return estado === 'guardado'
    },

    // La venta se cobró o se cerró la pestaña: no se guarda nada más
    cancelar() {
      cancelado = true
      parar()
    },

    idVenta: () => idVenta,
    estado: () => estado,
  }
}