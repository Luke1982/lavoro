<template>
    <div class="min-h-screen flex relative">
        <img src="/img/bg.png" alt="" class="hidden lg:block absolute inset-0 w-full h-full object-cover" />

        <div class="hidden lg:flex lg:w-[55%] relative flex-col">
            <div class="relative z-10 flex flex-col justify-between h-full p-12">
                <img src="/img/logo-neg.svg" alt="Lavoro" class="h-9 w-auto self-start" />
            </div>
        </div>

        <div class="flex-1 flex flex-col items-end justify-center p-6 lg:pr-30 relative">
            <img src="/img/bg-mobile.png" alt="" class="lg:hidden absolute inset-0 w-full h-full object-cover" />

            <div
                class="w-full max-w-xl relative z-10 lg:bg-lavoro-dark lg:border lg:border-white/10 lg:rounded-2xl lg:p-16 lg:min-h-[calc(100vh-12rem)] lg:flex lg:flex-col lg:justify-center lg:min-w-130">
                <div class="lg:hidden mb-10">
                    <img src="/img/logo-neg.svg" alt="Lavoro" class="h-10 mx-auto" />
                </div>

                <p class="text-lavoro-green font-medium text-sm mb-1">Nog één stap</p>
                <h2 class="text-3xl font-bold text-white leading-snug mb-4">{{ heading }}</h2>
                <p class="text-gray-400 text-sm mb-8 leading-relaxed">{{ explanation }}</p>

                <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0 -translate-y-1"
                    leave-active-class="transition duration-150 ease-in" leave-to-class="opacity-0">
                    <div v-if="notice" :key="notice.text" class="mb-6 rounded-lg border px-4 py-3 text-sm"
                        :class="notice.error ? 'border-red-500/30 bg-red-500/10 text-red-400' : 'border-green-500/30 bg-green-500/10 text-green-400'">
                        {{ notice.text }}
                    </div>
                </Transition>

                <div v-if="stage === 'authenticator_setup'" class="mb-6 flex flex-col sm:flex-row items-center gap-6">
                    <div class="rounded-xl bg-white p-3 shrink-0 [&>svg]:h-44 [&>svg]:w-44" v-html="qrCode" />
                    <div class="text-sm text-gray-400 space-y-2">
                        <p>Scan de code met Google Authenticator, Microsoft Authenticator of een andere authenticator-app.</p>
                        <p>Lukt scannen niet? Vul deze sleutel in de app in:</p>
                        <p class="font-mono text-white tracking-wider select-all break-all">{{ secret }}</p>
                    </div>
                </div>

                <div v-if="stage === 'choose'" class="space-y-3">
                    <button v-for="option in options" :key="option.id" type="button"
                        :disabled="option.id === 'passkey' && !supported" @click="choose(option.id)"
                        class="group w-full flex items-center gap-4 rounded-xl border border-white/10 bg-white/5 px-4 py-4 text-left transition-colors hover:border-lavoro-blue hover:bg-white/10 disabled:opacity-40 disabled:hover:border-white/10 disabled:hover:bg-white/5 disabled:cursor-not-allowed">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-lavoro-blue/15 text-lavoro-blue group-hover:text-lavoro-green transition-colors">
                            <component :is="icons[option.id]" class="h-5 w-5" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold text-white">{{ option.name }}</span>
                            <span class="block text-xs text-gray-400 mt-0.5">{{ optionHint(option) }}</span>
                        </span>
                        <ChevronRightIcon class="h-4 w-4 shrink-0 text-gray-500 group-hover:text-white transition-colors" />
                    </button>

                    <div class="flex justify-end pt-2 text-sm">
                        <a href="/logout" class="text-gray-500 hover:text-gray-400 transition-colors">Annuleren</a>
                    </div>
                </div>

                <form v-else class="space-y-5" @submit.prevent="submit">
                    <div v-if="asksCode">
                        <label for="code" class="block text-sm text-gray-400 mb-2">{{ codeLabel }}</label>
                        <div class="flex items-center gap-3 rounded-lg border bg-white/5 px-4 py-3 focus-within:border-lavoro-blue transition-colors"
                            :class="codeForm.errors.code ? 'border-red-500/50' : 'border-white/10'">
                            <KeyIcon class="h-5 w-5 text-gray-500 dark:text-slate-400 shrink-0" />
                            <input id="code" ref="codeInput" v-model="codeForm.code" type="text" inputmode="numeric"
                                autocomplete="one-time-code" maxlength="7" placeholder="123456" required
                                class="flex-1 bg-transparent text-white placeholder-gray-600 text-lg tracking-[0.4em] font-mono outline-none" />
                        </div>
                        <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0 -translate-y-1">
                            <p v-if="codeForm.errors.code" class="mt-2 text-sm text-red-400">{{ codeForm.errors.code }}</p>
                        </Transition>
                    </div>

                    <p v-else-if="!supported" class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
                        Dit apparaat of deze browser kan geen passkeys gebruiken.
                        {{ options.length ? 'Kies een andere manier.' : 'Gebruik een ander apparaat, of vraag je beheerder om een andere manier.' }}
                    </p>

                    <template v-if="asksCode || supported">
                        <label class="flex items-center gap-2 text-sm text-gray-400 cursor-pointer select-none">
                            <input v-model="trust" type="checkbox" class="rounded accent-lavoro-blue h-4 w-4" />
                            Onthoud dit apparaat {{ trustDays }} dagen
                        </label>

                        <button type="submit" :disabled="busy"
                            class="w-full flex items-center justify-center gap-2 rounded-lg bg-gradient-to-r from-lavoro-blue to-lavoro-green py-3 text-sm font-semibold text-white shadow-lg disabled:opacity-50 transition-opacity">
                            <svg v-if="busy" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                                <circle cx="12" cy="12" r="10" class="opacity-25" />
                                <path d="M4 12a8 8 0 018-8" class="opacity-75" />
                            </svg>
                            <span>{{ submitLabel }}</span>
                            <ArrowRightIcon v-if="!busy" class="h-4 w-4" />
                        </button>
                    </template>

                    <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0 -translate-y-1">
                        <p v-if="passkeyError" class="text-sm text-red-400">{{ passkeyError }}</p>
                    </Transition>

                    <div class="flex justify-between gap-4 text-sm">
                        <button v-if="stage === 'email'" type="button" :disabled="resending" @click="resend"
                            class="text-lavoro-green hover:text-lavoro-green/80 transition-colors disabled:opacity-50">
                            Nieuwe code sturen
                        </button>
                        <span v-else />
                        <span class="flex gap-4">
                            <button v-if="options.length" type="button" @click="choose(null)"
                                class="text-lavoro-green hover:text-lavoro-green/80 transition-colors">
                                Andere manier kiezen
                            </button>
                            <a href="/logout" class="text-gray-500 hover:text-gray-400 transition-colors">Annuleren</a>
                        </span>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import { ArrowRightIcon, ChevronRightIcon, DevicePhoneMobileIcon, EnvelopeIcon, FingerPrintIcon, KeyIcon } from '@heroicons/vue/24/outline'
