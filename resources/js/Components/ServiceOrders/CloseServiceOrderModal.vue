<template>
    <ModalDialog :open="open" title="Werkbon afronden en ondertekenen" max-width-class="sm:max-w-3xl"
        @update:open="handleDialogUpdateOpen">
        <div class="max-h-[65vh] space-y-8 overflow-y-auto pr-1">
            <SignoffSection title="Uitgevoerde werkzaamheden" :count="allTaskInstances.length"
                data-tour="signoff.summary">
                <p v-if="description"
                    class="mb-4 whitespace-pre-line rounded-lavoro-sm bg-gray-50 px-4 py-3 text-sm text-gray-700 dark:bg-slate-800/60 dark:text-slate-300">
                    {{ description }}
                </p>
                <TaskInstancesSummary :instances="allTaskInstances" />
            </SignoffSection>

            <SignoffSection v-if="tickets.length > 0" title="Storingen" :count="tickets.length">
                <ul
                    class="divide-y divide-gray-100 rounded-lavoro-sm border border-gray-200 dark:divide-slate-800 dark:border-slate-700">
                    <li v-for="ticket in tickets" :key="ticket.id"
                        class="flex items-start justify-between gap-4 px-4 py-2.5 text-sm">
                        <div class="min-w-0">
                            <p class="text-gray-800 dark:text-slate-200">{{ ticket.subject }}</p>
                            <p v-if="ticket.asset?.product" class="mt-0.5 text-gray-500 dark:text-slate-400">
                                {{ ticket.asset.product.product_type.name }}: {{ ticket.asset.product.brand.name }}
                                {{ ticket.asset.product.model }}
                                <span v-if="ticket.asset.serial_number">({{ ticket.asset.serial_number }})</span>
                            </p>
                        </div>
                        <span :class="[isSolved(ticket)
                            ? 'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-950/40 dark:text-green-400 dark:ring-green-800'
                            : 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-800',
                            'inline-flex flex-none items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset']">
                            {{ isSolved(ticket) ? 'Opgelost' : ticket.status }}
                        </span>
                    </li>
                </ul>
            </SignoffSection>

            <SignoffSection title="Materialen" :count="materialRows.length">
                <ul v-if="materialRows.length > 0"
                    class="divide-y divide-gray-100 rounded-lavoro-sm border border-gray-200 dark:divide-slate-800 dark:border-slate-700">
                    <li v-for="row in materialRows" :key="row.key"
                        class="flex items-baseline justify-between gap-4 px-4 py-2.5 text-sm">
                        <span class="min-w-0 text-gray-800 dark:text-slate-200">{{ row.name }}</span>
                        <span class="flex-none tabular-nums text-gray-500 dark:text-slate-400">{{ row.quantity }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-gray-400 dark:text-slate-500">Geen materialen gebruikt.</p>
            </SignoffSection>

            <SignoffSection title="Foto's" :count="customerImages.length">
                <div v-if="customerImages.length > 0" class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                    <a v-for="image in customerImages" :key="image.id" :href="imageFileUrl(image)" data-type="image"
                        :data-description="imageLightboxDescription(image)"
                        class="close-modal-lightbox block aspect-square overflow-hidden rounded-md ring-1 ring-gray-200 dark:ring-slate-700">
                        <img :src="imageFileUrl(image)" :alt="image.name" class="h-full w-full object-cover" />
                    </a>
                </div>
                <p v-else class="text-sm text-gray-400 dark:text-slate-500">Geen foto's.</p>
            </SignoffSection>

            <SignoffSection v-if="serviceOrder.remarks.length > 0" title="Opmerkingen"
                :count="serviceOrder.remarks.length">
                <RemarksComponent remarkable-type="App\Models\ServiceOrder" :remarkable-id="serviceOrder.id"
                    :comments="serviceOrder.remarks" :disabled="true" :bare="true" />
            </SignoffSection>

            <div class="flex items-center justify-between gap-4 rounded-lavoro-sm border p-4"
                :class="serviceOrder.work_completed
                    ? 'border-green-200 bg-green-50 dark:border-green-900 dark:bg-green-950/30'
                    : 'border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/30'"
                data-tour="signoff.done">
                <div>
                    <h3 class="font-semibold text-gray-900 dark:text-slate-100">Werkzaamheden gereed</h3>
                    <p class="text-sm text-gray-600 dark:text-slate-400">
                        {{ workCompletedHint }}
                    </p>
                </div>
                <SwitchComponent :model-value="serviceOrder.work_completed" :disabled="serviceOrder.is_closed"
                    @update:modelValue="(v) => emit('update-work-completed', v)" />
            </div>

            <SignoffSection title="Handtekening klant" data-tour="signoff.signature">
                <div v-if="isSigned && !isResigning"
                    class="rounded-lavoro-sm border border-gray-200 p-4 dark:border-slate-700">
                    <p class="text-sm text-gray-500 dark:text-slate-400">
                        Getekend door
                        <span class="font-semibold text-gray-900 dark:text-slate-100">{{ serviceOrder.signed_by }}</span>
                    </p>
                    <img :src="serviceOrder.signature_base64" alt="Handtekening"
                        class="mt-3 max-h-32 rounded bg-white p-2">
                    <button v-if="!serviceOrder.is_closed" type="button" @click="startResigning"
                        class="mt-3 cursor-pointer text-sm text-lavoro-blue underline dark:text-blue-400">
                        Opnieuw ondertekenen
                    </button>
                </div>
                <div v-else-if="!serviceOrder.is_closed">
                    <TextInput v-model="signedByInput" label="Naam van wie tekent" class="mb-4" />
                    <SignaturePad ref="signaturePadRef" />
                </div>
                <p v-else class="text-sm text-gray-400 dark:text-slate-500">Deze werkbon is niet ondertekend.</p>
            </SignoffSection>

            <div v-if="plannedAfterToday && !serviceOrder.is_closed"
                class="flex items-start gap-3 rounded-md bg-orange-50 p-3 ring-1 ring-orange-300 dark:bg-orange-950/40 dark:ring-orange-800">
                <TriangleAlert class="size-5 shrink-0 text-orange-500" aria-hidden="true" />
                <p class="text-sm text-gray-800 dark:text-orange-100">
                    <span class="font-semibold">Let op, deze bon is in de toekomst nog ingepland.</span>
                    Er staat nog een afspraak op een latere dag, dus het werk is mogelijk nog niet klaar.
                </p>
            </div>
        </div>

        <template #footer>
            <div v-if="!serviceOrder.is_closed && isEditing" class="flex items-center justify-end gap-4">
                <button v-if="mayCloseUnsigned" type="button" @click="emit('close-unsigned')"
                    class="mr-auto cursor-pointer text-sm text-gray-600 underline hover:text-gray-900 dark:text-slate-400 dark:hover:text-slate-200">
                    Werkbon sluiten zonder handtekening
                </button>
                <p v-if="missingForConfirm" class="text-sm text-gray-500 dark:text-slate-400">{{ missingForConfirm }}</p>
                <button type="button" :disabled="!canConfirm" @click="triggerConfirm" :class="[
                    'px-4 py-2 text-sm font-semibold text-white rounded-md',
                    canConfirm ? 'bg-green-600 hover:bg-green-700 cursor-pointer' : 'bg-gray-300 dark:bg-slate-700 cursor-not-allowed'
                ]">
                    Akkoord
                </button>
            </div>
            <div v-else class="flex justify-end">
                <button type="button" @click="handleDialogUpdateOpen(false)"
                    class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md hover:bg-gray-50 dark:hover:bg-slate-700 cursor-pointer">
                    Sluiten
                </button>
            </div>
        </template>
    </ModalDialog>
