<template>
    <div class="flex flex-col overflow-hidden bg-white dark:bg-slate-900"
        :class="variant === 'sidebar' ? 'h-full' : 'max-h-[70vh] rounded-lg shadow-xl dark:outline dark:-outline-offset-1 dark:outline-white/10'">
        <div class="flex items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-900/40">
            <div class="flex min-w-0 items-center gap-3">
                <span class="flex size-10 flex-none items-center justify-center rounded-lavoro-sm bg-lavoro-blue/10 text-lavoro-blue dark:text-blue-400">
                    <SparklesIcon class="size-5 stroke-2" />
                </span>
                <div class="min-w-0">
                    <p class="text-base font-bold text-gray-900 dark:text-slate-100">Lavoro AI</p>
                    <p class="truncate text-sm text-gray-500 dark:text-slate-400">Opzoeken, plannen, vastleggen of een lijst in Excel.</p>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-1">
                <button v-if="exchanges.length && chapter === CHAT" type="button" title="Nieuw gesprek" :class="GHOST" @click="newThread">
                    <PlusIcon class="size-4 text-gray-400 dark:text-slate-500" />
                    Nieuw
                </button>
                <button v-if="exchanges.length && chapter === CHAT" type="button" :disabled="reporting || !!reported" :class="GHOST"
                    @click="startReport">
                    <FlagIcon class="size-4 text-gray-400 dark:text-slate-500" />
                    {{ reported ? 'Gemeld' : asking_reason ? 'Annuleren' : 'Melden' }}
                </button>
                <TourButton tour="assistent" plain data-tour="assistant.tour" />
                <button type="button" title="Sluiten"
                    class="rounded-md p-1 text-gray-400 hover:text-gray-500 dark:hover:text-slate-300" @click="close">
                    <XMarkIcon class="size-5" />
                </button>
            </div>
        </div>

        <ChaptersComponent v-model="chapter" dense class="flex min-h-0 flex-1 flex-col">
            <ChapterHeaders class="px-2" data-tour="assistant.tabs">
                <ChapterHeader :index="CHAT">Nieuwe chat</ChapterHeader>
                <ChapterHeader :index="HISTORY">Gesprekken</ChapterHeader>
                <ChapterHeader :index="PROMPTS">Veelgestelde vragen</ChapterHeader>
            </ChapterHeaders>

            <div ref="threadRef" class="min-h-0 flex-1 overflow-y-auto" data-tour="assistant.thread">
                <ChapterContents>
                    <!-- Nieuwe chat -->
                    <template #chapter-0>
                        <div v-if="!exchanges.length" class="space-y-4 px-4 py-4">
                            <p class="text-sm font-semibold text-gray-900 dark:text-slate-100">Hallo! Waarmee kan ik je vandaag helpen?</p>

                            <div v-if="prompts.length" class="grid gap-2 sm:grid-cols-2" data-tour="assistant.prompts">
                                <button v-for="(prompt, promptIndex) in prompts" :key="prompt.id" type="button"
                                    class="flex items-center gap-3 rounded-lavoro-sm border border-gray-200 p-3 text-left transition-colors hover:bg-slate-50 dark:border-slate-700/60 dark:hover:bg-slate-800/60"
                                    @click="askPrompt(prompt)">
                                    <span :class="[TILE, BLUE]">
                                        <component :is="tile(promptIndex)" class="size-4 stroke-2" />
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block truncate" :class="CARD_TITLE">{{ prompt.label }}</span>
                                        <span class="line-clamp-2" :class="META">{{ prompt.question }}</span>
                                    </span>
                                </button>
                            </div>

                            <div v-if="earlier.length">
                                <div class="flex items-baseline justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Recente gesprekken</p>
                                    <button type="button" class="text-xs font-medium text-lavoro-blue hover:underline dark:text-blue-400"
                                        @click="chapter = HISTORY">
                                        Bekijk alles
                                    </button>
                                </div>
                                <div class="-mx-4 mt-1">
                                    <button v-for="thread in earlier.slice(0, RECENT)" :key="thread.id" type="button"
                                        :class="THREAD_ROW" @click="reopen(thread)">
                                        <span :class="[TILE, BLUE]"><ChatBubbleLeftRightIcon class="size-4 stroke-2" /></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-medium text-gray-900 dark:text-slate-100">{{ thread.title }}</span>
                                            <span class="block truncate" :class="META">{{ thread.preview }}</span>
                                        </span>
                                        <span class="shrink-0" :class="META">{{ askedAt(thread.last_at) }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div v-else>
                            <p v-if="openingQuestion" :title="openingQuestion"
                                class="sticky top-0 z-10 truncate border-b border-gray-200 bg-gray-50/95 px-4 py-1.5 text-xs text-gray-500 backdrop-blur dark:border-slate-700 dark:bg-slate-900/95 dark:text-slate-400">
                                {{ openingQuestion }}
                            </p>

                            <div v-for="(exchange, index) in exchanges" :key="index" class="space-y-2 px-4 py-3">
                                <p v-if="exchange.question"
                                    class="ml-auto w-fit max-w-[85%] rounded-lavoro-sm bg-lavoro-blue px-3 py-2 text-sm text-white"
                                    :class="{ 'assistant-enter': exchange.live }">
                                    {{ exchange.question }}
                                </p>

                                <div v-if="exchange.images?.length" class="flex justify-end gap-1.5">
                                    <img v-for="(image, imageIndex) in exchange.images" :key="imageIndex" :src="image"
                                        alt="" class="size-12 rounded-md object-cover ring-1 ring-gray-200 dark:ring-slate-700">
                                </div>

                                <div v-if="exchange.files?.length" class="flex flex-wrap justify-end gap-1.5">
                                    <span v-for="(name, fileIndex) in exchange.files" :key="fileIndex"
                                        class="inline-flex max-w-[70%] items-center gap-1" :class="CHIP_OFF">
                                        <PaperClipIcon class="size-3.5 shrink-0" />
                                        <span class="truncate">{{ name }}</span>
                                    </span>
                                </div>

                                <div v-if="exchange.pending || exchange.error || exchange.answer"
                                    class="flex gap-2.5" :class="{ 'assistant-enter': exchange.live }">
                                    <span class="flex size-6 flex-none items-center justify-center rounded-md bg-lavoro-blue/10 text-lavoro-blue dark:text-blue-400">
                                        <SparklesIcon class="size-3.5 stroke-2" />
                                    </span>
                                    <div class="min-w-0 flex-1 space-y-2">
                                        <p v-if="exchange.pending"
                                            class="flex items-center gap-1.5 text-xs text-gray-400 dark:text-slate-500">
                                            <ArrowPathIcon class="size-3.5 animate-spin text-lavoro-blue" />
                                            Aan het opzoeken…
                                        </p>

                                        <p v-if="exchange.error" class="text-sm text-red-600 dark:text-red-400">{{ exchange.error }}</p>

                                        <MarkdownText v-if="exchange.answer" :text="exchange.typing ? exchange.shown : exchange.answer"
                                            class="text-sm leading-6 text-gray-800 dark:text-slate-200" @navigate="close" />
                                    </div>
                                </div>

                                <div v-if="!exchange.typing" class="space-y-2" :class="{ 'assistant-enter': exchange.live }">
                                    <p v-for="(reference, referenceIndex) in exchange.unverified" :key="'u' + referenceIndex" :class="NOTICE">
                                        Let op: {{ reference }} kwam niet uit een zoekopdracht. Controleer dat zelf.
                                    </p>

                                    <div v-for="group in byMachine(exchange.findings, exchange.photos)" :key="group.subject"
                                        :data-machine="group.subject" :class="CARD">
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="uppercase tracking-wide" :class="META">{{ group.subject }}</p>
                                            <div v-if="group.photos.length" class="flex shrink-0 gap-1">
                                                <button v-for="(photo, photoIndex) in group.photos" :key="photo"
                                                    type="button" class="cursor-pointer" title="De foto waar dit vanaf gelezen is"
                                                    @click="openImageLightbox(group.photos, photoIndex)">
                                                    <img :src="photo" alt=""
                                                        class="size-9 rounded-md object-cover ring-1 ring-gray-200 hover:ring-lavoro-blue dark:ring-slate-600">
                                                </button>
                                            </div>
                                        </div>
                                        <ul class="mt-2 space-y-1.5">
                                            <li v-for="(finding, findingIndex) in group.findings" :key="findingIndex">
                                                <div class="flex items-baseline justify-between gap-2 text-xs">
                                                    <span class="text-gray-500 dark:text-slate-400">{{ finding.field }}</span>
                                                    <span class="min-w-0 flex-1 truncate font-medium text-gray-900 dark:text-slate-100">
                                                        {{ finding.value }}
                                                    </span>
                                                    <span class="shrink-0 tabular-nums text-gray-400">{{ finding.confidence }}%</span>
                                                </div>
                                                <div class="mt-0.5 h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-slate-800">
                                                    <div class="h-full rounded-full transition-all"
                                                        :class="confidenceColour(finding.confidence)"
                                                        :style="{ width: finding.confidence + '%' }" />
                                                </div>
                                            </li>
                                        </ul>
                                    </div>

                                    <p v-if="exchange.unreadable?.length" :class="META">
                                        Niet te lezen: {{ exchange.unreadable.join(' · ') }}
                                    </p>

                                    <div v-for="(choice, choiceIndex) in exchange.choices" :key="'c' + choiceIndex" :class="CARD">
                                        <div class="flex items-center gap-3">
                                            <span :class="[TILE, BLUE]"><QuestionMarkCircleIcon class="size-4 stroke-2" /></span>
                                            <div class="min-w-0">
                                                <p :class="CARD_TITLE">{{ choice.question }}</p>
                                                <p v-if="choice.chosen && !choice.stale" :class="META">{{ 'Gekozen: ' + choice.chosen }}</p>
                                                <p v-if="choice.stale" :class="META">Vervallen — er is daarna iets anders gevraagd.</p>
                                            </div>
                                        </div>
                                        <ul v-if="!choice.chosen && !choice.stale" class="mt-3 space-y-1.5">
                                            <li v-for="(option, optionIndex) in choice.options" :key="optionIndex"
                                                class="flex items-center gap-2">
                                                <button type="button" :disabled="asking" class="w-full min-w-0 flex-1 justify-start"
                                                    :class="SECONDARY" @click="choose(choice, option)">
                                                    <span class="truncate">{{ option.label }}</span>
                                                </button>
                                                <a v-if="option.link" :href="option.link"
                                                    class="shrink-0 text-xs text-lavoro-blue hover:underline dark:text-blue-400"
                                                    @click.prevent="openRecord(option.link)">bekijken</a>
                                            </li>
                                        </ul>
                                    </div>

                                    <div v-for="(offer, offerIndex) in exchange.tours ?? []" :key="'t' + offerIndex" :class="CARD"
                                        data-tour="assistant.offer">
                                        <div class="flex items-center gap-3">
                                            <span :class="[TILE, BLUE]"><AcademicCapIcon class="size-4 stroke-2" /></span>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate" :class="CARD_TITLE">{{ offer.label }}</p>
                                                <p :class="META">{{ tourOfferNote(offer) }}</p>
                                            </div>
                                            <button type="button" :disabled="!tourOfferFits(offer)" class="shrink-0" :class="PRIMARY"
                                                @click="startTourOffer(offer)">
                                                <PlayIcon class="size-3.5" />
                                                Start
                                            </button>
                                        </div>
                                    </div>

                                    <AssistantSpreadsheetCard v-for="download in exchange.downloads ?? []"
                                        :key="download.spreadsheet" :download="download" />

                                    <div v-for="(action, actionIndex) in exchange.pendingActions" :key="'p' + actionIndex"
                                        :class="actionFrame(action)" data-tour="assistant.proposal">
                                        <div class="flex items-center gap-3">
                                            <span :class="[TILE, action.failed ? RED : action.done ? EMERALD : AMBER]">
                                                <CheckCircleIcon v-if="action.done && !action.failed" class="size-4 stroke-2" />
                                                <ExclamationTriangleIcon v-else class="size-4 stroke-2" />
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <p :class="[CARD_TITLE, action.failed ? 'text-red-700 dark:text-red-300' : '']">
                                                    {{ (action.done || action.preview).split('\n')[0] }}
                                                </p>
                                                <p v-for="(line, lineIndex) in action.done ? [] : action.preview.split('\n').slice(1)" :key="lineIndex"
                                                    class="text-sm text-gray-700 dark:text-slate-300">
                                                    {{ line }}
                                                </p>
                                                <p v-if="action.stale" :class="META">Vervallen — er is daarna iets anders gevraagd.</p>
                                                <p v-else-if="action.done && !action.failed" :class="META">Uitgevoerd</p>
                                            </div>
                                            <button v-if="!action.done && !action.stale" type="button" :disabled="action.busy"
                                                class="shrink-0" :class="PRIMARY" data-tour="assistant.proposal.confirm"
                                                @click="confirmAction(action)">
                                                {{ action.busy ? 'Bezig…' : 'Bevestigen' }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Gesprekken -->
                    <template #chapter-1>
                        <div>
                            <p v-if="history_error" class="px-4 py-3 text-sm text-red-600 dark:text-red-400">{{ history_error }}</p>
                            <p v-else-if="loading_history" class="px-4 py-3 text-sm text-gray-400">
                                Bezig met ophalen…
                            </p>
                            <p v-else-if="!earlier.length" class="px-4 py-3 text-sm text-gray-400">
                                Je hebt nog geen gesprekken gehad.
                            </p>
                            <button v-for="thread in earlier" v-else :key="thread.id" type="button"
                                :class="THREAD_ROW" @click="reopen(thread)">
                                <span :class="[TILE, BLUE]"><ChatBubbleLeftRightIcon class="size-4 stroke-2" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium text-gray-900 dark:text-slate-100">{{ thread.title }}</span>
                                    <span class="block truncate" :class="META">{{ thread.preview }}</span>
                                </span>
                                <span class="shrink-0 text-right" :class="META">
                                    <span class="block">{{ askedAt(thread.last_at) }}</span>
                                    <span class="block">{{ thread.turns }} {{ thread.turns === 1 ? 'bericht' : 'berichten' }}</span>
                                </span>
                            </button>
                        </div>
                    </template>

                    <!-- Veelgestelde vragen -->
                    <template #chapter-2>
                        <div>
                            <div v-for="prompt in all_prompts" :key="prompt.id"
                                class="border-b border-gray-100 px-4 py-3 dark:border-slate-800">
                                <AssistantPromptForm v-if="editing?.id === prompt.id" :initial="editing" :pages="PAGES"
                                    @save="savePrompt" @cancel="editing = null" />
                                <div v-else class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-medium text-gray-900 dark:text-slate-100">{{ prompt.label }}</p>
                                        <p class="mt-0.5 line-clamp-2" :class="META">{{ prompt.question }}</p>
                                        <p class="mt-0.5 text-xs text-gray-400">
                                            {{ pageLabel(prompt.context) }}{{ prompt.mine ? '' : ' · standaardvraag' }}
                                        </p>
                                    </div>
                                    <div v-if="prompt.mine" class="flex shrink-0 gap-2 text-xs">
                                        <button type="button" class="text-lavoro-blue hover:underline dark:text-blue-400"
                                            @click="editing = { ...prompt }">
                                            wijzigen
                                        </button>
                                        <button type="button" class="text-gray-400 hover:text-red-600 dark:hover:text-red-400"
                                            @click="forgetPrompt(prompt)">
                                            verwijderen
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="px-4 py-3">
                                <AssistantPromptForm v-if="editing && !editing.id" :initial="editing" :pages="PAGES"
                                    @save="savePrompt" @cancel="editing = null" />
                                <button v-else type="button" :class="SECONDARY" @click="addPrompt">
                                    <PlusIcon class="size-4" />
                                    Vraag toevoegen
                                </button>
                                <p v-if="prompt_error" class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ prompt_error }}</p>
                            </div>
                        </div>
                    </template>
                </ChapterContents>
            </div>
        </ChaptersComponent>

        <div v-show="chapter === CHAT" class="space-y-2 border-t border-gray-200 bg-gray-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-900/40">
            <div v-if="pending_images.length || pending_files.length || attachment_error || spoken" class="space-y-1.5">
                <div v-if="pending_images.length || pending_files.length" class="flex flex-wrap items-center gap-1.5">
                    <button v-for="(image, imageIndex) in pending_images" :key="'i' + imageIndex" type="button"
                        class="size-11 shrink-0 overflow-hidden rounded-md ring-1 ring-gray-200 hover:ring-2 hover:ring-red-400 dark:ring-slate-700"
                        title="Klik om deze foto te verwijderen" @click="pending_images.splice(imageIndex, 1)">
                        <img :src="image" alt="" class="size-full object-cover">
                    </button>
                    <button v-for="(file, fileIndex) in pending_files" :key="'f' + fileIndex" type="button"
                        class="inline-flex max-w-[60%] items-center gap-1 hover:ring-red-400" :class="CHIP_OFF"
                        title="Klik om dit bestand te verwijderen" @click="pending_files.splice(fileIndex, 1)">
                        <PaperClipIcon class="size-3.5 shrink-0" />
                        <span class="truncate">{{ file.name }}</span>
                    </button>
                    <p :class="META">Gaat mee met je volgende vraag.</p>
                </div>
                <p v-if="attachment_error" class="text-xs text-red-600 dark:text-red-400">{{ attachment_error }}</p>
                <p v-else-if="spoken" :class="META">
                    Dit is je opname, omgezet in tekst. Lees het na, verbeter wat niet klopt, en verstuur.
                </p>
            </div>

            <div v-if="asking_about_photos" :class="NOTICE_BLUE">
                <p>
                    Er horen {{ photos_sent }} foto('s) bij dit gesprek. In je opslag bewaren? Dit telt mee voor je
                    opslaglimiet.
                </p>
                <div class="mt-2 flex items-center gap-2">
                    <button type="button" :disabled="deciding_photos" :class="PRIMARY" @click="decidePhotos(true)">
                        Bewaren
                    </button>
                    <button type="button" :disabled="deciding_photos" :class="SECONDARY" @click="decidePhotos(false)">
                        Weggooien
                    </button>
                    <p v-if="photo_outcome" :class="META">{{ photo_outcome }}</p>
                </div>
            </div>

            <div v-if="asking_reason" :class="NOTICE">
                <label class="font-medium" for="report-reason">
                    Wat ging er mis, of wat had je verwacht? (mag leeg blijven)
                </label>
                <div class="mt-2 flex items-center gap-2">
                    <input id="report-reason" ref="reasonRef" v-model="report_reason" type="text"
                        class="min-w-0 flex-1 rounded-md border-gray-300 text-sm focus:border-lavoro-blue focus:ring-lavoro-blue dark:border-slate-600 dark:bg-slate-900"
                        placeholder="Bijvoorbeeld: hij noemde de verkeerde klant"
                        @keydown.enter.prevent="reportConversation" @keydown.esc.stop.prevent="asking_reason = false">
                    <button type="button" :disabled="reporting" class="shrink-0" :class="PRIMARY" @click="reportConversation">
                        {{ reporting ? 'Bezig…' : 'Verstuur melding' }}
                    </button>
                </div>
            </div>

            <p v-if="costingMore" :class="NOTICE">
                Foto's gaan mee met deze vraag. Dat kost al gauw tientallen keren zoveel als een vraag zonder foto's, en
                gaat dus sneller door je tegoed heen.
            </p>
            <p v-else-if="costingSome" :class="NOTICE">
                Een bestand gaat mee met deze vraag. Een pdf van tientallen pagina's kost een veelvoud van een gewone
                vraag.
            </p>

            <div data-tour="assistant.input" class="rounded-lavoro-sm border border-gray-300 bg-white focus-within:border-lavoro-blue focus-within:ring-1 focus-within:ring-lavoro-blue dark:border-slate-600 dark:bg-slate-900"
                @dragover.prevent @drop.prevent="readFiles($event.dataTransfer?.files)"
                @paste="readFiles($event.clipboardData?.files)">
                <textarea ref="inputRef" v-model="question" rows="2" :disabled="asking" placeholder="Stel je vraag…"
                    class="block w-full resize-none rounded-t-lavoro-sm border-0 bg-transparent px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-0 disabled:opacity-60"
                    @keydown.enter.exact.prevent="ask" @keydown.up="onArrow($event, -1)"
                    @keydown.down="onArrow($event, 1)" @keydown.esc.prevent="close" />
                <div class="flex items-center justify-between gap-2 px-1.5 pb-1.5">
                    <div class="flex gap-0.5" data-tour="assistant.attach">
                        <button type="button" title="Foto meesturen" :class="GHOST" data-tour="assistant.photo" @click="imageInputRef?.click()">
                            <PhotoIcon class="size-4 text-gray-400 dark:text-slate-500" />
                            Foto
                        </button>
                        <input ref="imageInputRef" type="file" accept="image/jpeg,image/png,image/webp,image/gif"
                            multiple class="hidden" @change="addAttachments">
                        <button type="button" :title="canSpeak ? 'Pdf, tekstbestand of geluidsopname meesturen' : 'Pdf of tekstbestand meesturen'" :class="GHOST"
                            data-tour="assistant.file" @click="fileInputRef?.click()">
                            <PaperClipIcon class="size-4 text-gray-400 dark:text-slate-500" />
                            Bestand
                        </button>
                        <input ref="fileInputRef" type="file" :accept="canSpeak ? 'application/pdf,text/plain,text/csv,audio/*' : 'application/pdf,text/plain,text/csv'" multiple
                            class="hidden" @change="addAttachments">
                        <AssistantVoiceButton v-if="canSpeak" ref="voiceRef" @text="insertSpoken"
                            @error="message => { attachment_error = message; spoken = false }" />
                    </div>
                    <button type="button" :disabled="asking || question.trim().length < 2" title="Versturen"
                        class="inline-flex size-8 shrink-0 items-center justify-center rounded-md bg-lavoro-blue text-white hover:opacity-90 disabled:bg-gray-300 dark:disabled:bg-slate-700"
                        @click="ask">
                        <PaperAirplaneIcon class="size-4" />
                    </button>
                </div>
            </div>

            <p v-if="reported" :class="META">{{ reported }}</p>
            <p class="text-xs text-gray-400" data-tour="assistant.disclaimer">De AI assistent kan fouten maken, controleer de gegevens altijd</p>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import {
    AcademicCapIcon,
    ArrowPathIcon,
    CalendarDaysIcon,
    ChatBubbleLeftRightIcon,
    CheckCircleIcon,
    ClipboardDocumentListIcon,
    CubeIcon,
    ExclamationTriangleIcon,
    FlagIcon,
    PaperClipIcon,
    PhotoIcon,
    PlusIcon,
    QuestionMarkCircleIcon,
    SparklesIcon,
    XMarkIcon,
} from '@heroicons/vue/24/outline'
import { PaperAirplaneIcon, PlayIcon } from '@heroicons/vue/24/solid'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import AssistantPromptForm from '@/Components/Assistant/AssistantPromptForm.vue'
import AssistantSpreadsheetCard from '@/Components/Assistant/AssistantSpreadsheetCard.vue'
import {
    AMBER, BLUE, CARD, CARD_FRAME, CARD_TITLE, CHIP_OFF, EMERALD, GHOST, META, NOTICE, NOTICE_BLUE, PRIMARY, RED,
    SECONDARY, THREAD_ROW, TILE,
} from '@/Components/Assistant/assistantStyles.js'
import AssistantVoiceButton from '@/Components/Assistant/AssistantVoiceButton.vue'
import ChapterContents from '@/Components/Chapters/ChapterContents.vue'
import ChapterHeader from '@/Components/Chapters/ChapterHeader.vue'
import ChapterHeaders from '@/Components/Chapters/ChapterHeaders.vue'
import ChaptersComponent from '@/Components/Chapters/ChaptersComponent.vue'
import MarkdownText from '@/Components/UI/MarkdownText.vue'
import TourButton from '@/Components/Tour/TourButton.vue'
import { CHAT, HISTORY, PROMPTS, startOver, useAssistantThread } from '@/Composables/useAssistantThread.js'
import { openImageLightbox } from '@/Utilities/lightbox.js'
import { choiceAnswer, chosenOptions, historyFor } from '@/Utilities/assistantHistory.js'
import { requestTour, isDesktop, temporarily, useTour } from '@/Tours/engine'
import { exampleConversation } from '@/Tours/examples'

/**
 * The assistant itself, with no opinion about the frame around it.
 *
 * It was welded into a dialog: the box owned whether it was open, listened for
 * the shortcut, and drew itself inside a shared spotlight shell. None of that is
 * the assistant — it is the modal — and a sidebar wanting the same thing had
 * nowhere to start. So the frame is somebody else's job now, and this renders
 * the same either way; only the height and the corners follow the variant.
 */
defineProps({
    /** 'modal' hangs in a dialog and is capped; 'sidebar' fills the column it is given. */
    variant: {
        type: String,
        default: 'modal',
    },
})

const emit = defineEmits(['close'])

/** Inspreken only where this installation can turn a recording into text. */
const canSpeak = computed(() => usePage().props?.auth?.can?.speak_to_assistant === true)

/** How many earlier conversations the empty chat offers before "bekijk alles". */
const RECENT = 4

/**
 * An icon per suggestion, by position on the list. Four rows of text read as one
 * paragraph nobody scans; a grid of tiles reads as four choices. The icon is not
 * claiming to know what the question is about — anybody can write their own — so
 * it carries no colour of its own either: colour in this panel means something.
 */
const TILES = [ClipboardDocumentListIcon, CalendarDaysIcon, CubeIcon, SparklesIcon]

const tile = (index) => TILES[index % TILES.length]

/**
 * A proposal waiting for its click is amber, a failed one red, a done one the
 * plain card with a green tile; a proposal the conversation went past fades.
 */
function actionFrame(action) {
    if (action.failed) return CARD_FRAME + ' border-red-200 bg-red-50/60 dark:border-red-800 dark:bg-red-900/10'
    if (action.stale) return CARD + ' opacity-60'
    if (action.done) return CARD

    return CARD_FRAME + ' border-amber-200 bg-amber-50/60 dark:border-amber-800 dark:bg-amber-900/10'
}

const {
    chapter,
    question,
    exchanges,
    asking,
    conversation,
    pending_images,
    pending_files,
    attachment_error,
    photos_sent,
    looked_at_photos,
    asking_about_photos,
    reporting,
    reported,
    asking_reason,
    report_reason,
    asked_before,
    recalled,
    draft,
    earlier,
    loading_history,
    history_error,
    prompts,
    all_prompts,
    editing,
    prompt_error,
} = useAssistantThread()

/**
 * One number decides which chapter is drawn, wherever the move came from: a tab,
 * the "bekijk alles" link, the footer, or code closing up after an answer. The
 * loading hangs off a watch for the same reason — otherwise every one of those
 * places would have to remember to fetch, and one of them would forget.
 */
watch(chapter, (now) => {
    if (now === HISTORY) loadHistory({ force: true })
    if (now === PROMPTS) loadEveryPrompt()
})

const inputRef = ref(null)
const threadRef = ref(null)

useTour('assistent', {
    showChat: () => temporarily(chapter, CHAT),
    showExample: () => temporarily(exchanges, exampleConversation()),
})

/**
 * Which kind of page this is, as "serviceorders.show" — the same shape the
 * saved questions are filed under. A numeric segment means a record is being
 * looked at; anything else is an overview.
 */
function pageContext() {
    const parts = window.location.pathname.split('/').filter(Boolean)

    if (!parts.length) return 'dashboard'

    return parts[0] + (parts[1] && /^\d+$/.test(parts[1]) ? '.show' : '.index')
}

/** Where a question can live. The value is the context string it is filed under. */
const PAGES = [
    { value: null, label: 'Op elke pagina' },
    { value: 'serviceorders.show', label: 'Op een werkbon' },
    { value: 'serviceorders.index', label: 'In het werkbonoverzicht' },
    { value: 'assets.show', label: 'Op een machine' },
    { value: 'customers.show', label: 'Op een klant' },
    { value: 'products.index', label: 'In het assortiment' },
    { value: 'tickets.show', label: 'Op een storing' },
    { value: 'planner.index', label: 'In de planning' },
]

const pageLabel = (context) => PAGES.find((page) => page.value === context)?.label ?? context

/** Every question, the seeded ones included — the chapter that manages them shows the lot. */
async function loadEveryPrompt() {
    editing.value = null
    prompt_error.value = ''

    try {
        const { data } = await axios.get('/assistant/prompts', { params: { context: 'all' } })
        all_prompts.value = data.prompts || []
    } catch {
        all_prompts.value = []
    }
}

/** Opens an empty form, prefilled with whatever was already typed in the box. */
function addPrompt() {
    prompt_error.value = ''
    editing.value = { id: null, label: '', question: question.value.trim(), context: pageContext() }
}

/** One save for both roads: a new question and an edited one. */
async function savePrompt(draft) {
    const id = editing.value?.id ?? null

    if (draft.label.trim().length < 1 || draft.question.trim().length < 2) {
        prompt_error.value = 'Geef een korte naam en de vraag zelf.'

        return
    }

    prompt_error.value = ''

    try {
        await axios.get('/sanctum/csrf-cookie')
        const body = { label: draft.label.trim(), question: draft.question.trim(), context: draft.context }
        const { data } = id
            ? await axios.patch('/assistant/prompts/' + id, body)
            : await axios.post('/assistant/prompts', body)

        all_prompts.value = id
            ? all_prompts.value.map((entry) => (entry.id === id ? data.prompt : entry))
            : [...all_prompts.value, data.prompt]

        editing.value = null
        loadPrompts()
    } catch (e) {
        prompt_error.value = e.response?.data?.message || 'Bewaren lukte niet.'
    }
}

async function loadPrompts() {
    try {
        const { data } = await axios.get('/assistant/prompts', { params: { context: pageContext() } })
        prompts.value = data.prompts || []
    } catch {
        /** No suggestions is a quieter box, never a broken one. */
        prompts.value = []
    }
}

function askPrompt(prompt) {
    question.value = prompt.question
    ask()
}

async function forgetPrompt(prompt) {
    try {
        await axios.get('/sanctum/csrf-cookie')
        await axios.delete('/assistant/prompts/' + prompt.id)
        prompts.value = prompts.value.filter((entry) => entry.id !== prompt.id)
        all_prompts.value = all_prompts.value.filter((entry) => entry.id !== prompt.id)
    } catch (e) {
        history_error.value = e.response?.data?.message || 'Verwijderen lukte niet.'
    }
}
const imageInputRef = ref(null)
const fileInputRef = ref(null)

/** Four photos of ~3 MB is a typeplaatje from every angle; more is a mistake. */
const MAX_IMAGES = 4

/** Two is comparing one datasheet with another, which is the question people ask. */
const MAX_FILES = 2

/** What the model can really open. A .docx sent along comes back as bytes. */
const READABLE = ['application/pdf', 'text/plain', 'text/csv']

/**
 * One reader for every road in: the two pickers, a drop and a paste.
 *
 * A photo and a datasheet arrive the same way and are told apart by what they
 * are, not by which button was pressed — dragging a pdf onto the box should work
 * whether or not somebody found the right button first.
 */
function readFiles(files) {
    for (const file of Array.from(files || [])) {
        if (isRecording(file)) {
            attachment_error.value = canSpeak.value ? '' : 'Geluidsopnames omzetten staat hier niet aan, dus ' + file.name + ' gaat niet mee.'
            voiceRef.value?.transcribe(file, file.name)

            continue
        }

        if (file.type?.startsWith('image/')) {
            if (pending_images.value.length >= MAX_IMAGES) continue

            const reader = new FileReader()
            reader.onload = () => pending_images.value.push(reader.result)
            reader.readAsDataURL(file)

            continue
        }

        if (!READABLE.includes(file.type) || pending_files.value.length >= MAX_FILES) {
            /** Said out loud rather than dropped: a file that vanishes reads as one that was read. */
            if (!READABLE.includes(file.type)) {
                attachment_error.value = (canSpeak.value
                    ? 'Alleen foto\'s, pdf\'s, tekstbestanden en geluidsopnames kunnen mee. '
                    : 'Alleen foto\'s, pdf\'s en tekstbestanden kunnen mee. ')
                    + 'Sla een Word- of Excel-bestand op als pdf.'
            }

            continue
        }

        attachment_error.value = ''

        const reader = new FileReader()
        reader.onload = () => pending_files.value.push({ name: file.name, data: reader.result })
        reader.readAsDataURL(file)
    }
}

/** A voice memo is written out, not attached: the assistant reads, it does not listen. */
function isRecording(file) {
    return file.type?.startsWith('audio/') || /\.(m4a|mp3|wav|ogg|oga|webm|aac|flac)$/i.test(file.name ?? '')
}

const voiceRef = ref(null)
const spoken = ref(false)

/** What was said lands in the box after whatever was typed, to be read and sent. */
function insertSpoken(text) {
    attachment_error.value = ''
    question.value = question.value.trim() ? question.value.trim() + '\n' + text : text
    spoken.value = true
    nextTick(() => inputRef.value?.focus())
}

watch(question, value => { if (!value.trim()) spoken.value = false })

function addAttachments(event) {
    readFiles(event.target.files)
    event.target.value = ''
}
const reasonRef = ref(null)

/** Opens the why-field first; the same button cancels it again. */
function startReport() {
    if (reporting.value) return

    reported.value = ''
    asking_reason.value = !asking_reason.value

    if (asking_reason.value) nextTick(() => reasonRef.value?.focus())
}

/**
 * Writes this conversation out to a file somebody can hand over.
 *
 * What makes it worth having is not the prose — that can be copied off the
 * screen — but the arguments the tools were called with and what they gave back.
 * Every fault found in this assistant so far was in there, behind an answer that
 * read perfectly well.
 */
async function reportConversation() {
    if (reporting.value) return

    reporting.value = true
    reported.value = ''

    try {
        await axios.get('/sanctum/csrf-cookie')
        const { data } = await axios.post('/assistant/report', {
            conversation: conversation.value,
            reason: report_reason.value.trim() || null,
        })
        reported.value = data.message || 'Gesprek opgeslagen.'
        asking_reason.value = false
        report_reason.value = ''
    } catch (e) {
        reported.value = e.response?.data?.message || 'Melden is niet gelukt.'
    } finally {
        reporting.value = false
    }
}

const ASK_TIMEOUT_MS = 180000

/** What this conversation is about: the first real question, skipping continuations. */
const openingQuestion = computed(() => exchanges.value.find((exchange) => exchange.question)?.question ?? '')

/**
 * Findings grouped by the machine they describe, in the order first mentioned.
 *
 * Grouped by tool call — which is how they arrive — a set read in two batches
 * drew a box with an outdoor unit and one indoor unit, then a box with a second
 * indoor unit and an unrelated Tosot. That grouping tells you when the model
 * spoke, which nobody asked. The same field twice for one machine keeps the
 * surer reading.
 */
function byMachine(findings, photos) {
    const groups = new Map()

    for (const finding of findings || []) {
        const subject = finding.subject || 'Apparaat'

        if (!groups.has(subject)) groups.set(subject, { fields: new Map(), photos: new Set() })

        const group = groups.get(subject)
        const seen = group.fields.get(finding.field)

        if (!seen || finding.confidence > seen.confidence) group.fields.set(finding.field, finding)

        for (const id of finding.image_ids || []) {
            if (photos?.[id]) group.photos.add(photos[id])
        }
    }

    return [...groups].map(([subject, group]) => ({
        subject,
        findings: [...group.fields.values()],
        photos: [...group.photos],
    }))
}

/**
 * Notes that this conversation has looked at photographs.
 *
 * Kept in one place because there are three ways in — asking, carrying on after
 * a confirmation, and reopening an old thread — and the warning was set on only
 * the first of them, so it went quiet on precisely the conversations that had
 * already run up the bill.
 */
function notePhotoTools(tools) {
    if ((tools || []).some((tool) => tool?.name === 'view_images')) {
        looked_at_photos.value = true
    }
}

/**
 * Whether pictures are going up with the next question.
 *
 * Three roads lead there and the warning has to cover all of them: photos
 * waiting to be sent, photos parked with this conversation that ride along with
 * every follow-up, and a tool that fetched the ones already on a record.
 */
const costingMore = computed(() =>
    pending_images.value.length > 0 || photos_sent.value > 0 || looked_at_photos.value)

/** A datasheet is cheaper than a photo and far from free: twenty pages is tens of thousands of tokens. */
const costingSome = computed(() => pending_files.value.length > 0)

/**
 * Green when it is worth acting on, amber when it wants confirming, red when it
 * is barely more than a shape. The thresholds match what the tool tells the
 * model they mean.
 */
const confidenceColour = (confidence) =>
    confidence >= 80 ? 'bg-emerald-500' : confidence >= 50 ? 'bg-amber-500' : 'bg-red-400'

const asChoices = (choices) => (choices || []).map((choice) => ({ ...choice, chosen: '', reference: '', sent: false, stale: false }))

const asActions = (pending) => (pending || []).map((action) => ({
    ...action,
    preview: action.preview || 'Nog niet uitgevoerd — bevestig om door te gaan.',
    busy: false,
    stale: false,
    done: '',
}))

/**
 * Earlier questions, fetched once and used for two things: stepping back with the
 * arrows, and the panel that lists them.
 */
async function loadHistory({ force = false } = {}) {
    if (loading_history.value) return
    if (earlier.value.length && !force) return

    loading_history.value = true
    history_error.value = ''

    try {
        const { data } = await axios.get('/assistant/history')
        earlier.value = data.conversations || []
        asked_before.value = earlier.value.map((thread) => thread.title)
    } catch (e) {
        // Not being able to look back is no reason to stop somebody asking
        // something new, so this only ever reports itself in the panel.
        history_error.value = e.response?.data?.message || 'Kon eerdere vragen niet ophalen.'
    } finally {
        loading_history.value = false
    }
}

/**
 * The choices of a reopened turn, in the state they were left in. Answered ones
 * say what was picked, read back from the "Ik bedoel: …" the click sent; ones
 * the conversation went past without answering are marked as such; and on the
 * last turn an unanswered choice can still be clicked, because it still means
 * what it meant.
 */
function reopenedChoices(choices, next) {
    const offered = asChoices(choices)

    if (!next) return offered

    const answered = chosenOptions(offered, next.question)

    return offered.map((choice, index) => answered[index]
        ? { ...choice, chosen: answered[index].label, reference: answered[index].reference, sent: true }
        : { ...choice, stale: true })
}

/**
 * Opens an old conversation and puts you back inside it.
 *
 * Filling the box with the first question was the wrong shape: it threw the thread
 * away and left somebody to type their way back to where they had been. The turns
 * come back so the next question is a follow-up, on the same conversation.
 *
 * Confirmation buttons are deliberately not restored. Their approvals expired with
 * them, and offering one that cannot work is worse than offering none. Choices
 * are: they hold no approval, and an answer that ends in "kies hieronder" with
 * nothing below it reads as broken. See reopenedChoices for how they come back.
 */
async function reopen(thread) {
    loading_history.value = true
    history_error.value = ''

    try {
        const { data } = await axios.get('/assistant/history/' + thread.id)

        const turns = data.turns || []

        /** A reopened thread that once looked at photos still costs what it costs. */
        turns.forEach((turn) => notePhotoTools((turn.tools || []).map((name) => ({ name }))))

        exchanges.value = turns.map((turn, index) => ({
            question: turn.question,
            answer: turn.answer || '',
            error: turn.failure || '',
            pending: false,
            pendingActions: [],
            choices: reopenedChoices(turn.choices, turns[index + 1]),
            downloads: turn.downloads || [],
            unverified: [],
        }))

        conversation.value = data.id
        chapter.value = CHAT
        question.value = ''
        draft.value = ''
        recalled.value = -1
        scrollToLatest()
        inputRef.value?.focus()
    } catch (e) {
        history_error.value = e.response?.data?.message || 'Kon dat gesprek niet openen.'
    } finally {
        loading_history.value = false
    }
}

function askedAt(iso) {
    if (!iso) return ''

    const asked = new Date(iso)
    const clock = asked.toLocaleTimeString('nl-NL', { hour: '2-digit', minute: '2-digit' })

    return asked.toDateString() === new Date().toDateString()
        ? 'vandaag ' + clock
        : asked.toLocaleDateString('nl-NL', { day: 'numeric', month: 'long' }) + ' ' + clock
}

/**
 * The arrows belong to the caret first.
 *
 * They only carry a question back once the caret has nowhere further to go in
 * that direction — up from the very start, down from the very end. Taking them
 * outright is how a multi-line question becomes impossible to edit: one press
 * of up on the second line and what you were writing is gone.
 */
function onArrow(event, direction) {
    const field = event.target
    const at_start = field.selectionStart === 0 && field.selectionEnd === 0
    const at_end = field.selectionStart === field.value.length && field.selectionEnd === field.value.length

    if ((direction < 0 && at_start) || (direction > 0 && at_end)) {
        event.preventDefault()
        recall(direction)
    }
}

/**
 * Steps back through earlier questions, the way a shell does.
 *
 * Half a question already typed is kept and handed back on the way out, rather
 * than being thrown away by an arrow key.
 */
function recall(direction) {
    if (!asked_before.value.length) return

    const next = recalled.value + (direction < 0 ? 1 : -1)

    if (recalled.value === -1 && next >= 0) {
        draft.value = question.value
    }

    if (next < 0) {
        recalled.value = -1
        question.value = draft.value
        draft.value = ''

        return
    }

    if (next >= asked_before.value.length) return

    recalled.value = next
    question.value = asked_before.value[next]
}

/** Everything the panel needs the moment it becomes visible, wherever it lives. */
function start() {
    loadPrompts()
    loadHistory()
    focus()
}

/** Waits for whatever frame this is in to finish putting the field on screen. */
async function focus() {
    await nextTick()
    inputRef.value?.focus()
}

const deciding_photos = ref(false)
const photo_outcome = ref('')

/**
 * Keeps or discards the parked photos, then lets the box close.
 *
 * Kept ones land attached to whatever record the conversation settled — the
 * backend knows, the box does not have to.
 */
async function decidePhotos(keep) {
    if (deciding_photos.value) return

    deciding_photos.value = true

    try {
        await axios.get('/sanctum/csrf-cookie')
        const { data } = keep
            ? await axios.post('/assistant/photos/keep', { conversation: conversation.value })
            : await axios.delete('/assistant/photos', { data: { conversation: conversation.value } })

        photo_outcome.value = data.message || 'Gebeurd.'
        photos_sent.value = 0

        setTimeout(() => {
            asking_about_photos.value = false
            photo_outcome.value = ''
            close()
        }, 1200)
    } catch (e) {
        photo_outcome.value = e.response?.data?.message || 'Dat lukte niet.'
        deciding_photos.value = false

        return
    }

    deciding_photos.value = false
}

function close() {
    /**
     * Photos nobody decided about hold the door once. Closing again closes
     * anyway — the question is a question, not a lock — and undecided photos
     * are cleaned up by themselves after a few days.
     */
    if (photos_sent.value > 0 && !asking_about_photos.value) {
        asking_about_photos.value = true

        return
    }

    chapter.value = CHAT
    asking_about_photos.value = false
    emit('close')
}

async function scrollToLatest() {
    await nextTick()
    if (threadRef.value) threadRef.value.scrollTop = threadRef.value.scrollHeight
}

/** Words per tick and ticks per answer: a short answer types word by word, a long one never takes more than ~1.5s. */
const REVEAL_TICK_MS = 30
const REVEAL_MAX_TICKS = 50

/** Lines markdown reads as a whole: a table row, a list item, a heading, a quote, a rule. */
const WHOLE_LINE = /^\s*(\||[-*+]\s|\d+[.)]\s|#{1,6}\s|>|-{3,}\s*$)/
const TABLE_RULE = /^\s*\|[\s:|-]*-[\s:|-]*$/

/** The answers still typing, by their timer, so closing the box or asking again can finish them at once. */
const revealing = new Map()

/** Movement only for whoever has not asked their system for less of it. */
const motionAllowed = () => window.matchMedia?.('(prefers-reduced-motion: no-preference)').matches === true

/**
 * The pieces an answer is typed in: words, but a line markdown reads as a whole
 * comes in whole, and a table's header comes in with the rule under it; without
 * that rule markdown shows the header as a row of pipes.
 */
function piecesOf(text) {
    const pieces = []

    for (const line of text.split(/(\n)/)) {
        if (TABLE_RULE.test(line) && /^\s*\|/.test(pieces.at(-2) ?? '')) {
            pieces.splice(-2, 2, pieces.at(-2) + pieces.at(-1) + line)
        } else if (WHOLE_LINE.test(line)) {
            pieces.push(line)
        } else {
            pieces.push(...line.split(/(\s+)/).filter(Boolean))
        }
    }

    return pieces
}

/** What is typed so far, without the raw signs of a link still being written or bold not yet closed. */
function typedSoFar(text) {
    const link = text.lastIndexOf('[')
    const shown = link !== -1 && !/^\[[^\]]*\]\([^)]*\)/.test(text.slice(link)) ? text.slice(0, link) : text

    return (shown.match(/\*\*/g) || []).length % 2 === 1 ? shown + '**' : shown
}