import { createPasskey, passkeysSupported, signWithPasskey } from '@/Utilities/passkeys'

const props = defineProps({
    stage: { type: String, required: true },
    method: { type: String, default: null },
    options: { type: Array, default: () => [] },
    email: { type: String, required: true },
    trustDays: { type: Number, required: true },
    firstTime: { type: Boolean, default: false },
    mailError: { type: String, default: null },
    qrCode: { type: String, default: null },
    secret: { type: String, default: null },
    passkeyOptions: { type: String, default: null },
})

const page = usePage()
const codeInput = useTemplateRef('codeInput')
const trust = ref(true)
const resending = ref(false)
const passkeyBusy = ref(false)
const passkeyError = ref(null)
const supported = passkeysSupported()

const codeForm = useForm({ code: '' })

const asksCode = computed(() => ['email', 'authenticator', 'authenticator_setup'].includes(props.stage))
const busy = computed(() => codeForm.processing || passkeyBusy.value)

const icons = { email: EnvelopeIcon, authenticator: DevicePhoneMobileIcon, passkey: FingerPrintIcon }

const heading = computed(() => ({
    choose: 'Hoe wil je bevestigen?',
    email: 'Check je e-mail',
    authenticator: 'Open je authenticator-app',
    authenticator_setup: 'Koppel je authenticator-app',
    passkey: 'Bevestig dat jij het bent',
    passkey_setup: 'Stel je passkey in',
}[props.stage]))

