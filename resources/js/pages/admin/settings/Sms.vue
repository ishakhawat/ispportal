<script setup lang="ts">
import { Lock, Plus } from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, nextTick, reactive, ref } from 'vue';
import SettingsController from '@/actions/App/Http/Controllers/Admin/SettingsController';
import ChoiceCards from '@/components/ChoiceCards.vue';
import FormPage from '@/components/FormPage.vue';
import SaveFooter from '@/components/SaveFooter.vue';
import TextField from '@/components/TextField.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import type { Option } from '@/types';

type SmsTemplate = { enabled: boolean; template: string };

const props = defineProps<{
    settings: {
        provider: string;
        has_api_key: boolean;
        sender_id: string | null;
        events: Record<string, SmsTemplate>;
    };
    providers: Option[];
    events: (Option & {
        description: string;
        placeholders: string[];
        required: boolean;
    })[];
    canManage: boolean;
}>();

const provider = ref(props.settings.provider);
const apiKey = ref('');
const senderId = ref(props.settings.sender_id ?? '');
const messages = reactive<Record<string, SmsTemplate>>(
    // A plain copy: structuredClone cannot copy Vue's reactive props.
    Object.fromEntries(
        Object.entries(props.settings.events).map(([key, value]) => [
            key,
            { ...value },
        ]),
    ),
);

const sendsSms = computed(() => provider.value !== 'log');
// A saved key belongs to the saved provider only.
const keySaved = computed(
    () =>
        props.settings.has_api_key &&
        provider.value === props.settings.provider,
);

const open = ref(props.events[0].value);
const shown = computed(() =>
    props.events.find(({ value }) => value === open.value)!,
);
const editor = ref<HTMLElement>();
const isPhone = useMediaQuery('(max-width: 767px)');

/** On a phone the message opens under the list, so go there. */
async function show(event: string) {
    open.value = event;
    await nextTick();

    if (isPhone.value) {
        editor.value?.scrollIntoView();
    }
}

const isOn = (event: (typeof props.events)[number]) =>
    event.required || messages[event.value].enabled;

const failed = (errors: Record<string, string>, event: string) =>
    errors[`events.${event}.template`] ?? errors[`events.${event}.enabled`];

function showFirstProblem(errors: Record<string, string>) {
    const event = props.events.find(({ value }) => failed(errors, value));

    if (event) {
        void show(event.value);
    }
}

async function insert(event: string, word: string) {
    const box = document.getElementById(
        `sms-${event}-template`,
    ) as HTMLTextAreaElement;
    const message = messages[event];
    const end = box.selectionStart + word.length;

    message.template =
        message.template.slice(0, box.selectionStart) +
        word +
        message.template.slice(box.selectionEnd);
    await nextTick();
    box.focus();
    box.setSelectionRange(end, end);
}

const examples: Record<string, string> = {
    name: 'Rahim Uddin',
    customer_id: 'C-00012',
    package: 'Home 20 Mbps',
    amount: '1,000',
    due_date: '1 Jan',
    code: '482915',
    ticket: '108',
    limit: '500',
    speed: '5 Mbps',
    reset: '1 Feb',
};

/** The message as sent. One SMS holds 160 plain characters, or 70 once any Bangla or symbol is used. */
const sms = computed(() => {
    const { value, placeholders } = shown.value;
    const text = messages[value].template.replace(
        /\{([^{}]*)\}/g,
        (typed, word) => (placeholders.includes(word) ? examples[word] : typed),
    );
    const unicode = [...text].some((c) => c.charCodeAt(0) > 127);
    const [single, part] = unicode ? [70, 67] : [160, 153];
    const parts = text.length <= single ? 1 : Math.ceil(text.length / part);

    return { text, unicode, parts };
});
</script>

