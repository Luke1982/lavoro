<template>
    <div v-if="comments.length > 0 || !disabled">
        <SectionHeader v-if="!bare" :icon="ChatBubbleLeftRightIcon" :subtitle="resolvedSubtitle"
            :internal="internal && !sided" chapter="remarks">
            {{ title }}
            <span v-if="comments.length > 0"
                class="ml-2 inline-flex items-center rounded-lavoro-sm bg-violet-600/10 text-violet-600 dark:text-violet-400 text-xs font-medium px-2 py-1">{{
                    comments.length }}</span>
        </SectionHeader>

        <ul role="list" v-auto-animate>
            <li v-for="(comment, idx) in comments" :key="comment.id" class="relative flex gap-x-3 pb-6">
                <div v-if="idx !== comments.length - 1"
                    class="absolute left-5 top-10 bottom-0 w-0.5 bg-gray-200 dark:bg-slate-700" />

                <div
                    class="relative flex h-10 w-10 flex-none items-center justify-center rounded-full bg-lavoro-blue/20 border-gray-300 dark:border-slate-600 border-1">
                    <ChatBubbleLeftRightIcon class="h-4 w-4 text-lavoro-blue dark:text-blue-400" />
                </div>

                <div class="flex-auto min-w-0">
                    <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 mb-2">
                        <div class="flex items-center gap-x-2 min-w-0">
                            <div
                                class="flex items-center justify-center w-6 h-6 rounded-full flex-none"
                                :class="comment.user ? 'bg-gray-200 dark:bg-slate-600' : 'bg-purple-200 dark:bg-purple-900'">
                                <span class="text-xs font-medium"
                                    :class="comment.user ? 'text-gray-600 dark:text-slate-200' : 'text-purple-700 dark:text-purple-200'">{{
                                        initials(authorName(comment)) }}</span>
                            </div>
                            <span class="text-sm font-semibold text-gray-900 dark:text-slate-100 truncate">{{
                                authorName(comment) }}</span>
                            <BadgeComponent v-if="!comment.user" color="purple" :hasDot="false"
                                class="!px-2 !py-0.5 text-xs flex-none">Klant</BadgeComponent>
                            <span v-if="sided" class="flex-none rounded px-2 py-0.5 text-xs font-semibold uppercase tracking-wide"
                                :class="isInternal(comment)
                                    ? 'bg-amber-50 text-amber-600 dark:bg-amber-900/30 dark:text-amber-400'
                                    : 'bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300'">{{
                                        isInternal(comment) ? 'Intern' : 'Extern' }}</span>
                            <span v-else class="text-sm text-gray-500 dark:text-slate-400 hidden sm:inline">maakte een
                                opmerking</span>
                        </div>
                        <div class="flex items-center gap-x-2 flex-none">
                            <time :datetime="comment.created_at" class="text-xs text-gray-400 dark:text-slate-500">
                                {{ nlDate(comment.created_at) }} {{ nlTime(comment.created_at) }}
                            </time>
                            <button v-if="mayDelete(comment)" @click="deleteComment(comment.id)"
                                class="p-0.5 rounded text-gray-400 hover:text-red-500 dark:text-slate-500 dark:hover:text-red-400 transition-colors">
                                <Trash2Icon class="h-4 w-4 text-red-500" />
                            </button>
                        </div>
                    </div>
                    <div
                        class="rounded-lavoro-sm bg-gray-50 dark:bg-slate-800/60 border border-gray-200 dark:border-slate-700/40 px-4 py-3">
                        <p class="text-sm text-gray-700 dark:text-slate-300">{{ comment.content }}</p>
                    </div>
                    <div v-if="idx !== comments.length - 1"
                        class="mt-5 border-b border-gray-100 dark:border-slate-800" />
                </div>
            </li>
        </ul>

        <!-- Narrow: the avatar gives up its column, and the side switch and the
             send button each take a full row, so neither is clipped or wraps. -->
        <div v-if="!disabled" class="@container flex gap-x-3 items-start mt-2">
            <div
                class="hidden @sm:flex items-center justify-center w-10 h-10 rounded-full bg-gray-200 dark:bg-slate-600 flex-none">
                <span class="text-sm font-medium text-gray-600 dark:text-slate-200">{{
                    initials(page.props.auth.user.name) }}</span>
            </div>

            <div
                class="@container min-w-0 flex-auto rounded-xl border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800 overflow-hidden">
                <label for="remark-input" class="sr-only">Voeg je opmerking toe</label>
                <textarea id="remark-input" ref="input" v-model="form.content" rows="2" :placeholder="placeholder"
                    class="block w-full resize-none border-0 bg-transparent px-4 py-3 text-sm text-gray-900 dark:text-slate-100 placeholder:text-gray-400 dark:placeholder:text-slate-500 focus:ring-0 focus:outline-none" />
                <div
                    class="flex flex-wrap items-center justify-end gap-1 border-t border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-900/50 p-1">
                    <SegmentedToggle v-if="sided && !customerSideClosed" v-model="side" :options="AUDIENCES"
                        class="w-full @[30rem]:mr-auto @[30rem]:w-auto" />
                    <button type="button" @click="addComment"
                        class="inline-flex w-full items-center justify-center gap-x-1.5 @[30rem]:w-auto rounded-lavoro-sm bg-lavoro-blue px-3 py-2 text-sm font-semibold text-white hover:bg-lavoro-blue/85 transition-colors">
                        {{ submitLabel }}
                        <PaperAirplaneIcon class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { usePage, useForm } from '@inertiajs/vue3';