/**
 * An answer typed into the conversation rather than dropped into it.
 *
 * The answer itself is complete from the start — what is sent back as history
 * never depends on how far the typing got — and the cards under it come in once
 * the text is done. The view follows the text down, unless somebody scrolled up
 * to read.
 */
function revealAnswer(exchange, text) {
    exchange.answer = text

    if (!text || !motionAllowed()) return

    const pieces = piecesOf(text)
    const step = Math.max(1, Math.ceil(pieces.length / REVEAL_MAX_TICKS))
    let shown = 0

    exchange.shown = ''
    exchange.typing = true

    const timer = setInterval(() => {
        const thread = threadRef.value
        const following = thread && thread.scrollHeight - thread.scrollTop - thread.clientHeight < 80

        shown = Math.min(pieces.length, shown + step)
        exchange.shown = typedSoFar(pieces.slice(0, shown).join(''))

        if (shown >= pieces.length) finishReveal(timer)
        if (following) scrollToLatest()
    }, REVEAL_TICK_MS)

    revealing.set(timer, exchange)
}

function finishReveal(timer) {
    clearInterval(timer)
    revealing.get(timer).typing = false
    revealing.delete(timer)
}

/**
 * Every answer still typing, shown whole with what comes under it: before a new
 * question marks its proposals as overtaken, and when the box closes, since the
 * conversation outlives it and would otherwise reopen half-typed.
 */