<template>
    <FormPage
        title="SMS & notifications"
        description="The SMS provider and the messages customers receive."
        :action="SettingsController.update.form('sms')"
        :can-manage="canManage"
        @success="apiKey = ''"
        @error="showFirstProblem"
        wide
        v-slot="{ errors, processing }"
    >
        <div
            class="grid min-w-0 items-start gap-6 xl:grid-cols-[22rem_minmax(0,1fr)]"
        >
            <Card>
                <CardContent class="grid gap-4">
                    <fieldset class="min-w-0">
                        <legend class="font-display font-semibold">
                            Send with
                        </legend>
                        <p class="mb-3 text-sm text-muted-foreground">
                            {{
                                sendsSms
                                    ? 'Customers get real SMS from this provider.'
                                    : 'Test mode: no customer gets an SMS, not even sign-in codes. Messages go to the app log.'
                            }}
                        </p>
                        <ChoiceCards
                            v-model="provider"
                            name="provider"
                            :options="providers"
                            :error="errors.provider"
                        />
                    </fieldset>
                    <!-- v-show, not v-if: hidden fields still keep their saved values. An error is never hidden. -->
                    <div
                        v-show="sendsSms || errors.api_key || errors.sender_id"
                        class="grid gap-4 sm:grid-cols-2 xl:grid-cols-1"
                    >
                        <TextField
                            id="sms-api-key"
                            v-model="apiKey"
                            label="API key"
                            name="api_key"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="keySaved ? '••••••••' : ''"
                            :hint="
                                keySaved
                                    ? 'Saved. Leave blank to keep it.'
                                    : 'Not set yet for this provider.'
                            "
                            maxlength="255"
                            :error="errors.api_key"
                        />
                        <TextField
                            id="sms-sender"
                            v-model="senderId"
                            label="Sender ID"
                            name="sender_id"
                            maxlength="20"
                            hint="Name or number approved by your provider."
                            :error="errors.sender_id"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card class="min-w-0">
                <CardContent
                    class="grid gap-6 md:grid-cols-[15rem_minmax(0,1fr)] md:gap-0"
                >
                    <div class="md:border-r md:pr-4">
                        <h2 class="mb-2 font-display font-semibold">
                            Messages
                        </h2>
                        <ul class="-mx-2 md:mr-0">
                            <li
                                v-for="event in events"
                                :key="event.value"
                                class="flex items-center gap-2 rounded-md px-2"
                                :class="{
                                    'bg-primary/10': open === event.value,
                                }"
                            >
                                <!-- Opening a message changes nothing, so view-only staff may: a div is never disabled by the fieldset. -->
                                <div
                                    role="button"
                                    tabindex="0"
                                    :aria-current="
                                        open === event.value
                                            ? 'true'
                                            : undefined
                                    "
                                    class="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center rounded-sm text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 md:min-h-10"
                                    :class="{
                                        'font-medium text-primary':
                                            open === event.value,
                                        'text-destructive-foreground': failed(
                                            errors,
                                            event.value,
                                        ),
                                    }"
                                    @click="show(event.value)"
                                    @keydown.enter.prevent="show(event.value)"
                                    @keydown.space.prevent="show(event.value)"
                                >
                                    {{ event.label }}
                                    <span
                                        v-if="failed(errors, event.value)"
                                        class="ml-1"
                                        >(check this)</span
                                    >
                                </div>
                                <Lock
                                    v-if="event.required"
                                    role="img"
                                    aria-label="Always sent"
                                    class="mr-2 size-4 text-muted-foreground"
                                />
                                <Switch
                                    v-else
                                    v-model="messages[event.value].enabled"
                                    :aria-label="`Send ${event.label}`"
                                    class="relative after:absolute after:-inset-x-2 after:-inset-y-3"
                                />
                                <input
                                    type="hidden"
                                    :name="`events[${event.value}][enabled]`"
                                    :value="isOn(event) ? 1 : 0"
                                />
                            </li>
                        </ul>
                    </div>

                    <div
                        ref="editor"
                        class="min-w-0 scroll-mt-20 max-md:border-t max-md:pt-6 md:pl-6"
                    >
                        <!-- Every message is on the page, as saving sends them all. -->
                        <section
                            v-for="event in events"
                            v-show="open === event.value"
                            :key="event.value"
                            :aria-label="event.label"
                            class="grid gap-4"
                        >
                            <div>
                                <h2 class="font-display font-semibold">
                                    {{ event.label }}
                                </h2>
                                <p class="text-sm text-muted-foreground">
                                    {{ event.description }}
                                </p>
                            </div>
                            <TextField
                                :id="`sms-${event.value}-template`"
                                v-model="messages[event.value].template"
                                label="Message"
                                :name="`events[${event.value}][template]`"
                                multiline
                                rows="4"
                                maxlength="480"
                                :error="failed(errors, event.value)"
                            />
                            <div
                                v-if="canManage"
                                role="group"
                                aria-label="Add to the message"
                                class="-mt-2 flex flex-wrap gap-2"
                            >
                                <Button
                                    v-for="word in event.placeholders"
                                    :key="word"
                                    variant="outline"
                                    size="sm"
                                    type="button"
                                    class="max-md:h-11"
                                    @click="insert(event.value, `{${word}}`)"
                                >
                                    <Plus aria-hidden="true" />
                                    {{ word.replace('_', ' ') }}
                                </Button>
                            </div>
                        </section>

                        <div class="mt-6 grid gap-2 text-sm">
                            <p
                                class="flex flex-wrap justify-between gap-x-4 font-medium"
                            >
                                What the customer gets
                                <span
                                    v-if="isOn(shown)"
                                    class="font-normal text-muted-foreground"
                                    >{{ sms.text.length }} characters,
                                    {{ sms.parts }} SMS</span
                                >
                            </p>
                            <p
                                class="rounded-xl rounded-tl-sm bg-muted px-4 py-3 wrap-anywhere whitespace-pre-line"
                            >
                                {{
                                    isOn(shown)
                                        ? sms.text
                                        : 'This message is off. Nothing is sent.'
                                }}
                            </p>
                            <p
                                v-if="isOn(shown) && sms.unicode"
                                class="text-muted-foreground"
                            >
                                With Bangla or a special sign, one SMS holds 70
                                characters instead of 160.
                            </p>
                        </div>
                    </div>
                </CardContent>
                <SaveFooter v-if="canManage" :processing="processing" />
            </Card>
        </div>
    </FormPage>
</template>
