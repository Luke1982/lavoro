<template>
    <ModalDialog :open="open" @update:open="$emit('update:open', $event)" :title="title"
        max-width-class="sm:max-w-md">
        <div class="flex flex-col gap-3">
            <div class="relative aspect-[4/3] w-full overflow-hidden rounded-lavoro-sm bg-slate-900">
                <video ref="video" muted playsinline autoplay
                    class="absolute inset-0 size-full object-cover transition-opacity duration-300"
                    :class="streaming ? 'opacity-100' : 'opacity-0'" />
                <div class="pointer-events-none absolute inset-x-8 top-1/2 h-2/5 -translate-y-1/2 rounded-md border-2 transition-colors duration-200"
                    :class="flash ? 'border-green-400 bg-green-400/10' : 'border-white/70'" />
                <Transition v-bind="fadeUp">
                    <p v-if="cameraError"
                        class="absolute inset-0 flex items-center justify-center p-6 text-center text-sm text-white">
                        {{ cameraError }}
                    </p>
                </Transition>
                <button v-if="hasTorch" type="button" @click="toggleTorch"
                    class="absolute right-2 bottom-2 flex size-10 items-center justify-center rounded-full bg-black/50 text-white transition-colors hover:bg-black/70"
                    v-tooltip="torchOn ? 'Lamp uit' : 'Lamp aan'">
                    <FlashlightOffIcon v-if="torchOn" class="size-5" />
                    <FlashlightIcon v-else class="size-5" />
                </button>
            </div>

            <Transition v-bind="fadeUp" mode="out-in">
                <p v-if="message" :key="message" class="text-sm text-gray-600 dark:text-slate-300">{{ message }}</p>
            </Transition>

            <slot />

            <form @submit.prevent="submitTyped" class="flex items-start gap-2">
                <TextInput v-model="typed" placeholder="Of typ de code" class="flex-grow" />
                <button type="submit"
                    class="px-4 py-2 rounded-md text-sm font-medium bg-lavoro-blue text-white hover:bg-lavoro-blue/90 transition-colors">
                    Zoeken
                </button>
            </form>
        </div>
    </ModalDialog>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { Flashlight as FlashlightIcon, FlashlightOff as FlashlightOffIcon } from '@lucide/vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import { barcodeDetector } from '@/Utilities/barcodeDetector.js'
import { fadeUp } from '@/Utilities/transitions.js'

/**
 * A live camera that reads barcodes and QR codes while it looks, without taking a photo.
 * Every code read is emitted as `detected`; what it means is up to whoever opened it,
 * which says so through `message`. The same code held in front of the camera is only
 * reported again once it has been out of view for a moment. A code can also be typed,
 * or come from a handheld scanner, which types it and presses Enter.
 */
const props = defineProps({
    open: { type: Boolean, required: true },
    title: { type: String, default: 'Code scannen' },
    message: { type: String, default: '' },
})

const emit = defineEmits(['update:open', 'detected'])

const GONE_AFTER_MS = 1000

const video = ref(null)
const streaming = ref(false)
const cameraError = ref('')
const flash = ref(false)
const hasTorch = ref(false)
const torchOn = ref(false)
const typed = ref('')

let stream = null
let session = 0
let lastValue = null
let lastSeenAt = 0

const isCurrent = (mine) => mine === session

watch(() => props.open, (open) => (open ? start() : stop()))

onBeforeUnmount(stop)

async function start() {
    const mine = ++session
    cameraError.value = ''
    typed.value = ''
    lastValue = null

    const detecting = barcodeDetector()
    let opened

    try {
        opened = await navigator.mediaDevices.getUserMedia({
            audio: false,
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
        })
    } catch (error) {
        if (isCurrent(mine)) {
            cameraError.value = cameraErrorText(error)
        }
        return
    }

    if (!isCurrent(mine)) {
        opened.getTracks().forEach((track) => track.stop())
        return
    }

    stream = opened
    const track = stream.getVideoTracks()[0]
    hasTorch.value = !!track?.getCapabilities?.().torch
    focusContinuously(track)

    await waitForVideo()
    if (!isCurrent(mine) || !video.value) {
        return
    }

    video.value.srcObject = stream
    await video.value.play().catch(() => {})
    streaming.value = true

    try {
        const detector = await detecting
        if (isCurrent(mine)) {
            scan(detector, mine)
        }
    } catch {
        if (isCurrent(mine)) {
            stop()
            cameraError.value = 'De codelezer kon niet laden. Typ de code hieronder.'
        }
    }
}

function stop() {
    session++
    streaming.value = false
    torchOn.value = false
    hasTorch.value = false
    stopTracks()
    if (video.value) {
        video.value.srcObject = null
    }
}

function stopTracks() {
    stream?.getTracks().forEach((track) => track.stop())
    stream = null
}

async function waitForVideo() {
    for (let tries = 0; !video.value && tries < 20; tries++) {
        await new Promise((resolve) => requestAnimationFrame(resolve))
    }
}

function focusContinuously(track) {
    if (track?.getCapabilities?.().focusMode?.includes('continuous')) {
        track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {})
    }
}

/** Reads the next frame the moment the last one is done, so a slow phone never queues frames up. */
function scan(detector, mine) {
    const element = video.value
    if (!isCurrent(mine) || !element) {
        return
    }

    const next = () => {
        if (!isCurrent(mine)) {
            return
        }
        if (element.requestVideoFrameCallback) {
            element.requestVideoFrameCallback(() => scan(detector, mine))
        } else {
            requestAnimationFrame(() => scan(detector, mine))
        }
    }

    if (element.readyState < 2) {
        next()
        return
    }

    detector.detect(element)
        .then((codes) => {
            const value = codes.find((code) => code.rawValue)?.rawValue?.trim()
            if (value && isCurrent(mine)) {
                report(value)
            }
        })
        .catch(() => {})
        .finally(next)
}

function report(value) {
    const now = Date.now()
    const stillInView = value === lastValue && now - lastSeenAt < GONE_AFTER_MS
    lastValue = value
    lastSeenAt = now
    if (stillInView) {
        return
    }

    flash.value = true
    setTimeout(() => { flash.value = false }, 300)
    navigator.vibrate?.(40)

    emit('detected', value)
}

function submitTyped() {
    const value = typed.value.trim()
    if (value) {
        emit('detected', value)
        typed.value = ''
    }
}

async function toggleTorch() {
    const track = stream?.getVideoTracks()[0]
    if (!track) {
        return
    }
    const wanted = !torchOn.value
    try {
        await track.applyConstraints({ advanced: [{ torch: wanted }] })
        torchOn.value = wanted
    } catch {
        hasTorch.value = false
    }
}

function cameraErrorText(error) {
    if (!navigator.mediaDevices) {
        return 'Deze browser geeft geen toegang tot de camera. Typ de code hieronder.'
    }
    if (error?.name === 'NotAllowedError') {
        return 'Geen toestemming voor de camera. Sta de camera toe in de instellingen, of typ de code hieronder.'
    }
    if (error?.name === 'NotFoundError' || error?.name === 'OverconstrainedError') {
        return 'Geen camera gevonden. Typ de code hieronder.'
    }

    return 'De camera kon niet starten. Typ de code hieronder.'
}
</script>