</template>

<script setup>
import { ref, computed, watch, nextTick, onUnmounted } from 'vue';
import GLightbox from 'glightbox';
import 'glightbox/dist/css/glightbox.min.css';
import { TriangleAlert } from '@lucide/vue';
import ModalDialog from '@/Components/UI/ModalDialog.vue';
import RemarksComponent from '@/Components/RemarksComponent.vue';
import SignoffSection from '@/Components/ServiceOrders/SignoffSection.vue';
import TaskInstancesSummary from '@/Components/ServiceOrders/TaskInstancesSummary.vue';
import SignaturePad from '@/Components/UI/SignaturePad.vue';
import SwitchComponent from '@/Components/UI/SwitchComponent.vue';
import TextInput from '@/Components/UI/TextInput.vue';
import { useScrollLock } from '@/Composables/useScrollLock.js';
import { imageFileUrl, customerImagesOf } from '@/Utilities/imageFiles.js';
import { imageLightboxDescription } from '@/Utilities/imageCaptions.js';
import { nlQuantity } from '@/Utilities/Utilities.js';
import { lineUnitName } from '@/Utilities/materialUnits.js';

const props = defineProps({
    open: { type: Boolean, required: true },
    serviceOrder: { type: Object, required: true },
    allTaskInstances: { type: Array, default: () => [] },
    materials: { type: Array, default: () => [] },
    freeformMaterials: { type: Array, default: () => [] },
    /** Whether an appointment of this werkbon falls on a later day: the work may not be done yet. */
    plannedAfterToday: { type: Boolean, default: false },
    /** Whether the reader may close this werkbon as it is, unsigned. */
    mayCloseUnsigned: { type: Boolean, default: false },
});

