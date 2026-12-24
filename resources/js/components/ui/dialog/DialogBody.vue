<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

/** The only part of a popup that scrolls. Put it between DialogHeader and DialogFooter, inside the form if there is one. */
const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <div
    data-slot="dialog-body"
    :class="cn('grid min-h-0 scroll-py-4 grid-cols-[minmax(0,1fr)] gap-4 overflow-y-auto overscroll-contain px-6 py-3', props.class)"
  >
    <slot />
  </div>
</template>
