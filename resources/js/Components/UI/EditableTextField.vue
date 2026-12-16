<template>
    <div ref="rootRef"
        :class="[closedPadding, { 'group': !editing, 'pb-2': editing || decoration, 'relative w-full': true, 'cursor-pointer': !disabled && !readonly, 'border-b-1 border-b-gray-200/70 dark:border-b-slate-700/70': decoration && bordered }]"
        @click="onWrapperClick" v-auto-animate>
        <h3 v-if="label || $slots['label-suffix']" class="text-xs font-semibold mb-1 text-slate-500 dark:text-slate-400">{{ label }}
            <slot name="label-suffix" />
        </h3>
        <span v-if="!editing" class="pr-4 font-semibold">
            <slot name="display">{{ displayValue }}</slot>
        </span>

        <div class="flex min-w-0" v-if="editing">
            <slot v-if="$slots.open" name="open" :close="close" />
            <CurrencyInput v-else-if="type === 'input' && inputType === 'currency'" v-model="local"
                :rightCorners="false" :ring="false" class="flex-grow min-w-0" :placeholder="placeholder"
                :hasError="Boolean(error)" :errorMessage="error" />
            <TextInput v-else-if="type === 'input'" v-model="local" :rightCorners="false" :ring="false"
                class="flex-grow min-w-0" :type="htmlInputType" :placeholder="placeholder" :hasError="Boolean(error)"
                :errorMessage="error" />
            <textarea v-else-if="type === 'textarea'" v-model="local"
                :class="['flex-grow p-2 border rounded-l-md', error ? 'border-red-500' : 'border-gray-300 dark:border-slate-600']"
                rows="8"></textarea>
            <component :is="picker ?? ComboBox" v-else-if="type === 'combobox'" v-bind="pickerProps"
                :modelValue="local" :options="options" :multiple="multiple"
                :initialId="multiple ? null : local" :hasError="Boolean(error)" :errorMessage="error" :emptyMessage="emptyMessage"
                :hasExternalSearching="hasExternalSearching" :searching="searching" @change="$emit('change', $event)"
                @update:modelValue="onComboBoxSelect" class="flex-grow min-w-0" />
            <button v-if="canClear" type="button" @click.stop="clear" v-tooltip="clearTooltip"
                :aria-label="clearTooltip" class="px-2 py-1 cursor-pointer">
                <component :is="clearIcon" class="w-5 h-5 text-gray-500 dark:text-gray-200 hover:text-red-500" />
            </button>
            <button v-if="!$slots.open && inErrorState" @click.stop="revert"
                class="px-3 py-1 text-white rounded-r cursor-pointer" v-tooltip="'Wijzigingen ongedaan maken'">
                <ArrowUturnLeftIcon class="w-5 h-5 text-gray-500 dark:text-gray-200" />
            </button>
            <button v-else-if="!$slots.open && type !== 'combobox'" @click.stop="save"
                class="px-3 py-1 text-white rounded-r cursor-pointer">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512"
                    class="w-5 h-5 text-gray-500 dark:text-gray-200" fill="currentColor">
                    <path
                        d="M64 32C28.7 32 0 60.7 0 96L0 416c0 35.3 28.7 64 64 64l320 0c35.3 0 64-28.7 64-64l0-242.7c0-17-6.7-33.3-18.7-45.3L352 50.7C340 38.7 323.7 32 306.7 32L64 32zm0 96c0-17.7 14.3-32 32-32l192 0c17.7 0 32 14.3 32 32l0 64c0 17.7-14.3 32-32 32L96 224c-17.7 0-32-14.3-32-32l0-64zM224 288a64 64 0 1 1 0 128 64 64 0 1 1 0-128z" />
                </svg>
            </button>
        </div>

        <component :is="indicatorMeta.icon" v-if="indicatorMeta && decoration" v-show="!editing"
            :class="['size-4 stroke-2 absolute right-2 top-4 -translate-y-1/2 pointer-events-none transition-opacity', indicatorMeta.class, { 'group-hover:opacity-0 pointer-coarse:opacity-0': !readonly && !disabled }]" />
        <PencilSquareIcon v-if="!readonly && !disabled && decoration" v-show="!editing"
            :class="['size-4 text-gray-400 dark:text-gray-300 absolute right-2 top-4 -translate-y-1/2 cursor-pointer transition-opacity', { 'opacity-0 group-hover:opacity-100 pointer-coarse:opacity-100': indicatorMeta }]"
            @click="startEdit" />
        <!--
            Kept invisible rather than transparent until hover: a see-through button still
            swallows clicks, and an accidental one here wipes the value instead of harmlessly
            opening the editor like the pencil does.
        -->
        <button v-if="showClosedClearButton" type="button" @click.stop="clear" v-tooltip="clearTooltip"
            :aria-label="clearTooltip"
            class="absolute right-8 top-4 -translate-y-1/2 cursor-pointer text-gray-400 dark:text-gray-300 hover:text-red-500 invisible opacity-0 transition-opacity group-hover:visible group-hover:opacity-100">
            <component :is="clearIcon" class="size-4 stroke-2" />
        </button>
    </div>
