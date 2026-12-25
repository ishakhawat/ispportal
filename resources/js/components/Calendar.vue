<script setup lang="ts">
import type { DateValue } from '@internationalized/date';
import {
    CalendarDate,
    getLocalTimeZone,
    parseDate,
    toCalendarDate,
    today,
} from '@internationalized/date';
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
    ChevronUp,
} from '@lucide/vue';
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarRoot,
    MonthPickerCell,
    MonthPickerCellTrigger,
    MonthPickerGrid,
    MonthPickerGridBody,
    MonthPickerGridRow,
    MonthPickerRoot,
} from 'reka-ui';
import { computed, ref, shallowRef } from 'vue';
import { Button } from '@/components/ui/button';

/** One month of days. The month name opens a list of months, to reach a far date quickly. */
const model = defineModel<string>({ required: true });

const now = today(getLocalTimeZone());
const selected = computed(() => (model.value ? parseDate(model.value) : null));
/** The month on screen, and the day the arrow keys start from. */
const shown = shallowRef<DateValue>(selected.value ?? now);
const choosingMonth = ref(false);

const title = computed(() =>
    choosingMonth.value
        ? String(shown.value.year)
        : shown.value
              .toDate(getLocalTimeZone())
              .toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }),
);

function move(step: { months: number } | { years: number }) {
    shown.value = shown.value.add(step);
}

function pick(day: DateValue) {
    model.value = toCalendarDate(day).toString();
}

function pickMonth(month: DateValue) {
    shown.value = new CalendarDate(month.year, month.month, 1);
    choosingMonth.value = false;
}

const cell =
    'flex w-full cursor-pointer items-center justify-center rounded-md text-sm outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 data-selected:bg-primary data-selected:font-medium data-selected:text-primary-foreground data-today:not-data-selected:font-medium data-today:not-data-selected:text-primary data-today:not-data-selected:inset-ring-[1.5px] data-today:not-data-selected:inset-ring-primary';
</script>

<template>
    <div class="w-[min(20.75rem,100vw-1rem)] p-3 sm:w-75">
        <div class="mb-1 flex items-center">
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                class="max-sm:h-11"
                aria-label="Previous year"
                @click="move({ years: -1 })"
            >
                <ChevronsLeft />
            </Button>
            <Button
                v-if="!choosingMonth"
                type="button"
                variant="ghost"
                size="icon-sm"
                class="max-sm:h-11"
                aria-label="Previous month"
                @click="move({ months: -1 })"
            >
                <ChevronLeft />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="mx-auto gap-1 px-1.5 has-[>svg]:px-1.5 max-sm:h-11"
                :aria-expanded="choosingMonth"
                @click="choosingMonth = !choosingMonth"
            >
                <span aria-live="polite">{{ title }}</span>
                <component
                    :is="choosingMonth ? ChevronUp : ChevronDown"
                    class="text-muted-foreground"
                />
            </Button>
            <Button
                v-if="!choosingMonth"
                type="button"
                variant="ghost"
                size="icon-sm"
                class="max-sm:h-11"
                aria-label="Next month"
                @click="move({ months: 1 })"
            >
                <ChevronRight />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                class="max-sm:h-11"
                aria-label="Next year"
                @click="move({ years: 1 })"
            >
                <ChevronsRight />
            </Button>
        </div>

        <!-- Days and months are equally tall, or the popup would jump above and below its box. -->
        <MonthPickerRoot
            v-if="choosingMonth"
            v-slot="{ grid }"
            v-model:placeholder="shown"
            :model-value="shown"
            class="grid h-73 items-center sm:h-55"
            locale="en"
            initial-focus
            prevent-deselect
            @update:model-value="
                (month) => month && !Array.isArray(month) && pickMonth(month)
            "
        >
            <MonthPickerGrid class="w-full table-fixed">
                <MonthPickerGridBody>
                    <MonthPickerGridRow
                        v-for="(months, row) in grid.rows"
                        :key="row"
                    >
                        <MonthPickerCell
                            v-for="month in months"
                            :key="month.toString()"
                            :date="month"
                            class="p-0.5"
                        >
                            <MonthPickerCellTrigger
                                :month="month"
                                class="h-20 sm:h-14"
                                :class="cell"
                            />
                        </MonthPickerCell>
                    </MonthPickerGridRow>
                </MonthPickerGridBody>
            </MonthPickerGrid>
        </MonthPickerRoot>
        <CalendarRoot
            v-else
            v-slot="{ grid, weekDays }"
            v-model:placeholder="shown"
            :model-value="selected"
            locale="en"
            :week-starts-on="0"
            weekday-format="short"
            fixed-weeks
            initial-focus
            prevent-deselect
            @update:model-value="(day) => day && pick(day)"
        >
            <CalendarGrid
                v-for="month in grid"
                :key="month.value.toString()"
                class="w-full table-fixed"
            >
                <CalendarGridHead>
                    <CalendarGridRow>
                        <CalendarHeadCell
                            v-for="name in weekDays"
                            :key="name"
                            class="h-7 text-xs font-normal text-muted-foreground"
                        >
                            {{ name.slice(0, 2) }}
                        </CalendarHeadCell>
                    </CalendarGridRow>
                </CalendarGridHead>
                <CalendarGridBody>
                    <CalendarGridRow
                        v-for="(week, row) in month.rows"
                        :key="row"
                    >
                        <CalendarCell
                            v-for="day in week"
                            :key="day.toString()"
                            :date="day"
                            class="p-0"
                        >
                            <CalendarCellTrigger
                                :day="day"
                                :month="month.value"
                                class="h-11 data-outside-view:not-data-selected:text-muted-foreground sm:h-8"
                                :class="cell"
                            />
                        </CalendarCell>
                    </CalendarGridRow>
                </CalendarGridBody>
            </CalendarGrid>
        </CalendarRoot>

        <div class="mt-2 flex justify-between border-t pt-2">
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="text-muted-foreground max-sm:h-11"
                @click="model = ''"
            >
                Clear
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="text-primary max-sm:h-11"
                @click="pick(now)"
            >
                Today
            </Button>
        </div>
    </div>
</template>
