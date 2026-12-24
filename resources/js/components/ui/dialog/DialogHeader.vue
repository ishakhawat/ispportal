<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <div
    data-slot="dialog-header"
    :class="cn(
      'relative z-10 flex shrink-0 flex-col gap-2 px-6 pt-6 pb-3 text-center sm:text-left',
      'after:from-background after:pointer-events-none after:absolute after:inset-x-6 after:top-full after:h-3 after:bg-linear-to-b',
      props.class,
    )"
  >
    <slot />
  </div>
</template>
