<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import BarcodeBand from '@/components/BarcodeBand.vue'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const usuario = ref('')
const contrasena = ref('')
const verContrasena = ref(false)
const cargando = ref(false)
const error = ref('')

const sesionExpirada = computed(() => !!route.query.expirada)

async function enviar() {
  error.value = ''
  cargando.value = true

  try {
    await auth.login(usuario.value.trim(), contrasena.value)
    router.replace(route.query.redirect || '/')
  } catch (e) {
    error.value =
      e.response?.status === 403
        ? 'Tu usuario está inactivo o bloqueado. Pide al administrador que lo revise.'
        : mensajeError(e)
  } finally {
    cargando.value = false
  }
}
</script>

<template>
  <div class="min-h-screen lg:grid lg:grid-cols-[1fr_30rem]">
    <section class="flex flex-col bg-ink-900 px-6 py-8 text-white sm:px-10 lg:min-h-screen lg:px-14 lg:py-14">
      <div>
        <p class="text-3xl font-bold tracking-tight lg:text-5xl">Disarlsoft</p>
        <p class="mt-3 max-w-md text-base text-ink-300 lg:mt-5 lg:text-xl">
          Existencias, ventas y compras de todos tus almacenes, siempre al día.
        </p>
      </div>
      <BarcodeBand class="mt-6 h-6 w-full text-plum-600 lg:mt-auto lg:h-40" />
    </section>

    <section class="flex items-center justify-center px-6 py-10 sm:px-10">
      <div class="w-full max-w-sm">
        <h1 class="text-2xl font-bold">Iniciar sesión</h1>
        <p class="mt-1.5 text-mist-600">Ingresa con el usuario que te dio el administrador.</p>

        <p
          v-if="sesionExpirada && !error"
          role="status"
          class="mt-6 rounded-lg bg-honey-100 px-4 py-3 text-sm text-honey-700"
        >
          Tu sesión se cerró por inactividad. Inicia sesión para continuar.
        </p>
        <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">
          {{ error }}
        </p>

        <form class="mt-6 space-y-5" @submit.prevent="enviar">
          <div>
            <label for="usuario" class="mb-1.5 block text-sm font-semibold">Usuario</label>
            <input
              id="usuario"
              v-model="usuario"
              type="text"
              class="campo"
              autocomplete="username"
              autocapitalize="off"
              spellcheck="false"
              required
              autofocus
            />
          </div>

          <div>
            <label for="contrasena" class="mb-1.5 block text-sm font-semibold">Contraseña</label>
            <div class="relative">
              <input
                id="contrasena"
                v-model="contrasena"
                :type="verContrasena ? 'text' : 'password'"
                class="campo pr-24"
                autocomplete="current-password"
                required
              />
              <button
                type="button"
                class="absolute inset-y-0 right-0 px-4 text-sm font-semibold text-plum-600 hover:text-plum-700"
                :aria-pressed="verContrasena"
                @click="verContrasena = !verContrasena"
              >
                {{ verContrasena ? 'Ocultar' : 'Mostrar' }}
              </button>
            </div>
          </div>

          <button type="submit" class="btn-primario w-full py-3 text-base" :disabled="cargando">
            {{ cargando ? 'Iniciando sesión…' : 'Iniciar sesión' }}
          </button>
        </form>
      </div>
    </section>
  </div>
</template>