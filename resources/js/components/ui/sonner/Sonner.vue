<script lang="ts" setup>
import type { ToasterProps } from "vue-sonner"
import { CircleCheckIcon, InfoIcon, Loader2Icon, OctagonXIcon, TriangleAlertIcon, XIcon } from "@lucide/vue"
import { Toaster as Sonner } from "vue-sonner"
import { cn } from "@/lib/utils"

import 'vue-sonner/style.css';

const props = defineProps<ToasterProps>()

// Each type in its own theme colour. Mixed with the popover colour, so the page never shows through.
const tones = Object.fromEntries(
  Object.entries({
    success: ["--success", "--success"],
    info: ["--info", "--info"],
    warning: ["--warning", "--warning"],
    error: ["--destructive", "--destructive-foreground"],
  }).flatMap(([type, [color, text]]) => [
    [`--${type}-bg`, `color-mix(in srgb, var(${color}) 10%, var(--popover))`],
    [`--${type}-border`, `color-mix(in srgb, var(${color}) 40%, var(--popover))`],
    [`--${type}-text`, `var(${text})`],
  ]),
)
</script>

<template>
  <Sonner
    :class="cn('toaster group', props.class)"
    :style="{
      '--normal-bg': 'var(--popover)',
      '--normal-text': 'var(--popover-foreground)',
      '--normal-border': 'var(--border)',
      '--border-radius': 'var(--radius)',
      ...tones,
    }"
    v-bind="props"
    rich-colors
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
