<template>
    <div class="py-3">
        <div class="flex items-center gap-3">
            <div class="flex-none flex items-center justify-center size-10 rounded-full bg-lavoro-blue/10 text-lavoro-blue font-semibold text-sm">
                {{ initials(title) }}
            </div>
            <div class="min-w-0 flex-grow">
                <Link :href="href" class="block truncate font-semibold text-sm text-gray-800 dark:text-slate-200 hover:underline">
                    {{ title }}
                </Link>
                <Transition mode="out-in" enter-active-class="transition duration-150 ease-out"
                    enter-from-class="opacity-0 -translate-y-0.5" leave-active-class="transition duration-100 ease-in"
                    leave-to-class="opacity-0">
                    <input v-if="editing" key="edit" v-model="articleNumber" v-focus type="text"
                        placeholder="Artikelnummer" aria-label="Artikelnummer"
                        class="mt-0.5 block w-full rounded-md border-0 bg-white dark:bg-slate-900 px-2 py-1 text-xs text-gray-900 dark:text-slate-100 ring-1 ring-inset ring-gray-300 dark:ring-slate-600 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-lavoro-blue"
                        @keydown.enter.prevent="saveArticleNumber" @keydown.esc="editing = false" @blur="saveArticleNumber" />
                    <button v-else-if="canUpdate" key="show" type="button" @click="editArticleNumber"
                        class="group flex max-w-full items-center gap-1.5 text-xs cursor-pointer">
                        <span class="truncate transition-colors group-hover:text-lavoro-blue" :class="articleNumberClass">
                            {{ articleNumberText }}
                        </span>
                        <PencilSquareIcon class="size-3.5 flex-none text-gray-400 dark:text-slate-500 transition-colors group-hover:text-lavoro-blue" />
                    </button>
                    <span v-else key="read" class="block truncate text-xs" :class="articleNumberClass">
                        {{ articleNumberText }}
                    </span>
                </Transition>
            </div>
            <button type="button" :disabled="!canUpdate" :aria-pressed="preferred" v-tooltip="preferredTooltip"
                class="flex-none p-1.5 rounded-md transition-colors enabled:hover:bg-gray-100 dark:enabled:hover:bg-slate-700 enabled:cursor-pointer"
                @click="change({ is_preferred: !preferred })">
                <StarIconSolid class="size-5 transition-all duration-300 ease-out"
                    :class="preferred ? 'text-amber-400 scale-100' : 'text-gray-300 dark:text-slate-600 scale-90'" />
            </button>
            <button v-if="canUpdate" type="button" aria-label="Ontkoppelen" v-tooltip="'Ontkoppelen'"
                class="flex-none p-1.5 rounded-md text-red-400 transition-colors hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-900/20 dark:hover:text-red-400 cursor-pointer"
                @click="unlink">
                <TrashIcon class="size-4" />
            </button>
        </div>
        <p v-if="error" class="mt-1 ml-13 text-xs text-red-600 dark:text-red-400">{{ error }}</p>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { PencilSquareIcon, TrashIcon } from '@heroicons/vue/24/outline'
import { StarIcon as StarIconSolid } from '@heroicons/vue/24/solid'
import { initials } from '@/Utilities/Utilities'

/**
 * One link between a supplier and a product or material, seen from either side:
 * the record on the other end, its article number at the supplier (changed in
 * place by clicking it), a star that switches preferred on and off, and a bin
 * that takes the link off. The input is focused by a directive because it only
 * exists once the line it replaces has faded out.
 */
const props = defineProps({
    title: { type: String, required: true },
    href: { type: String, required: true },
    url: { type: String, required: true },
    link: { type: Object, required: true },
    canUpdate: { type: Boolean, default: false },
})

const vFocus = { mounted: (element) => element.focus() }

const preferred = computed(() => Boolean(props.link.is_preferred))

const preferredTooltip = computed(() => {
    if (preferred.value) return 'Voorkeursleverancier'

    return props.canUpdate ? 'Maak voorkeursleverancier' : 'Geen voorkeursleverancier'
})

const articleNumberText = computed(() => props.link.article_number ? `Art.nr. ${props.link.article_number}` : 'Geen artikelnummer')

const articleNumberClass = computed(() => props.link.article_number
    ? 'text-gray-500 dark:text-slate-400'
    : 'text-gray-400 dark:text-slate-500 italic')

const editing = ref(false)
const articleNumber = ref('')
const error = ref(null)

function editArticleNumber() {
    articleNumber.value = props.link.article_number ?? ''
    editing.value = true
}

/** Enter and leaving the field both end the edit; whichever comes second finds it ended. */
function saveArticleNumber() {
    if (!editing.value) return
    editing.value = false
    if (articleNumber.value === (props.link.article_number ?? '')) return
    change({ article_number: articleNumber.value })
}

function change(changes) {
    router.patch(props.url, changes, {
        preserveScroll: true,
        onSuccess: () => { error.value = null },
        onError: (errors) => { error.value = Object.values(errors)[0] },
    })
}

function unlink() {
    if (!confirm(`${props.title} ontkoppelen?`)) return
    router.delete(props.url, { preserveScroll: true })
}
</script>
