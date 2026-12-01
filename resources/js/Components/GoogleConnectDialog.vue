<template>
    <ModalDialog :open="open" title="Eén vinkje bij Google" @update:open="$emit('update:open', $event)">
        <div class="space-y-4">
            <div class="relative mx-auto h-[210px] w-[320px] max-w-full overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm dark:border-slate-600 dark:bg-slate-50"
                aria-hidden="true">
                <div class="absolute top-4 right-4 left-4 flex items-center gap-2">
                    <span class="flex size-6 items-center justify-center rounded-full bg-lavoro-blue text-[11px] font-bold text-white">L</span>
                    <span class="truncate text-[11px] font-semibold text-gray-800">Lavoro wil toegang tot je account</span>
                </div>

                <div class="absolute top-[52px] right-4 left-4 flex h-9 items-center justify-between border-b border-gray-100">
                    <span class="text-[11px] text-gray-500">Selecteer alles</span>
                    <span class="size-[18px] rounded-[3px] border-2 border-gray-400"></span>
                </div>

                <div class="consent-row absolute top-[92px] right-2 left-2 flex h-[52px] items-center gap-2 rounded-md px-2">
                    <CalendarDaysIcon class="size-5 flex-none text-lavoro-blue" />
                    <div class="min-w-0 flex-1 leading-tight">
                        <p class="text-[11px] font-semibold text-gray-800">Google Agenda</p>
                        <p class="text-[10px] text-gray-500">Agenda's maken en de afspraken daarin beheren</p>
                    </div>
                    <span class="consent-box flex size-[18px] flex-none items-center justify-center rounded-[3px] border-2 border-gray-400">
                        <CheckIcon class="consent-check size-3.5 stroke-[3] text-white" />
                    </span>
                </div>

                <span class="consent-button absolute top-[162px] right-4 rounded-full bg-lavoro-blue px-4 py-1.5 text-[11px] font-medium text-white">Doorgaan</span>

                <svg class="consent-cursor absolute top-0 right-0 size-5 drop-shadow" viewBox="0 0 20 20">
                    <path d="M2 1 L2 16 L6 12 L9 18 L11.5 17 L8.5 11 L14 11 Z" fill="#111827" stroke="white"
                        stroke-width="1.2" stroke-linejoin="round" />
                </svg>
            </div>

            <p class="text-sm text-gray-700 dark:text-slate-300">
                Google vraagt zo meteen waar Lavoro bij mag.
                <strong class="font-semibold text-gray-900 dark:text-white">Vink het vakje bij Google Agenda aan</strong>
                voordat je op Doorgaan klikt. Staat het uit, dan kan Lavoro je afspraken niet in je agenda zetten en
                moet je opnieuw beginnen.
            </p>
            <p class="text-xs text-gray-500 dark:text-slate-400">
                Lavoro maakt in Google een eigen agenda "Lavoro" en blijft van je andere agenda's af.
            </p>
        </div>

        <template #footer>
            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <button type="button"
                    class="inline-flex justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                    @click="$emit('update:open', false)">
                    Annuleren
                </button>
                <a href="/google/oauth/start"
                    class="inline-flex justify-center rounded-md bg-lavoro-blue px-4 py-2 text-sm font-medium text-white shadow hover:opacity-90">
                    Begrepen, naar Google
                </a>
            </div>
        </template>
    </ModalDialog>
</template>

<script setup>
import { CalendarDaysIcon, CheckIcon } from '@heroicons/vue/24/outline'
import ModalDialog from '@/Components/UI/ModalDialog.vue'

defineProps({ open: { type: Boolean, required: true } })

defineEmits(['update:open'])
</script>

<style scoped>
.consent-cursor {
    animation: consent-cursor 6s ease-in-out infinite;
}

.consent-box {
    animation: consent-box 6s step-end infinite;
}

.consent-check {
    animation: consent-check 6s step-end infinite;
}

.consent-row {
    animation: consent-row 6s ease-in-out infinite;
}

.consent-button {
    animation: consent-button 6s ease-in-out infinite;
}

@keyframes consent-cursor {
    0% {
        transform: translate(-160px, 215px);
        opacity: 0;
    }

    10% {
        transform: translate(-160px, 190px);
        opacity: 1;
    }

    35% {
        transform: translate(-9px, 115px) scale(1);
    }

    39% {
        transform: translate(-9px, 115px) scale(0.8);
    }

    43% {
        transform: translate(-9px, 115px) scale(1);
    }

    68% {
        transform: translate(-42px, 170px) scale(1);
    }

    72% {
        transform: translate(-42px, 170px) scale(0.8);
    }

    76% {
        transform: translate(-42px, 170px) scale(1);
        opacity: 1;
    }

    92%,
    100% {
        transform: translate(-42px, 170px);
        opacity: 0;
    }
}

@keyframes consent-box {
    0% {
        background-color: transparent;
        border-color: #9ca3af;
    }

    39% {
        background-color: var(--color-lavoro-blue);
        border-color: var(--color-lavoro-blue);
    }

    96% {
        background-color: transparent;
        border-color: #9ca3af;
    }
}

@keyframes consent-check {
    0% {
        opacity: 0;
    }

    39% {
        opacity: 1;
    }

    96% {
        opacity: 0;
    }
}

@keyframes consent-row {

    0%,
    25%,
    50%,
    100% {
        background-color: transparent;
    }

    35%,
    42% {
        background-color: color-mix(in srgb, var(--color-lavoro-blue) 8%, transparent);
    }
}

@keyframes consent-button {

    0%,
    70%,
    78%,
    100% {
        transform: scale(1);
        filter: none;
    }

    72%,
    75% {
        transform: scale(0.94);
        filter: brightness(0.85);
    }
}

@media (prefers-reduced-motion: reduce) {

    .consent-cursor {
        animation: none;
        transform: translate(-9px, 115px);
    }

    .consent-box {
        animation: none;
        background-color: var(--color-lavoro-blue);
        border-color: var(--color-lavoro-blue);
    }

    .consent-check,
    .consent-row,
    .consent-button {
        animation: none;
    }
}
</style>