function finishTyping() {
    revealing.forEach((exchange, timer) => finishReveal(timer))
}

async function ask() {
    const asked = question.value.trim()
    if (asked.length < 2 || asking.value) return

    finishTyping()

    const history = historyFor(exchanges.value)

    // A proposal nobody acted on before asking something else has been overtaken.
    // Left clickable it is a button that makes a second copy of something the
    // conversation has already moved past.
    exchanges.value.forEach((exchange) => {
        exchange.pendingActions.forEach((action) => {
            if (!action.done) action.stale = true
        })

        // A picker left behind goes the same way. Clicked later it would answer
        // a question the conversation has moved past — and one clicked but never
        // sent must not keep saying "Gekozen" as though the model heard it.
        exchange.choices.forEach((entry) => {
            if (!entry.sent) entry.stale = true
        })
    })

    const images = pending_images.value.slice()
    const files = pending_files.value.slice()
    pending_images.value = []
    pending_files.value = []

    /**
     * Reactive before it is pushed, not after.
     *
     * A plain object handed to a ref array stays plain in the variable holding
     * it: the array reads back a proxy, but `exchange.answer = ...` writes to
     * the raw one and nothing is told. It repainted anyway while one component
     * drew the whole box — some other ref always changed in the same breath —
     * and stopped the moment the conversation moved into a slot of its own,
     * which left an answer sitting in memory under "aan het opzoeken".
     */
    const exchange = reactive({ question: asked, images, files: files.map((file) => file.name), answer: '', error: '', pending: true, pendingActions: [], choices: [], tours: [], downloads: [], findings: [], unreadable: [], photos: {}, unverified: [], live: true, typing: false, shown: '' })
    exchanges.value.push(exchange)
    asked_before.value.unshift(asked)
    recalled.value = -1
    draft.value = ''
    // The stored list is now a question behind; fetch it fresh next time.
    earlier.value = []
    question.value = ''
    asking.value = true
    scrollToLatest()

    try {
        // The leading slash matters: without it this resolves relative to the
        // current page and 404s on anything nested like /serviceorders/12.
        await axios.get('/sanctum/csrf-cookie')
        // Which page this is asked from is reported, not interpreted: "wie heeft
        // deze order gesloten" is unanswerable without it, and the backend decides
        // what a path means so a made-up one cannot put words into the prompt.
        const { data } = await axios.post(
            '/assistant/ask',
            {
                question: asked,
                page: window.location.pathname,
                history,
                conversation: conversation.value,
                images: images.length ? images : undefined,
                documents: files.length ? files : undefined,
            },
            { timeout: ASK_TIMEOUT_MS },
        )
        photos_sent.value += images.length

        /**
         * Tracked on its own rather than read back off the exchange: that object
         * is pushed before its tools are filled in, so a computed watching it
         * never hears about the change and the warning stayed dark on exactly the
         * turns that cost the most.
         */
        takeResponse(exchange, data)
    } catch (e) {
        // A broad question can take a few rounds, so the wait is long on purpose.
        // Spinning for ever is not an option though: without this it never stops,
        // and someone watching it has no way to tell working from broken.
        if (e.code === 'ECONNABORTED') {
            exchange.error = 'Deze vraag duurde te lang. Probeer hem smaller te stellen.'
        } else if (e.response?.status === 429) {
            exchange.error = 'Even wachten, er zijn te veel vragen achter elkaar gesteld.'
        } else {
            exchange.error = e.response?.data?.message
                || e.response?.data?.errors?.question?.[0]
                || 'Er ging iets mis bij het stellen van de vraag.'
        }
        // A question that failed is not lost work, so it goes back in the box
        // ready to be sent again or reworded — photos included.
        question.value = asked
        pending_images.value = images
    } finally {
        exchange.pending = false
        asking.value = false
        scrollToLatest()
        inputRef.value?.focus()
    }
}