const explanation = computed(() => {
    if (props.stage === 'email') {
        const then = props.firstTime ? afterTheCode[props.method] : ''

        return `We hebben een code van zes cijfers gestuurd naar ${props.email}.${then}`
    }

    return {
        choose: 'Kies een van de manieren die voor jou zijn ingesteld.',
        authenticator: 'Vul de code van zes cijfers in die de app nu laat zien.',
        authenticator_setup: 'Vanaf nu log je in met je wachtwoord en een code uit deze app.',
        passkey: 'Gebruik je vingerafdruk, je gezicht of de pincode van je apparaat.',
        passkey_setup: 'Je apparaat maakt een sleutel die alleen met jouw vingerafdruk, gezicht of pincode werkt. Daarna kun je ook zonder wachtwoord inloggen, met de knop op het inlogscherm.',
    }[props.stage]
})

const afterTheCode = {
    authenticator: ' Daarna koppel je je authenticator-app.',
    passkey: ' Daarna stel je je passkey in.',
}

const codeLabel = computed(() => (props.stage === 'email' ? 'Code uit de e-mail' : 'Code uit de app'))

const submitLabel = computed(() => ({
    passkey: 'Bevestig met vingerafdruk of gezicht',
    passkey_setup: 'Passkey instellen',
}[props.stage] ?? 'Verder'))

const notice = computed(() => {
    const flash = page.props.flash || {}
    const error = flash.error || props.mailError || page.props.errors?.credential

    if (error) {
        return { text: error, error: true }
    }

    return flash.success ? { text: flash.success, error: false } : null
})

function submit() {
    return asksCode.value ? submitCode() : submitPasskey()
}

function submitCode() {
    codeForm.transform((data) => ({ ...data, trust: trust.value })).post('/login/tweede-stap', {
        onSuccess: () => codeForm.reset('code'),
        onError: () => {
            codeForm.reset('code')
            nextTick(() => codeInput.value?.focus())
        },
    })
}

async function submitPasskey() {
    passkeyError.value = null
    passkeyBusy.value = true

    try {
        const credential = props.stage === 'passkey'
            ? await signWithPasskey(props.passkeyOptions)
            : await createPasskey(props.passkeyOptions)

        router.post('/login/tweede-stap/passkey', { credential, trust: trust.value }, {
            onFinish: () => (passkeyBusy.value = false),
        })
    } catch (error) {
        passkeyBusy.value = false
        passkeyError.value = error?.name === 'NotAllowedError'
            ? 'Afgebroken of niet gelukt. Probeer het opnieuw.'
            : 'Je apparaat kon de passkey niet gebruiken. Probeer het opnieuw.'
    }
}

function resend() {
    resending.value = true
    router.post('/login/tweede-stap/opnieuw', {}, { onFinish: () => (resending.value = false) })
}

function choose(method) {
    router.post('/login/tweede-stap/kies', { method })
}

function optionHint(option) {
    if (option.id === 'email') {
        return `Een code naar ${props.email}`
    }

    if (option.id === 'passkey' && !supported) {
        return 'Kan niet op dit apparaat'
    }

    if (!option.linked) {
        return option.id === 'passkey' ? 'Nu instellen, na een code per e-mail' : 'Nu koppelen, na een code per e-mail'
    }

    return option.id === 'passkey' ? 'Vingerafdruk, gezicht of pincode' : 'Een code uit je app'
}

onMounted(() => codeInput.value?.focus())
</script>

<script>
import EmptyLayout from '@/Layouts/EmptyLayout.vue'
export default {
    layout: EmptyLayout,
}
</script>
