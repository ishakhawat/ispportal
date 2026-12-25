<script setup lang="ts">
import { PopoverContent, PopoverPortal } from 'reka-ui';

/** The popup of a date or time box. Goes inside a PopoverRoot. */

/** The keyboard starts on what is chosen now (marked data-focused), not on the first button. */
function startOnChosen(event: Event) {
    event.preventDefault();
    (event.target as HTMLElement)
        .querySelector<HTMLElement>('[data-focused]')
        ?.focus();
}
</script>

<template>
    <PopoverPortal>
        <PopoverContent
            align="start"
            :side-offset="4"
            :collision-padding="8"
            prioritize-position
            class="z-50 max-h-[calc(100dvh-1rem)] overflow-y-auto rounded-lg border bg-popover text-popover-foreground shadow-md outline-none data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            @open-auto-focus="startOnChosen"
        >
            <slot />
        </PopoverContent>
    </PopoverPortal>
</template>
