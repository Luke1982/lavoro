<template>
    <div class="min-h-screen flex relative">
        <!-- Full-screen background (desktop) -->
        <img src="/img/bg.png" alt="" class="hidden lg:block absolute inset-0 w-full h-full object-cover" />

        <!-- Left panel: marketing copy (desktop only) -->
        <div class="hidden lg:flex lg:w-[55%] relative flex-col">
            <div class="relative z-10 flex flex-col justify-between h-full p-12">
                <img src="/img/logo-neg.svg" alt="Lavoro" class="h-9 w-auto self-start" />

                <div>
                    <h1 class="text-5xl font-bold text-white leading-tight">
                        Werk slimmer.<br>
                        Service <span
                            class="bg-gradient-to-r from-lavoro-blue to-lavoro-green bg-clip-text text-transparent">beter.</span>
                    </h1>
                    <p class="mt-4 text-white/55 text-sm max-w-sm leading-relaxed">
                        Lavoro helpt serviceteams om werkbonnen, planning en klantinformatie naadloos te beheren.
                    </p>

                    <div class="mt-10 grid grid-cols-3 gap-6">
                        <div v-for="feature in features" :key="feature.title">
                            <component :is="feature.icon" class="h-10 w-10 mb-4" :class="feature.color" />
                            <p class="text-white text-sm font-semibold">{{ feature.title }}</p>
                            <p class="text-white/45 text-xs mt-1 leading-relaxed">{{ feature.body }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right panel: login form -->
        <div class="flex-1 flex flex-col items-end justify-center p-6 lg:pr-30 relative">
            <img src="/img/bg-mobile.png" alt="" class="lg:hidden absolute inset-0 w-full h-full object-cover" />

            <div
                class="w-full max-w-xl relative z-10 lg:bg-lavoro-dark lg:border lg:border-white/10 lg:rounded-2xl lg:p-16 lg:min-h-[calc(100vh-12rem)] lg:flex lg:flex-col lg:justify-center lg:min-w-130">
                <!-- Mobile logo -->
                <div class="lg:hidden mb-10">
                    <img src="/img/logo-neg.svg" alt="Lavoro" class="h-10 mx-auto" />
                </div>
                <p class="text-lavoro-green font-medium text-sm mb-1">Welkom terug! 👋</p>
                <h2 class="text-3xl font-bold text-white leading-snug mb-8">
                    Log in om verder<br>te gaan in Lavoro
                </h2>

                <form class="space-y-5" @submit.prevent="login">
                    <!-- Email -->
                    <div>
                        <label class="block text-sm text-gray-400 mb-2">E-mailadres</label>
                        <div
                            class="flex items-center gap-3 rounded-lg border border-white/10 bg-white/5 px-4 py-3 focus-within:border-lavoro-blue transition-colors">
                            <EnvelopeIcon class="h-5 w-5 text-gray-500 dark:text-slate-400 shrink-0" />
                            <input v-model="loginForm.email" id="email" name="email" type="email" autocomplete="email"
                                required placeholder="jouw@email.nl"
                                class="flex-1 bg-transparent text-white placeholder-gray-600 text-sm outline-none" />
                        </div>
                    </div>

                    <!-- Password -->
                    <div>
                        <label class="block text-sm text-gray-400 mb-2">Wachtwoord</label>
                        <div
                            class="flex items-center gap-3 rounded-lg border border-white/10 bg-white/5 px-4 py-3 focus-within:border-lavoro-blue transition-colors">
                            <LockClosedIcon class="h-5 w-5 text-gray-500 dark:text-slate-400 shrink-0" />
                            <input :type="showPassword ? 'text' : 'password'" v-model="loginForm.password" id="password"
                                name="password" autocomplete="current-password" required placeholder="••••••••"
                                class="flex-1 bg-transparent text-white placeholder-gray-600 text-sm outline-none" />
                            <button type="button" @click="showPassword = !showPassword"
                                class="text-gray-500 dark:text-slate-400 hover:text-gray-300 transition-colors">
                                <EyeSlashIcon v-if="showPassword" class="h-5 w-5" />
                                <EyeIcon v-else class="h-5 w-5" />
                            </button>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <a href="/password/forgot" class="text-sm text-lavoro-green hover:text-lavoro-green/80 transition-colors">
                            Wachtwoord vergeten?
                        </a>
                    </div>

                    <!-- Errors -->
                    <div v-if="flatErrors.length"
                        class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-400">
                        <ul class="list-disc list-inside space-y-0.5">
                            <li v-for="(msg, i) in flatErrors" :key="i">{{ msg }}</li>
                        </ul>
                    </div>

                    <!-- Submit -->
                    <button type="submit" :disabled="loginForm.processing"
                        class="w-full flex items-center justify-center gap-2 rounded-lg bg-gradient-to-r from-lavoro-blue to-lavoro-green py-3 text-sm font-semibold text-white shadow-lg disabled:opacity-50 transition-opacity">
                        <svg v-if="loginForm.processing" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="3">
                            <circle cx="12" cy="12" r="10" class="opacity-25" />
                            <path d="M4 12a8 8 0 018-8" class="opacity-75" />
                        </svg>
                        <span>Inloggen</span>
                        <ArrowRightIcon v-if="!loginForm.processing" class="h-4 w-4" />
                    </button>
                </form>

                <template v-if="passkeys">
                    <div class="my-6 flex items-center gap-3 text-xs text-gray-500">
                        <span class="h-px flex-1 bg-white/10" />of<span class="h-px flex-1 bg-white/10" />
                    </div>

                    <button type="button" :disabled="passkeyBusy || loginForm.processing" @click="loginWithPasskey"
                        class="w-full flex items-center justify-center gap-2 rounded-lg border border-white/10 bg-white/5 py-3 text-sm font-semibold text-white transition-colors hover:border-lavoro-blue hover:bg-white/10 disabled:opacity-50">
                        <svg v-if="passkeyBusy" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="3">
                            <circle cx="12" cy="12" r="10" class="opacity-25" />
                            <path d="M4 12a8 8 0 018-8" class="opacity-75" />
                        </svg>
                        <FingerPrintIcon v-else class="h-5 w-5 text-lavoro-green" />
                        <span>Inloggen met vingerafdruk of gezicht</span>
                    </button>
                </template>

                <p class="mt-8 text-center text-sm text-gray-600 dark:text-slate-400">
                    Nog geen account?
                    <a href="mailto:" class="text-gray-500 dark:text-slate-400 hover:text-gray-400 transition-colors">Neem contact op</a>
                    met je beheerder.
                </p>

                <p v-if="page.props.privacy_url" class="mt-3 text-center text-xs">
                    <a :href="page.props.privacy_url" target="_blank" rel="noopener"
                        class="text-gray-500 dark:text-slate-400 hover:text-gray-400 transition-colors">Privacyverklaring</a>
                </p>
            </div>
        </div>
    </div>
</template>

<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { passkeysSupported, signWithPasskey } from '@/Utilities/passkeys';
import { ref, computed } from 'vue';
import {
    EnvelopeIcon,
    LockClosedIcon,
    EyeIcon,
    EyeSlashIcon,
    ArrowRightIcon,
    FingerPrintIcon,
    BoltIcon,
    ShieldCheckIcon,
    PresentationChartLineIcon,
} from '@heroicons/vue/24/outline';

const page = usePage();

const loginForm = useForm({
    email: '',
    password: '',
});

const showPassword = ref(false);

const passkeys = passkeysSupported();
const passkeyBusy = ref(false);
const passkeyError = ref(null);

const flatErrors = computed(() => [
    ...Object.values({ ...page.props.errors, ...loginForm.errors }).flat(),
    ...(passkeyError.value ? [passkeyError.value] : []),
]);

/** Asks the device for any passkey it holds for Lavoro; the server finds out whose it is. */
async function loginWithPasskey() {
    passkeyError.value = null;
    passkeyBusy.value = true;

    try {
        const options = await (await fetch('/login/passkey', { headers: { Accept: 'application/json' } })).text();
        const credential = await signWithPasskey(options);

        router.post('/login/passkey', { credential }, { onFinish: () => (passkeyBusy.value = false) });
    } catch (error) {
        passkeyBusy.value = false;
        passkeyError.value = error?.name === 'NotAllowedError'
            ? 'Afgebroken, of er staat op dit apparaat geen passkey voor Lavoro.'
            : 'Je apparaat kon de passkey niet gebruiken. Log in met je e-mailadres en wachtwoord.';
    }
}

const features = [
    {
        icon: BoltIcon,
        color: 'text-lavoro-green',
        title: 'Snel en efficiënt',
        body: 'Minder administratie, meer resultaat.',
    },
    {
        icon: ShieldCheckIcon,
        color: 'text-lavoro-blue dark:text-blue-400',
        title: 'Betrouwbaar en veilig',
        body: 'Jouw data is bij ons in veilige handen.',
    },
    {
        icon: PresentationChartLineIcon,
        color: 'text-violet-500',
        title: 'Altijd inzicht',
        body: 'Real-time overzicht van al je processen.',
    },
];

const login = () => loginForm.post('/login');
</script>

<script>
import EmptyLayout from '@/Layouts/EmptyLayout.vue';
export default {
    layout: EmptyLayout,
};
</script>