/**
 * Answers a choice on the person's behalf.
 *
 * Sent as a question, because that is what it is: clicking is the answer, and the
 * reference travels with it so there is nothing left to guess about which record
 * was meant.
 *
 * Sent only when it is the last unanswered choice of its turn. A turn can carry
 * two pickers — which product, which werkbon — and firing on the first click
 * shipped half an answer and killed the other question unasked. So the clicks
 * collect, and the last one sends them together.
 */
function choose(choice, option) {
    if (asking.value || choice.chosen || choice.stale) return

    choice.chosen = option.label
    choice.reference = option.reference

    const owner = exchanges.value.find((exchange) => exchange.choices.includes(choice))
    const answered = (owner?.choices || []).filter((entry) => entry.chosen && !entry.stale)

    if ((owner?.choices || []).some((entry) => !entry.chosen && !entry.stale)) return

    answered.forEach((entry) => { entry.sent = true })
    question.value = choiceAnswer(answered.map((entry) => ({ label: entry.chosen, reference: entry.reference })))
    ask()
}

/** Opens the record without answering the question that is still standing. */
function openRecord(path) {
    close()
    router.visit(path)
}

/**
 * A rondleiding the assistant put under its answer. A chapter made for the other
 * kind of screen is shown but cannot be started here, with the reason why.
 */
