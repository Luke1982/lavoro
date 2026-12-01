<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import SelectMenuComponent from '@/Components/UI/SelectMenuComponent.vue';
import { initials } from '@/Utilities/Utilities';

const props = defineProps({
    users: { type: Array, required: true },
    grants: { type: Array, required: true },
});

const selected_user_id = ref(props.users[0]?.id ?? null);
const add_viewer_id = ref(null);

const selected_user = computed(() => props.users.find((u) => u.id === selected_user_id.value));

const viewers_for_selected = computed(() =>
    props.grants
        .filter((g) => g.owner_user_id === selected_user_id.value && g.viewer_user)
        .map((g) => ({ grant_id: g.id, user: g.viewer_user }))
);

const grant_count_by_user = computed(() => {
    const map = {};
    for (const g of props.grants) {
        map[g.owner_user_id] = (map[g.owner_user_id] ?? 0) + 1;
    }
    return map;
});

const available_to_add = computed(() => {
    const granted_ids = new Set(viewers_for_selected.value.map((v) => v.user.id));
    return props.users.filter((u) => u.id !== selected_user_id.value && !granted_ids.has(u.id));
});

const add_viewer_options = computed(() =>
    available_to_add.value.map((u) => ({ value: u.id, title: u.name, shortTitle: u.name }))
);

watch(add_viewer_id, (new_value) => {
    if (new_value === null || new_value === undefined) return;
    router.post(
        '/admin/calendar-grants',
        {
            owner_user_id: selected_user_id.value,
            viewer_user_id: new_value,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                add_viewer_id.value = null;
            },
        },
    );
});

function removeViewer(viewer) {
    if (!confirm(viewer.user.name + ' ziet de agenda van ' + selected_user.value?.name + ' dan niet meer. Doorgaan?')) return;
    router.delete(`/admin/calendar-grants/${viewer.grant_id}`, { preserveScroll: true, preserveState: true });
}
</script>

<template>
    <div class="p-6 max-w-5xl">
        <div class="mb-6">
            <h1 class="text-xl font-semibold text-gray-900 dark:text-white">Agenda-toegang</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Kies een medewerker en bepaal welke collega's diens afspraken in hun eigen Google Agenda zien.
            </p>
        </div>

        <div class="grid gap-6 lg:grid-cols-[18rem_1fr]">
            <div>
                <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    Medewerkers
                </h2>
                <ul
                    class="divide-y divide-gray-100 dark:divide-slate-800 bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-800 shadow-sm overflow-hidden">
                    <li v-for="user in users" :key="user.id">
                        <button type="button" @click="selected_user_id = user.id"
                            class="w-full px-4 py-2.5 flex items-center gap-3 text-left transition-colors"
                            :class="user.id === selected_user_id
                                ? 'bg-lavoro-blue/10 dark:bg-lavoro-blue/20'
                                : 'hover:bg-gray-50 dark:hover:bg-slate-800'">
                            <span
                                class="flex-none flex items-center justify-center size-8 rounded-full text-xs font-semibold"
                                :class="user.id === selected_user_id
                                    ? 'bg-lavoro-blue text-white'
                                    : 'bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-slate-200'">
                                {{ initials(user.name) }}
                            </span>
                            <span class="flex-1 min-w-0 text-sm truncate"
                                :class="user.id === selected_user_id
                                    ? 'font-semibold text-gray-900 dark:text-white'
                                    : 'font-medium text-gray-800 dark:text-gray-200'">
                                {{ user.name }}
                            </span>
                            <span v-if="grant_count_by_user[user.id]"
                                class="flex-none inline-flex items-center rounded-full bg-lavoro-green/20 text-gray-800 dark:text-gray-100 px-2 py-0.5 text-[0.65rem] font-medium">
                                {{ grant_count_by_user[user.id] }}
                            </span>
                        </button>
                    </li>
                    <li v-if="users.length === 0" class="px-4 py-3 text-sm text-gray-400">
                        Nog geen medewerkers.
                    </li>
                </ul>
            </div>

            <div v-if="selected_user">
                <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    Wie ziet de agenda van {{ selected_user.name }}?
                </h2>

                <ul
                    class="divide-y divide-gray-100 dark:divide-slate-800 bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-800 shadow-sm">
                    <li v-for="viewer in viewers_for_selected" :key="viewer.grant_id"
                        class="px-4 py-2.5 flex items-center gap-3">
                        <span
                            class="flex-none flex items-center justify-center size-8 rounded-full bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-slate-200 text-xs font-semibold">
                            {{ initials(viewer.user.name) }}
                        </span>
                        <span class="flex-1 min-w-0 text-sm font-medium text-gray-800 dark:text-gray-200 truncate">
                            {{ viewer.user.name }}
                        </span>
                        <button type="button" @click="removeViewer(viewer)"
                            class="flex-none text-sm text-red-600 dark:text-red-400 hover:underline">
                            Intrekken
                        </button>
                    </li>
                    <li v-if="viewers_for_selected.length === 0" class="px-4 py-3 text-sm text-gray-400">
                        Nog niemand. Alleen {{ selected_user.name }} ziet deze agenda.
                    </li>
                </ul>

                <div class="mt-4 max-w-sm">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                        Collega toegang geven
                    </label>
                    <SelectMenuComponent v-model="add_viewer_id" :options="add_viewer_options"
                        label="Kies een collega" />
                </div>
            </div>
        </div>
    </div>
</template>
