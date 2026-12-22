<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { Menu, PanelLeftClose, PanelLeftOpen } from "@lucide/vue"
import { cn } from "@/lib/utils"
import { Button } from '@/components/ui/button'
import { t } from "@/lib/i18n"
import { useSidebar } from "./utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()

const { state, toggleSidebar } = useSidebar()
</script>

<template>
  <Button
    data-sidebar="trigger"
    data-slot="sidebar-trigger"
    variant="ghost"
    size="icon"
    :class="cn('h-11 w-auto px-2 md:size-7 md:px-0', props.class)"
    @click="toggleSidebar"
  >
    <Menu class="md:hidden" />
    <PanelLeftOpen v-if="state === 'collapsed'" class="max-md:hidden" />
    <PanelLeftClose v-else class="max-md:hidden" />
    <!-- In words on phones, where the menu is out of sight. -->
    <span class="md:sr-only">{{ t('Menu') }}</span>
  </Button>
</template>
