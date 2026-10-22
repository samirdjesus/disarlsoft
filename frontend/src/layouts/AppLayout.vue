<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useSesion } from '@/composables/useSesion'
import { MENU } from '@/config/menu'
import BarcodeBand from '@/components/BarcodeBand.vue'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const sesion = useSesion()
const menuAbierto = ref(false)

// Solo se muestran los grupos y entradas para los que el usuario tiene permiso
const grupos = computed(() =>
  MENU.map((grupo) => ({
    ...grupo,
    items: grupo.items.filter((item) => auth.can(item.modulo, item.accion ?? 'ver')),
  })).filter((grupo) => grupo.items.length > 0),
)

onMounted(sesion.iniciar)
onBeforeUnmount(sesion.detener)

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
</script>

<template>
  <div class="min-h-screen lg:grid lg:grid-cols-[17rem_1fr]">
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
        menuAbierto ? 'visible translate-x-0' : 'invisible -translate-x-full',
      ]"
    >
      <div class="px-6 pb-5 pt-6">
        <RouterLink to="/" class="text-xl font-bold tracking-tight text-white">Disarlsoft</RouterLink>
        <BarcodeBand class="mt-3 h-4 w-24 text-plum-600" />
      </div>

      <nav aria-label="Principal" class="flex-1 overflow-y-auto px-3 pb-6">
        <RouterLink
          to="/"
          exact-active-class="bg-ink-700 font-semibold text-white"
          class="block rounded-lg px-3 py-2 text-sm text-white/85 transition-colors hover:bg-ink-800 hover:text-white"
        >
          Inicio
        </RouterLink>

        <div v-for="grupo in grupos" :key="grupo.grupo" class="mt-5">
          <p class="px-3 pb-1.5 text-sm font-semibold text-ink-300">{{ grupo.grupo }}</p>
          <ul class="space-y-0.5">
            <li v-for="item in grupo.items" :key="item.ruta">
              <RouterLink
                :to="item.ruta"
                exact-active-class="bg-ink-700 font-semibold text-white"
                class="block rounded-lg px-3 py-2 text-sm text-white/85 transition-colors hover:bg-ink-800 hover:text-white"
              >
                {{ item.nombre }}
              </RouterLink>
            </li>
          </ul>
        </div>
      </nav>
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
            <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
              <path d="M4 7h16M4 12h16M4 17h16" />
            </svg>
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
          <button type="button" class="btn-secundario" @click="auth.cerrarSesion('manual')">Cerrar sesión</button>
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