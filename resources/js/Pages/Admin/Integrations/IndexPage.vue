<template>
    <div class="space-y-6 max-w-4xl">
        <div class="p-4 bg-white rounded-md dark:bg-slate-800 shadow-sm dark:shadow-none ring-1 ring-gray-900/5 dark:ring-slate-700"
            data-tour="koppelingen.intro">
            <div class="flex items-center justify-between gap-4">
                <h1 class="text-xl font-semibold text-gray-900 dark:text-white">Koppelingen</h1>
                <TourButton tour="koppelingen" />
            </div>
            <p class="mt-1 text-sm text-gray-500 dark:text-slate-400">
                Andere systemen waarmee Lavoro klanten, materialen, grootboekrekeningen en werkbonnen uitwisselt.
                Per systeem kies je wat er over en weer gaat. Elke nacht wordt alles bijgewerkt; met "Nu ophalen"
                kan het meteen.
            </p>
        </div>

        <IntegrationCard v-for="connector in connectors" :key="connector.key + ':' + (connectionFor(connector)?.id ?? 'new')"
            :ref="(card) => { cards[connector.key] = card }"
            :connector="connector" :connection="connectionFor(connector)" :areas="areas" />
    </div>
</template>

<script setup>
import IntegrationCard from '@/Components/Integrations/IntegrationCard.vue'
import TourButton from '@/Components/Tour/TourButton.vue'
import { findSpot, useTour } from '@/Composables/useTour'

const props = defineProps({
    connectors: { type: Array, required: true },
    connections: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
})

const connectionFor = (connector) => props.connections.find((connection) => connection.connector === connector.key) || null

const cards = {}

/** The card the rondleiding opens: the first system that is not connected yet and asks for its login here. */
const exampleCard = () => {
    const connector = props.connectors.find((candidate) => !candidate.oauth && !connectionFor(candidate))

    return connector ? cards[connector.key] ?? null : null
}

const inExampleCard = (selector) => () => exampleCard()?.$el?.querySelector(selector) ?? null

/** What goes back and forth: the switches of a connected system, or else what the first one can do. */
const exchange = () => findSpot('koppelingen.areas') ?? findSpot('koppelingen.capabilities')

useTour('koppelingen', {
    openConnect: () => {
        const card = exampleCard()
        if (!card || card.opening) return null
        card.opening = true

        return () => { card.opening = false }
    },
}, {
    spots: {
        'koppelingen.example': () => exampleCard()?.$el ?? null,
        'koppelingen.example.connect': inExampleCard('[data-tour="koppelingen.connect"]'),
        'koppelingen.example.credentials': inExampleCard('[data-tour="koppelingen.credentials"]'),
        'koppelingen.example.save': inExampleCard('[data-tour="koppelingen.save"]'),
        'koppelingen.exchange': exchange,
    },
})
</script>