function tourOfferFits(offer) {
    if (offer.device === 'phone') return !isDesktop()
    if (offer.device === 'desktop') return isDesktop()

    return true
}

function tourOfferNote(offer) {
    if (!tourOfferFits(offer)) return offer.device === 'phone' ? 'Werkt alleen op een telefoon' : 'Werkt alleen op een groot scherm'

    return offer.chapter ? 'Op je scherm uitgelegd, met gesproken tekst' : 'Kies zelf welke hoofdstukken je wilt zien'
}

function startTourOffer(offer) {
    if (offer.is_example) return
    close()
    requestTour(offer.tour, offer.chapter)
}

/** One turn's answer into its exchange: the same for a question as after a click. */
function takeResponse(exchange, data) {
    revealAnswer(exchange, data.answer)
    notePhotoTools(data.tools)
    exchange.pendingActions = asActions(data.pending)
    exchange.choices = asChoices(data.choices)
    exchange.tours = data.tours || []
    exchange.downloads = data.downloads || []
    exchange.findings = data.findings || []
    exchange.unreadable = data.unreadable || []
    exchange.photos = data.photos || {}
    exchange.unverified = data.unverified || []
}

/**
 * Carries out something the assistant proposed. The token holds what was
 * proposed, so nothing here describes the action — sending our own idea of it
 * would let the button and the words above it drift apart.
 */
