<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useSesion } from '@/composables/useSesion'
import { MENU, abiertosIniciales, grupoDeRuta, menuVisible } from '@/config/menu'
import BarcodeBand from '@/components/BarcodeBand.vue'
import Icono from '@/components/ui/Icono.vue'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const sesion = useSesion()
const menuAbierto = ref(false)

// Solo se muestran los grupos y entradas para los que el usuario tiene permiso
const grupos = computed(() => menuVisible(MENU, auth.can))
const grupoActivo = computed(() => grupoDeRuta(grupos.value, route.path))

// Preferencias del menú por usuario en este equipo (varios usuarios pueden compartir la caja)
const clave = (que) => `disarlsoft:menu:${que}:${auth.usuario?.id_usuario ?? 'anonimo'}`
function leer(que) {
  try {
    return JSON.parse(localStorage.getItem(clave(que)))
  } catch {
    return null
  }
}
function guardar(que, valor) {
  try {
    localStorage.setItem(clave(que), JSON.stringify(valor))
  } catch {
    // Sin almacenamiento (navegación privada): el menú funciona igual, sin recordar
  }
}

// Grupos abiertos: los que eligió la persona; el de la pantalla actual se abre solo
const abiertos = ref(abiertosIniciales(grupos.value, leer('abiertos'), grupoActivo.value))
const estaAbierto = (grupo) => abiertos.value.includes(grupo)
function alternarGrupo(grupo) {
  abiertos.value = estaAbierto(grupo) ? abiertos.value.filter((g) => g !== grupo) : [...abiertos.value, grupo]
  guardar('abiertos', abiertos.value)
}
watch(grupoActivo, (activo) => {
  if (activo && !estaAbierto(activo)) abiertos.value = [...abiertos.value, activo]
})

// Menú compacto (solo íconos), solo en pantallas grandes; en el celular siempre se ve completo
const compacto = ref(leer('compacto') === true)
const pantallaGrande = ref(false)
let consulta = null
const actualizarPantalla = () => (pantallaGrande.value = !!consulta?.matches)
const soloIconos = computed(() => compacto.value && pantallaGrande.value)
function alternarCompacto() {
  compacto.value = !compacto.value
  guardar('compacto', compacto.value)
}

onMounted(() => {
  sesion.iniciar()
  consulta = window.matchMedia('(min-width: 1024px)')
  actualizarPantalla()
  consulta.addEventListener('change', actualizarPantalla)
})
onBeforeUnmount(() => {
  sesion.detener()
  consulta?.removeEventListener('change', actualizarPantalla)
})

// Cuando la sesión se cierra (manual, por inactividad o desde otra pestaña), vuelve al login
watch(
  () => auth.autenticado,
  (autenticado) => {
    if (!autenticado) {
      router.replace({ name: 'login', query: auth.motivoSalida === 'expirada' ? { expirada: 1 } : {} })
    }
  },
)

watch(() => route.fullPath, () => (menuAbierto.value = false))

const claseEnlace = 'flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-white/85 transition-colors hover:bg-ink-800 hover:text-white'
const claseActivo = 'bg-ink-700 font-semibold text-white'
</script>

