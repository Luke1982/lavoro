<template>
    <Head title="Rechten per plek" />

    <h2 class="mb-1 text-xl font-semibold">Rechten per plek</h2>
    <p class="mb-5 text-sm text-slate-500 dark:text-slate-400">
        Welke rechten een buitendienst- en een binnendienstplek mogen dragen, voor elke klant hetzelfde.
        Staat een vinkje uit, dan heeft een gebruiker op die plek het recht niet, ook als een rol het geeft.
        Een wijziging telt vanaf het volgende verzoek van die gebruiker. Mag een plek de rol
        <strong>admin</strong> dragen, dan mag een admin daar alles, wat de andere vinkjes ook zeggen.
    </p>

    <input v-model="search" type="search" placeholder="Zoek op naam of omschrijving"
        class="panel-field mb-4 w-full md:w-96">

    <PanelSection v-for="group in groups" :key="group.resource" :title="group.resource" class="mb-4">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[40rem] table-fixed text-left">
                <colgroup>
                    <col class="w-96">
                    <col>
                    <col class="w-32">
                    <col class="w-32">
                </colgroup>
                <thead class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-2 pr-3">Recht</th>
                        <th class="py-2 pr-3">Omschrijving</th>
                        <th class="py-2 pr-3 text-center">Buitendienst</th>
                        <th class="py-2 text-center">Binnendienst</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rule in group.rules" :key="rule.id" class="border-t border-slate-200 dark:border-slate-700">
                        <td class="py-2 pr-3">
                            <code class="text-sm text-slate-500 [overflow-wrap:anywhere] dark:text-slate-400">
                                <template v-for="(part, index) in rule.name.split('.')" :key="index"><template v-if="index">.<wbr></template>{{ part }}</template>
                            </code>
                        </td>
                        <td class="py-2 pr-3">
                            {{ rule.label }}
                            <span v-if="errors[rule.id]" class="mt-1 block text-xs font-semibold text-red-700 dark:text-red-300">
                                {{ errors[rule.id] }}
                            </span>
                        </td>
                        <td class="py-2 pr-3 text-center">
                            <input type="checkbox" :checked="rule.field_allowed" :aria-label="`${rule.name} buitendienst`"
                                @change="save(rule, 'field_allowed', $event.target)">
                        </td>
                        <td class="py-2 text-center">
                            <input type="checkbox" :checked="rule.office_allowed" :aria-label="`${rule.name} binnendienst`"
                                @change="save(rule, 'office_allowed', $event.target)">
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </PanelSection>

    <p v-if="!groups.length" class="text-sm text-slate-500 dark:text-slate-400">Geen rechten gevonden.</p>
</template>

<script setup>
import PanelSection from '@/Components/Landlord/PanelSection.vue'
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({
    rules: { type: Array, required: true },
})

const search = ref('')

/** Gegroepeerd op het deel voor de eerste punt, zoals op het rollenscherm van de klant. */
const groups = computed(() => {
    const term = search.value.trim().toLowerCase()
    const grouped = {}

    for (const rule of props.rules) {
        if (term && !rule.name.toLowerCase().includes(term) && !rule.label.toLowerCase().includes(term)) {
            continue
        }

        const resource = rule.name.split('.')[0]
        grouped[resource] ??= []
        grouped[resource].push(rule)
    }

    return Object.keys(grouped).sort().map((resource) => ({ resource, rules: grouped[resource] }))
})

const errors = ref({})

/** Mislukt het opslaan, dan springt het vinkje terug: anders toont het iets wat niet geldt. */
const save = (rule, column, checkbox) => router.put(`/beheer/rechten/${rule.id}`, {
    field_allowed: rule.field_allowed,
    office_allowed: rule.office_allowed,
    [column]: checkbox.checked,
}, {
    preserveScroll: true,
    preserveState: true,
    onError: (messages) => {
        checkbox.checked = rule[column]
        errors.value[rule.id] = Object.values(messages)[0]
    },
    onSuccess: () => { delete errors.value[rule.id] },
})
</script>