async function confirmAction(action) {
    if (action.busy || action.done || action.is_example) return

    action.busy = true

    try {
        await axios.get('/sanctum/csrf-cookie')
        const { data } = await axios.post('/assistant/confirm', { token: action.token })
        action.done = data.message
        proceed()
    } catch (e) {
        // Remembered as a failure, not as done: read back as "[al uitgevoerd]", a
        // refused appointment was reported to the planner as booked.
        action.done = e.response?.data?.message || 'Het is niet gelukt.'
        action.failed = true
    } finally {
        action.busy = false
        scrollToLatest()
    }
}

/**
 * Picks the conversation up on its own after a confirmation.
 *
 * Clicking the button is an answer, so it should not also need typing out. A
 * conversation that had just said it would add the task and plan a mechanic used
 * to stop dead here, knowing exactly what came next and waiting to be asked.
 */
async function proceed() {
    if (asking.value) return

    const history = historyFor(exchanges.value)

    if (!history.length) return

    const exchange = reactive({ question: '', answer: '', error: '', pending: true, pendingActions: [], choices: [], tours: [], downloads: [], findings: [], unreadable: [], unverified: [], live: true, typing: false, shown: '' })
    exchanges.value.push(exchange)
    asking.value = true
    scrollToLatest()

    try {
        const { data } = await axios.post(
            '/assistant/continue',
            { page: window.location.pathname, history, conversation: conversation.value },
            { timeout: ASK_TIMEOUT_MS },
        )
        takeResponse(exchange, data)
    } catch (e) {
        // Nothing was lost if this fails: the action itself already happened, and
        // the next thing typed picks the thread up anyway.
        exchange.error = e.response?.data?.message || 'Kon niet verder; stel je volgende vraag gewoon.'
    } finally {
        exchange.pending = false
        asking.value = false
        scrollToLatest()
    }
}

/** A fresh thread, and the cursor back where the next question goes. */
function newThread() {
    startOver()
    inputRef.value?.focus()
}

onMounted(start)

/** Closed, the conversation stays: whole, and without replaying its entrance when the box opens again. */
onBeforeUnmount(() => {
    finishTyping()
    exchanges.value.forEach((exchange) => {
        exchange.live = false
    })
})

defineExpose({ start, focus, close })
</script>

<style scoped>
/** A new turn comes in rather than appears: a short rise and fade, nothing more. */
.assistant-enter {
    animation: assistant-enter 220ms ease-out both;
}

@keyframes assistant-enter {
    from {
        opacity: 0;
        transform: translateY(6px);
    }

    to {
        opacity: 1;
        transform: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    .assistant-enter {
        animation: none;
    }
}
</style>
