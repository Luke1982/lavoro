<template>
    <div>
        <TransitionGroup v-if="rows.length" tag="ul" name="certification-row"
            class="divide-y divide-gray-100 dark:divide-slate-700 border border-gray-200 dark:border-slate-700 rounded mb-3">
            <li v-for="row in rows" :key="row.id"
                class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-sm text-gray-700 dark:text-gray-300">
                <span class="flex-1 min-w-40">{{ row.name }}</span>
                <span class="text-xs px-2 py-0.5 rounded-full transition-colors duration-300" :class="row.validity.classes">
                    {{ row.validity.label }}
                </span>
                <template v-if="canAssign">
                    <label :for="`valid-until-${row.id}`" class="text-xs text-gray-500 dark:text-slate-400">tot</label>
                    <input :id="`valid-until-${row.id}`" type="date" :value="row.pivot.valid_until"
                        class="rounded border-gray-300 dark:border-slate-600 dark:bg-slate-700 text-sm py-1 px-2"
                        @change="(event) => renew(row, event.target.value)" />
                    <button type="button" aria-label="Trek deze certificering in" v-tooltip="'Trek deze certificering in'"
                        class="text-red-400 hover:text-red-600 dark:hover:text-red-400 text-base leading-none"
                        @click="revoke(row)">×</button>
                </template>
                <span v-else-if="row.pivot.valid_until" class="text-xs text-gray-500 dark:text-slate-400">
                    tot {{ nlDate(row.pivot.valid_until) }}
                </span>
                <p v-if="errors[row.id]" class="basis-full text-xs text-red-500">{{ errors[row.id] }}</p>
            </li>
        </TransitionGroup>
        <p v-else class="text-sm text-gray-400 mb-3">Geen certificeringen.</p>

        <template v-if="canAssign">
            <button type="button" class="text-sm text-blue-600 dark:text-blue-400 hover:underline" :aria-expanded="adding"
                @click="toggleAdding">+ Toekennen</button>
            <FoldPanel :open="adding">
                <form @submit.prevent="certify"
                    class="mt-2 space-y-3 border border-gray-200 dark:border-slate-600 rounded p-3 bg-gray-50 dark:bg-slate-800/50">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs text-gray-500 dark:text-slate-400 mb-1">Certificering</label>
                            <ComboBox v-model="form.certification_id" :options="available" placeholder="Kies een certificering…" />
                            <p v-if="form.errors.certification_id" class="text-xs text-red-500 mt-1">{{ form.errors.certification_id }}</p>
                            <p v-else-if="!allCertifications.length" class="text-xs text-gray-500 dark:text-slate-400 mt-1">
                                Er zijn nog geen certificeringen; maak ze aan onder Gebruikers → Certificeringen.
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500 dark:text-slate-400 mb-1">Geldig tot (optioneel)</label>
                            <input v-model="form.valid_until" type="date"
                                class="block w-full rounded border-gray-300 dark:border-slate-600 dark:bg-slate-700 text-sm py-2 px-3" />
                            <p v-if="form.errors.valid_until" class="text-xs text-red-500 mt-1">{{ form.errors.valid_until }}</p>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" :disabled="form.processing"
                            class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-sm rounded">
                            Toekennen
                        </button>
                        <button type="button" @click="closeForm"
                            class="px-3 py-1.5 text-sm text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-300">
                            Annuleren
                        </button>
                    </div>
                </form>
            </FoldPanel>
        </template>
    </div>
</template>
<script setup>
import { computed, reactive, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import ComboBox from '@/Components/UI/ComboBox.vue'
import FoldPanel from '@/Components/UI/FoldPanel.vue'
import { nlDate } from '@/Utilities/Utilities'
import { certificationValidity } from '@/Utilities/certificationValidity'

const props = defineProps({
    user: { type: Object, required: true },
    certifications: { type: Array, default: () => [] },
    allCertifications: { type: Array, default: () => [] },
    canAssign: { type: Boolean, default: false },
})

const RELOAD = ['certifications', 'allCertifications', 'activities']

const adding = ref(false)
const errors = reactive({})
const form = useForm({ certification_id: null, valid_until: '' })

const rows = computed(() => props.certifications.map(certification => ({
    ...certification,
    validity: certificationValidity(certification.pivot.valid_until),
})))

const available = computed(() => {
    const held = new Set(props.certifications.map(certification => certification.id))

    return props.allCertifications.filter(certification => !held.has(certification.id))
})

const url = (certification) => `/users/${props.user.id}/certifications/${certification.id}`

/** The form is emptied as it opens, while nothing of it is on screen, never as it folds shut. */
function toggleAdding() {
    if (!adding.value) {
        form.reset()
        form.clearErrors()
    }
    adding.value = !adding.value
}

function certify() {
    form.post(`/users/${props.user.id}/certifications`, { preserveScroll: true, only: RELOAD, onSuccess: closeForm })
}

function renew(certification, validUntil) {
    router.put(url(certification), { valid_until: validUntil }, {
        preserveScroll: true,
        only: RELOAD,
        onSuccess: () => delete errors[certification.id],
        onError: (bag) => { errors[certification.id] = bag.valid_until },
    })
}

function revoke(certification) {
    if (!confirm(`Weet je zeker dat je de certificering "${certification.name}" wilt intrekken?`)) return
    router.delete(url(certification), { preserveScroll: true, only: RELOAD })
}

function closeForm() {
    adding.value = false
}
</script>
<style scoped>
.certification-row-enter-active,
.certification-row-leave-active {
    transition: opacity 200ms ease, transform 200ms ease;
}

.certification-row-enter-from,
.certification-row-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}
</style>