import { ChatBubbleLeftRightIcon, PaperAirplaneIcon } from '@heroicons/vue/24/outline';
import { Trash2Icon } from '@lucide/vue';
import { nlDate, nlTime, initials, morphBasename, subjectSubtitle } from '@/Utilities/Utilities';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import BadgeComponent from '@/Components/UI/BadgeComponent.vue';
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue';
import { AUDIENCES } from '@/Composables/useAudienceLayout';
import axios from 'axios';

const {
    comments, remarkableType, remarkableId, disabled, internal, sided, customerSideClosed, apiMode, title, subtitle, bare,
    placeholder,
} = defineProps({
    comments: Array,
    title: {
        type: String,
        default: 'Opmerkingen'
    },
    /** Overrides the subject phrase derived from remarkableType. */
    subtitle: {
        type: String,
        default: ''
    },
    remarkableType: String,
    remarkableId: Number,
    disabled: {
        type: Boolean,
        default: false
    },
    internal: {
        type: Boolean,
        default: false
    },
    /**
     * Internal remarks and those for the customer in one list: each says which
     * side it is on, and whoever places one picks the side.
     */
    sided: {
        type: Boolean,
        default: false
    },
    /** A closed werkbon: remarks for the customer stay as they are, new ones can only be internal. */
    customerSideClosed: {
        type: Boolean,
        default: false
    },
    apiMode: {
        type: Boolean,
        default: false
    },
    /** Without its own heading, for a box that already says what it holds. */
    bare: {
        type: Boolean,
        default: false
    },
    placeholder: {
        type: String,
        default: 'Plaats een opmerking...'
    }
})

const emit = defineEmits(['created', 'deleted'])

const input = ref(null)

/** For a button elsewhere on the page that means "write one now": the field, ready to type in. */
defineExpose({
    focus: () => input.value?.focus({ preventScroll: true }),
})

const page = usePage();

/**
 * Een opmerking hoeft niet van een collega te zijn: wat een klant via een
 * aanleverlink toelicht komt hier zonder gebruiker binnen, met alleen de naam die
 * op dat moment gold.
 */
const authorName = (comment) => comment.user?.name || comment.author_name || 'Onbekend'

/**
 * Alleen een werkbon houdt twee lijsten bij, een interne en een voor de klant;
 * daar zegt de knop in welke van de twee je plaatst. Elders is een opmerking
 * gewoon een opmerking, en zou "extern" iets beloven dat er niet is.
 */
const SPLIT_INTERNAL_EXTERNAL = ['ServiceOrder']

const side = ref('internal')

const placesInternal = computed(() => sided ? customerSideClosed || side.value === 'internal' : internal)

const isInternal = (comment) => sided ? Boolean(comment.pivot?.internal) : internal

/** Only whoever wrote it takes it back, and never from a customer side that is closed. */
const mayDelete = (comment) => !disabled
    && comment.user_id === page.props.auth.user.id
    && (isInternal(comment) || !customerSideClosed)

const submitLabel = computed(() => {
    if (placesInternal.value) return 'Interne opmerking plaatsen'

    return SPLIT_INTERNAL_EXTERNAL.includes(morphBasename(remarkableType))
        ? 'Externe opmerking plaatsen'
        : 'Opmerking plaatsen'
})

const resolvedSubtitle = computed(() => {
    if (subtitle) return subtitle
    if (sided) return 'Intern en voor de klant in één lijst; bij elke opmerking staat voor wie ze is.'

    return internal
        ? subjectSubtitle(
            remarkableType,
            (subject) => `Aantekeningen bij ${subject}, alleen voor intern gebruik.`,
            'Aantekeningen, alleen voor intern gebruik.',
        )
        : subjectSubtitle(
            remarkableType,
            (subject) => `Vragen en aantekeningen bij ${subject}, in volgorde van plaatsing.`,
            'Vragen en aantekeningen, in volgorde van plaatsing.',
        )
});

const form = useForm({
    content: '',
    user_id: page.props.auth.user.id,
    remarkable_type: remarkableType,
    remarkable_id: remarkableId,
})

/** The side is read when it is placed, not when the form was made: in one list it is picked per remark. */
const payload = () => ({ ...form.data(), internal: placesInternal.value })

const addComment = async () => {
    if (apiMode) {
        await axios.get('/sanctum/csrf-cookie')
        const { data } = await axios.post('/api/remarks', payload())
        emit('created', data)
        form.reset('content')
        return
    }

    form.transform(payload).post('/remarks', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('content');
        },
    })
}

const deleteComment = async (id) => {
    if (apiMode) {
        await axios.delete(`/api/remarks/${id}`)
        emit('deleted', id)
        return
    }

    form.delete(`/remarks/${id}`, {
        preserveScroll: true
    })
}
</script>