</template>

<script setup>
import { computed, onUnmounted, ref, useSlots, watch, watchEffect } from 'vue';
import { ArrowUpRightIcon, ArrowUturnLeftIcon, BanknotesIcon, CalendarDaysIcon, ChevronUpDownIcon, PencilSquareIcon, XCircleIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import TextInput from '@/Components/UI/TextInput.vue';
import ComboBox from '@/Components/UI/ComboBox.vue';
import CurrencyInput from '@/Components/UI/CurrencyInput.vue';
import { nlDate } from '@/Utilities/Utilities';

const emit = defineEmits(['update', 'revert', 'open', 'change']);

const model = defineModel();
const props = defineProps({
    // 'input' | 'textarea' | 'combobox'
    type: { type: String, default: 'input' },
    inputType: { type: String, default: 'text' },
    placeholder: { type: String, default: '' },
    readonly: { type: Boolean, default: false },
    error: { type: String, default: '' },
    // Combobox-only:
    options: { type: Array, default: () => [] },
    /** Passed straight to the ComboBox: what it says when it has nothing to offer. */
    emptyMessage: { type: String, default: '' },
    /**
     * A picker to edit with in place of the plain ComboBox, such as one that can
     * make a missing record. It takes what a ComboBox takes, plus `pickerProps`.
     */
    picker: { type: Object, default: null },
    pickerProps: { type: Object, default: () => ({}) },
    multiple: { type: Boolean, default: false },
    decoration: { type: Boolean, default: true },
    /**
     * Draws the field's own underline. Turn off where the surrounding row
     * already supplies a full-width divider — the pencil and the type-hint
     * icon stay, which `decoration: false` would also remove.
     */
    bordered: { type: Boolean, default: true },
    label: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    hasExternalSearching: { type: Boolean, default: false },
    searching: { type: Boolean, default: false },
    indicator: { type: String, default: '' },
    /**
     * Offers a button that empties the field, both while editing and while closed.
     * Only for fields the backend accepts as null — a required field has nothing
     * sensible to fall back to once wiped.
     */
    clearable: { type: Boolean, default: false },
});

const editing = ref(false);
const local = ref(model.value);
const rootRef = ref(null);
const slots = useSlots();
const close = () => { editing.value = false; };
// NO_SAVE = no save attempted in this edit session.
// anything else = the value we last submitted (and whose result we may still be waiting for).
const NO_SAVE = Symbol('no-save');
const lastSubmittedValue = ref(NO_SAVE);
// The model value at the start of the current edit session. Used by revert() —
// `model` itself is unreliable because save() may have already mutated it with
// the bad value the user typed.
const originalValue = ref(model.value);

const inErrorState = computed(() =>
    Boolean(props.error)
    && lastSubmittedValue.value !== NO_SAVE
    && local.value === lastSubmittedValue.value
);

// Map the semantic `inputType` to the actual HTML input `type`. We deliberately
// don't render <input type="number"> because the browser silently strips
// non-numeric characters to '' before we can send them — making it impossible
// to distinguish "user typed garbage" from "user cleared the field" on the
// server. Use plain text and let backend validation reject non-numeric input.
const htmlInputType = computed(() =>
    props.inputType === 'number' ? 'text' : props.inputType
);

const indicatorMeta = computed(() => {
    const kind = props.indicator
        || (props.inputType === 'date' ? 'date' : props.inputType === 'currency' ? 'currency' : '');
    if (kind === 'date') return { icon: CalendarDaysIcon, class: 'text-slate-400 dark:text-slate-500' };
    if (kind === 'link') return { icon: ArrowUpRightIcon, class: 'text-lavoro-blue dark:text-blue-400' };
    if (kind === 'currency') return { icon: BanknotesIcon, class: 'text-slate-400 dark:text-slate-500' };
    if (kind === 'select') return { icon: ChevronUpDownIcon, class: 'text-slate-400 dark:text-slate-500' };
    return null;
});

const isEmpty = (value) => value === null || value === undefined || value === '';

/**
 * Fields with their own `open` editor are excluded on purpose: a custom editor owns
 * its own controls, and would otherwise get the closed-state cross without a
 * matching one in the open state.
 */
const canClear = computed(() =>
    props.clearable
    && !props.readonly
    && !props.disabled
    && !slots.open
    && !isEmpty(editing.value ? local.value : model.value)
);

// The closed-state button rides along with the pencil, so it follows the same
// decoration switch — a field that hides its affordances hides this one too.
const showClosedClearButton = computed(() => !editing.value && props.decoration && canClear.value);

const clearIcon = computed(() => props.type === 'combobox' ? XCircleIcon : XMarkIcon);

const clearTooltip = computed(() =>
    props.inputType === 'date' ? 'Datum wissen' : 'Veld leegmaken'
);

// Room on the right for the icons the closed state parks there: the pencil alone,
// or the pencil plus the cross.
const closedPadding = computed(() =>
    editing.value ? '' : showClosedClearButton.value ? 'pr-10' : 'pr-5'
);

const currencyFormatter = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' });

const displayValue = computed(() => {
    if (isEmpty(model.value)) {
        return props.placeholder;
    }
    if (props.inputType === 'date') {
        return nlDate(model.value);
    }
    if (props.inputType === 'currency') {
        const num = Number(model.value);
        return Number.isNaN(num) ? model.value : currencyFormatter.format(num);
    }
    return model.value;
});

watchEffect(() => {
    if (!editing.value) local.value = model.value;
});

function startEdit() {
    emit('open');
    editing.value = true;
    local.value = model.value;
    originalValue.value = model.value;
    lastSubmittedValue.value = NO_SAVE;
}

function onWrapperClick(event) {
    if (editing.value || props.readonly || props.disabled) return;
    // If the click landed on (or inside) a link, let the navigation happen without
    // entering edit mode — flashing the editor open milliseconds before unmounting is bad UX.
    if (event.target.closest('a')) return;
    startEdit();
}

let closeTimer = null;

function commit(value) {
    if (props.inputType === 'number' && typeof value === 'string') {
        value = value.replace(',', '.');
    }
    lastSubmittedValue.value = value;
    model.value = value;
    emit('update', value);
}

function save() {
    commit(local.value);

    clearTimeout(closeTimer);
    closeTimer = setTimeout(() => {
        if (lastSubmittedValue.value === NO_SAVE) return; // revert ran
        if (props.error) return; // validation failed — keep open
        editing.value = false;
        lastSubmittedValue.value = NO_SAVE;
    }, 200);
}

// Wiping goes through save() so a closed field that the backend rejects still
// reopens with its error, exactly as a typed-in value would. Clearing a closed
// field skips startEdit(), so it has to take the snapshot revert() needs itself —
// while editing, startEdit() already captured a value save() may since have
// overwritten, and that older one is the right thing to go back to.
function clear() {
    if (!editing.value) {
        originalValue.value = model.value;
    }
    local.value = null;
    save();
}

function revert() {
    clearTimeout(closeTimer);
    local.value = originalValue.value;
    model.value = originalValue.value;
    editing.value = false;
    lastSubmittedValue.value = NO_SAVE;
    emit('revert');
}

// Combobox selection saves immediately — there's no save button in combobox mode
// because selecting an option is itself the commit action. Multi-select keeps the
// editor open across selections so several options can be (de)selected in a row;
// it closes on an outside click. Single-select still closes after choosing.
function onComboBoxSelect(value) {
    local.value = value;
    if (props.multiple) {
        commit(value);
    } else {
        save();
    }
}

function handleOutsideClick(e) {
    if (rootRef.value && !rootRef.value.contains(e.target)) {
        // The combobox dropdown is teleported to <body>, so a click on an option
        // lands outside rootRef — don't treat that as leaving the field.
        if (e.target.closest('[data-combobox-dropdown]')) return;
        // So is a dialog the picker opened on top to make a missing record:
        // closing the field there would take that dialog down with it. A dialog
        // the field itself sits in is just its surroundings.
        const dialog = e.target.closest('[role="dialog"]');
        if (dialog && !dialog.contains(rootRef.value)) return;
        if (inErrorState.value) return;
        if (slots.open) {
            editing.value = false;
        } else if (props.type === 'combobox' && props.multiple) {
            editing.value = false; // already committed on each selection
        } else {
            save();
        }
    }
}

watch(editing, (isEditing) => {
    if (isEditing) {
        document.addEventListener('click', handleOutsideClick);
    } else {
        document.removeEventListener('click', handleOutsideClick);
    }
});

watch(() => props.error, (err) => {
    if (err) {
        editing.value = true;
        if (lastSubmittedValue.value === NO_SAVE) {
            lastSubmittedValue.value = local.value;
        }
    } else if (lastSubmittedValue.value !== NO_SAVE) {
        // Error cleared after a save we were tracking → success, close the field.
        editing.value = false;
        lastSubmittedValue.value = NO_SAVE;
    }
}, { flush: 'post' });

onUnmounted(() => {
    document.removeEventListener('click', handleOutsideClick);
    clearTimeout(closeTimer);
});
</script>