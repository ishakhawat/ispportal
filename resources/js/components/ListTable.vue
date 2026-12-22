<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { Table } from '@/components/ui/table';
import { cn } from '@/lib/utils';

/**
 * A list of records. On phones each row becomes a small block instead of a table
 * that scrolls sideways: the first cell and any `data-top` cell (the status) share
 * the first line, the rest follow below. Give a cell `data-label` when its value
 * means nothing without its column heading, and the link that opens the record
 * `row-link`, so the whole row can be tapped. `--list-padding` sets the side padding there.
 */
const props = defineProps<{ class?: HTMLAttributes['class'] }>();
</script>

<template>
    <Table
        :class="
            cn(
                'list-table [&_td:first-child]:pl-4 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4 [&_th:last-child]:pr-4',
                props.class,
            )
        "
    >
        <slot />
    </Table>
</template>

<style>
/* Outside Tailwind's layers, so it wins over the table's own padding and width. */
@media screen and (width < 48rem) {
    .list-table,
    .list-table tbody {
        display: block;
        min-width: 0;
    }

    /* Still read by screen readers. */
    .list-table thead {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
    }

    .list-table tbody tr {
        position: relative;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.25rem 1rem;
        padding: 0.875rem var(--list-padding, 1rem);
    }

    /* Ends the first line. */
    .list-table tbody tr:not(:has(td[colspan]))::after {
        content: '';
        flex-basis: 100%;
    }

    .list-table tbody td {
        order: 1;
        padding: 0;
        text-align: left;
        white-space: normal;
    }

    .list-table tbody td:first-child {
        order: 0;
        flex: 1 1 0;
        min-width: 0;
        overflow-wrap: anywhere;
    }

    .list-table tbody td[data-top] {
        order: 0;
        align-self: flex-start;
        text-align: right;
    }

    .list-table tbody td[data-label]::before {
        content: attr(data-label) ' ';
        color: var(--muted-foreground);
        font-family: var(--font-sans);
        font-weight: 400;
    }

    .list-table tbody td:last-child:has(a, button) {
        margin-left: auto;
    }

    .list-table .row-link::after {
        content: '';
        position: absolute;
        inset: 0;
    }

    /* Other links and buttons stay above the row's own link. */
    .list-table tbody td :is(a, button):not(.row-link) {
        position: relative;
        z-index: 1;
    }
}
</style>
