<template>
    <!-- One bar along the bottom edge of a card with p-4. Put ghost buttons in it. -->
    <div
        class="-mx-4 mt-auto -mb-4 flex divide-x border-t *:h-11 *:flex-auto *:gap-1.5 *:rounded-none *:px-1 *:first:rounded-bl-xl *:last:rounded-br-xl *:focus-visible:relative *:focus-visible:z-10 [&_svg]:text-primary"
    >
        <slot />
    </div>
</template>