<template>
  <div class="min-h-screen lg:grid" :class="soloIconos ? 'lg:grid-cols-[4.5rem_1fr]' : 'lg:grid-cols-[17rem_1fr]'">
    <a
      href="#contenido"
      class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold"
    >
      Saltar al contenido
    </a>

    <div v-if="menuAbierto" class="fixed inset-0 z-30 bg-ink-900/50 lg:hidden" @click="menuAbierto = false" />

    <aside
      id="menu-principal"
      :class="[
        'fixed inset-y-0 left-0 z-40 flex w-68 flex-col bg-ink-900 transition-[transform,visibility] duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 lg:visible',
        soloIconos ? 'lg:w-18' : '',
        menuAbierto ? 'visible translate-x-0' : 'invisible -translate-x-full',
      ]"
    >
      <div :class="soloIconos ? 'px-3 pb-4 pt-6 text-center' : 'px-6 pb-5 pt-6'">
        <RouterLink to="/" class="text-xl font-bold tracking-tight text-white" :aria-label="soloIconos ? 'Disarlsoft, inicio' : undefined">
          {{ soloIconos ? 'D' : 'Disarlsoft' }}
        </RouterLink>
        <BarcodeBand v-if="!soloIconos" class="mt-3 h-4 w-24 text-plum-600" />
      </div>

      <nav aria-label="Principal" class="flex-1 overflow-y-auto pb-4" :class="soloIconos ? 'px-2' : 'px-3'">
        <RouterLink to="/" :exact-active-class="claseActivo" :class="[claseEnlace, soloIconos && 'justify-center px-0']" :title="soloIconos ? 'Inicio' : undefined">
          <Icono nombre="casa" class="size-5 shrink-0" />
          <span :class="soloIconos && 'sr-only'">Inicio</span>
        </RouterLink>

        <!-- Menú compacto: todas las entradas como íconos, con una línea entre grupos -->
        <template v-if="soloIconos">
          <ul v-for="grupo in grupos" :key="grupo.grupo" :aria-label="grupo.grupo" class="mt-3 space-y-0.5 border-t border-white/10 pt-3">
            <li v-for="item in grupo.items" :key="item.ruta">
              <RouterLink :to="item.ruta" :exact-active-class="claseActivo" :class="[claseEnlace, 'justify-center px-0']" :title="`${grupo.grupo} › ${item.nombre}`">
                <Icono :nombre="item.icono" class="size-5 shrink-0" />
                <span class="sr-only">{{ grupo.grupo }}: {{ item.nombre }}</span>
              </RouterLink>
            </li>
          </ul>
        </template>

        <!-- Menú completo: grupos que se abren y cierran -->
        <template v-else>
          <div v-for="grupo in grupos" :key="grupo.grupo" class="mt-3">
            <button
              type="button"
              class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm font-semibold transition-colors hover:bg-ink-800"
              :class="grupo.grupo === grupoActivo ? 'text-white' : 'text-ink-300'"
              :aria-expanded="estaAbierto(grupo.grupo)"
              :aria-controls="`menu-grupo-${grupo.icono}`"
              @click="alternarGrupo(grupo.grupo)"
            >
              <Icono :nombre="grupo.icono" class="size-5 shrink-0" />
              <span class="flex-1">{{ grupo.grupo }}</span>
              <Icono nombre="flecha" class="size-4 shrink-0 transition-transform duration-150" :class="estaAbierto(grupo.grupo) && 'rotate-90'" />
            </button>
            <ul v-show="estaAbierto(grupo.grupo)" :id="`menu-grupo-${grupo.icono}`" class="mt-0.5 space-y-0.5 border-l border-white/10 pl-2 ml-5">
              <li v-for="item in grupo.items" :key="item.ruta">
                <RouterLink :to="item.ruta" :exact-active-class="claseActivo" :class="claseEnlace">
                  <Icono :nombre="item.icono" class="size-4.5 shrink-0 opacity-90" />
                  <span>{{ item.nombre }}</span>
                </RouterLink>
              </li>
            </ul>
          </div>
        </template>
      </nav>

      <div class="hidden border-t border-white/10 p-2 lg:block">
        <button
          type="button"
          :class="[claseEnlace, 'w-full', soloIconos && 'justify-center px-0']"
          :aria-label="soloIconos ? 'Mostrar el menú completo' : 'Mostrar solo íconos'"
          :title="soloIconos ? 'Mostrar el menú completo' : undefined"
          @click="alternarCompacto"
        >
          <Icono :nombre="soloIconos ? 'expandir' : 'contraer'" class="size-5 shrink-0" />
          <span v-if="!soloIconos">Solo íconos</span>
        </button>
      </div>
    </aside>

    <div class="min-w-0">
      <header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b border-mist-200 bg-white px-4 sm:px-8">
        <div class="flex items-center gap-3">
          <button
            type="button"
            class="rounded-lg border border-mist-200 p-2 lg:hidden"
            aria-controls="menu-principal"
            :aria-expanded="menuAbierto"
            aria-label="Abrir menú"
            @click="menuAbierto = !menuAbierto"
          >
            <Icono nombre="menu" class="size-5" />
          </button>

          <div v-if="auth.almacenes.length > 1" class="flex items-center gap-2">
            <label for="almacen" class="text-sm text-mist-600">Almacén</label>
            <select
              id="almacen"
              class="rounded-lg border border-mist-200 bg-white py-1.5 pl-3 pr-8 text-sm font-semibold hover:border-mist-600"
              :value="auth.almacenActivo?.id_almacen"
              @change="auth.seleccionarAlmacen(Number($event.target.value))"
            >
              <option v-for="a in auth.almacenes" :key="a.id_almacen" :value="a.id_almacen">{{ a.nombre }}</option>
            </select>
          </div>
          <p v-else-if="auth.almacenActivo" class="text-sm">
            <span class="text-mist-600">Almacén</span>
            <span class="ml-2 font-semibold">{{ auth.almacenActivo.nombre }}</span>
          </p>
        </div>

        <div class="flex items-center gap-4">
          <div class="hidden text-right sm:block">
            <p class="text-sm font-semibold leading-tight">{{ auth.usuario?.nombre }}</p>
            <p class="text-sm leading-tight text-mist-600">{{ auth.usuario?.rol_nombre }}</p>
          </div>
          <button type="button" class="btn-secundario inline-flex items-center gap-2" @click="auth.cerrarSesion('manual')">
            <Icono nombre="salir" class="size-4" />
            <span>Cerrar sesión</span>
          </button>
        </div>
      </header>

      <main id="contenido" class="px-4 py-6 sm:px-8 sm:py-8">
        <div class="mx-auto max-w-6xl">
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>