const emit = defineEmits(['update:open', 'confirm', 'update-work-completed', 'close-unsigned']);

const { lock: lockScroll, unlock: unlockScroll } = useScrollLock();

const isResigning = ref(false);
const didLock = ref(false);
const signedByInput = ref(props.serviceOrder.signed_by || '');
const signaturePadRef = ref(null);

const customerImages = computed(() => customerImagesOf(props.serviceOrder));

const isSigned = computed(() =>
    !!(props.serviceOrder.signed_by ?? '').toString().trim()
    && !!(props.serviceOrder.signature_base64 ?? '').toString().trim()
);
const isEditing = computed(() => !isSigned.value || isResigning.value);
const hasName = computed(() => signedByInput.value.trim().length > 0);
const hasSignature = computed(() => !!signaturePadRef.value && !signaturePadRef.value.isEmpty());
const canConfirm = computed(() => hasName.value && hasSignature.value);

const missingForConfirm = computed(() => {
    if (!hasName.value && !hasSignature.value) {
        return 'Vul een naam in en laat de klant tekenen.';
    }
    if (!hasName.value) {
        return 'Vul de naam in van wie tekent.';
    }
    return hasSignature.value ? null : 'Laat de klant tekenen.';
});

const description = computed(() => (props.serviceOrder.description ?? '').trim());

const tickets = computed(() => props.serviceOrder.tickets ?? []);

function isSolved(ticket) {
    return (ticket.status ?? '').toLowerCase() === 'gesloten';
}

const materialRows = computed(() => [
    ...props.materials.map(material => ({
        key: 'material-' + material.pivot.id,
        name: material.name,
        quantity: [nlQuantity(material.pivot.quantity), lineUnitName(material)].filter(Boolean).join(' '),
    })),
    ...props.freeformMaterials.map(freeform => ({
        key: 'freeform-' + freeform.id,
        name: freeform.description,
        quantity: nlQuantity(freeform.quantity),
    })),
]);

const workCompletedHint = computed(() => {
    if (props.serviceOrder.is_closed) {
        return 'De werkbon is gesloten, dit kan niet meer worden gewijzigd.';
    }
    return props.serviceOrder.work_completed
        ? 'Al het werk op locatie is klaar. Zet uit als er nog iets moet gebeuren.'
        : 'Er moet op locatie nog werk gebeuren.';
});

function startResigning() {
    isResigning.value = true;
    signedByInput.value = props.serviceOrder.signed_by || '';
}

function triggerConfirm() {
    if (!canConfirm.value) return;
    emit('confirm', {
        signed_by: signedByInput.value.trim(),
        signature_base64: signaturePadRef.value.getDataUrl(),
    });
}

function handleDialogUpdateOpen(newOpen) {
    if (newOpen) {
        emit('update:open', true);
        return;
    }
    if (!props.serviceOrder.is_closed && isEditing.value && canConfirm.value) {
        triggerConfirm();
        return;
    }
    isResigning.value = false;
    emit('update:open', false);
}

let lightbox = null;

watch(() => props.open, async (isOpen) => {
    if (isOpen) {
        isResigning.value = false;
        signedByInput.value = props.serviceOrder.signed_by || '';
        lockScroll();
        didLock.value = true;
        await nextTick();
        lightbox = GLightbox({
            selector: '.close-modal-lightbox',
            touchNavigation: true,
            loop: true,
            zoomable: true,
            closeEffect: 'none',
        });
        lightbox.on('open', lockScroll);
        lightbox.on('close', unlockScroll);
    } else {
        unlockScroll();
        didLock.value = false;
        lightbox?.destroy();
        lightbox = null;
    }
});

onUnmounted(() => {
    if (didLock.value) {
        unlockScroll();
        didLock.value = false;
    }
    lightbox?.destroy();
});
</script>
