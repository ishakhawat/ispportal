<script setup lang="ts">
type Props = {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
    /** 1 for the page title, 2 (default) for a section. */
    level?: 1 | 2;
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
    level: 2,
});
</script>

<template>
    <header
        :class="
            variant === 'small'
                ? 'flex flex-wrap items-start justify-between gap-4'
                : 'mb-8 flex flex-wrap items-start justify-between gap-4'
        "
    >
        <div class="space-y-0.5">
            <component
                :is="`h${level}`"
                :class="
                    variant === 'small'
                        ? 'mb-0.5 text-base font-medium'
                        : 'text-xl font-semibold tracking-tight'
                "
            >
                {{ title }}
            </component>
            <p v-if="description" class="text-sm text-muted-foreground">
                {{ description }}
            </p>
        </div>
        <!-- Page actions, e.g. an "Invite" button; wraps below the title on phones. -->
        <slot />
    </header>
</template>
