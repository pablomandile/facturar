<script lang="ts" setup>
import type { ToasterProps } from "vue-sonner"
import { CircleCheckIcon, InfoIcon, Loader2Icon, OctagonXIcon, TriangleAlertIcon, XIcon } from "@lucide/vue"
import { computed } from "vue"
import { Toaster as Sonner } from "vue-sonner"
import { useAppearance } from "@/composables/useAppearance"
import { cn } from "@/lib/utils"

import 'vue-sonner/style.css';

const props = defineProps<ToasterProps>()

/*
 * Sin `theme`, vue-sonner se dibuja siempre en claro: en modo oscuro el fondo
 * seguía al tema (--normal-bg) pero la descripción, los bordes y los botones
 * quedaban con los grises del modo claro. "system" lo resuelve la librería
 * con prefers-color-scheme, y sigue si el sistema cambia.
 */
const { appearance } = useAppearance()
const tema = computed(() => props.theme ?? appearance.value)

/*
 * Los botones del toast (la confirmación de "Anular") con los colores de la
 * app: el principal en celeste y "Cancelar" como un botón secundario. Van con
 * `!` porque los estilos de vue-sonner tienen más especificidad.
 */
const toastOptions = computed(() => ({
  ...props.toastOptions,
  classes: {
    description: 'text-muted-foreground!',
    actionButton: 'bg-primary! text-primary-foreground! font-medium!',
    cancelButton: 'bg-secondary! text-secondary-foreground!',
    ...props.toastOptions?.classes,
  },
}))
</script>

<template>
  <Sonner
    :class="cn('toaster group', props.class)"
    :style="{
      '--normal-bg': 'var(--popover)',
      '--normal-text': 'var(--popover-foreground)',
      '--normal-border': 'var(--border)',
      '--border-radius': 'var(--radius)',
    }"
    v-bind="props"
    :theme="tema"
    :toast-options="toastOptions"
  >
    <template #success-icon>
      <CircleCheckIcon class="size-4" />
    </template>
    <template #info-icon>
      <InfoIcon class="size-4" />
    </template>
    <template #warning-icon>
      <TriangleAlertIcon class="size-4" />
    </template>
    <template #error-icon>
      <OctagonXIcon class="size-4" />
    </template>
    <template #loading-icon>
      <div>
        <Loader2Icon class="size-4 animate-spin" />
      </div>
    </template>
    <template #close-icon>
      <XIcon class="size-4" />
    </template>
  </Sonner>
</template>
