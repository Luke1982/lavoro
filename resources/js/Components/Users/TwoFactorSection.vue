<template>
    <section class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-800 shadow-sm">
        <div class="px-6 py-5 border-b border-gray-200 dark:border-slate-800">
            <h2 class="text-sm font-medium text-gray-900 dark:text-slate-100">Inloggen in twee stappen</h2>
            <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">{{ explanation }}</p>
        </div>

        <div class="p-6 space-y-6">
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-slate-300 mb-1">Manieren</label>
                <div v-if="twoFactor.canChoose"
                    class="rounded-md ring-1 ring-inset ring-gray-300 dark:ring-slate-600 overflow-hidden bg-white dark:bg-slate-800">
                    <label v-for="option in twoFactor.options" :key="option.id"
                        class="flex items-center gap-3 px-3 py-2 cursor-pointer border-b border-gray-200 dark:border-slate-700 last:border-b-0 transition-colors"
                        :class="chosen.includes(option.id) ? 'bg-blue-50 dark:bg-slate-700/50' : ''">
                        <input v-model="chosen" type="checkbox" :value="option.id" :disabled="busy"
                            class="rounded text-indigo-600 dark:text-indigo-400 focus:ring-indigo-600" @change="save" />
                        <span class="text-sm text-gray-900 dark:text-white">{{ option.name }}</span>
                    </label>
                </div>
                <p v-else class="text-sm text-gray-900 dark:text-white">{{ methodLabels }}</p>
                <p v-if="methodError" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ methodError }}</p>
                <p v-else-if="twoFactor.canChoose" class="text-xs text-gray-500 dark:text-slate-400 mt-1">{{ methodHint }}</p>
            </div>

            <div v-if="has('authenticator')" class="flex items-center justify-between gap-4">
                <p class="text-sm text-gray-700 dark:text-slate-300">
                    <template v-if="twoFactor.authenticatorLinked">Gekoppeld sinds {{ nlDateMedium(twoFactor.linkedAt) }}.</template>
                    <template v-else>Nog niet gekoppeld; dat gebeurt bij het inloggen, na een code per e-mail.</template>
                </p>
                <button v-if="twoFactor.authenticatorLinked" type="button" :disabled="busy" @click="resetLink"
                    class="shrink-0 text-xs font-medium text-red-600 dark:text-red-400 hover:text-red-700 disabled:opacity-50">
                    Koppeling wissen</button>
            </div>

            <div v-if="has('passkey')">
                <label class="block text-xs font-medium text-gray-700 dark:text-slate-300 mb-1">Passkeys</label>
                <p v-if="!twoFactor.passkeys.length" class="text-sm text-gray-700 dark:text-slate-300">
                    Nog geen passkey; die wordt ingesteld bij het inloggen, na een code per e-mail.</p>
                <ul v-else role="list" class="divide-y divide-gray-100 dark:divide-slate-800">
                    <TransitionGroup enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0"
                        leave-active-class="transition duration-150 ease-in" leave-to-class="opacity-0">
                        <li v-for="passkey in twoFactor.passkeys" :key="passkey.id" class="flex items-center justify-between gap-4 py-2">
                            <div class="min-w-0">
                                <p class="text-sm text-gray-900 dark:text-white truncate">{{ passkey.name }}</p>
                                <p class="text-xs text-gray-500 dark:text-slate-400">Toegevoegd {{ nlDateMedium(passkey.created_at) }}<template
                                        v-if="passkey.last_used_at"> · laatst gebruikt {{ nlDateMedium(passkey.last_used_at) }}</template></p>
                            </div>
                            <button type="button" :disabled="busy" title="Passkey verwijderen" @click="removePasskey(passkey)"
                                class="shrink-0 text-gray-400 hover:text-red-600 dark:hover:text-red-400 disabled:opacity-50">
                                <TrashIcon class="h-4 w-4" />
                            </button>
                        </li>
                    </TransitionGroup>
                </ul>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="block text-xs font-medium text-gray-700 dark:text-slate-300">Onthouden apparaten</label>
                    <button v-if="twoFactor.devices.length" type="button" :disabled="busy" @click="forgetDevices"
                        class="text-xs font-medium text-red-600 dark:text-red-400 hover:text-red-700 disabled:opacity-50">
                        Alles vergeten</button>
                </div>
                <p v-if="!twoFactor.devices.length" class="text-sm text-gray-500 dark:text-slate-400">{{ noDevices }}</p>
                <ul v-else role="list" class="divide-y divide-gray-100 dark:divide-slate-800">
                    <TransitionGroup enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0"
                        leave-active-class="transition duration-150 ease-in" leave-to-class="opacity-0">
                        <li v-for="device in twoFactor.devices" :key="device.id" class="flex items-center justify-between gap-4 py-2">
                            <div class="min-w-0">
                                <p class="text-sm text-gray-900 dark:text-white truncate">{{ device.name }}</p>
                                <p class="text-xs text-gray-500 dark:text-slate-400">Laatst gebruikt {{ nlDateMedium(device.last_used_at) }}
                                    · tot {{ nlDateMedium(device.expires_at) }}</p>
                            </div>
                            <button type="button" :disabled="busy" title="Apparaat vergeten" @click="forgetDevice(device)"
                                class="shrink-0 text-gray-400 hover:text-red-600 dark:hover:text-red-400 disabled:opacity-50">
                                <TrashIcon class="h-4 w-4" />
                            </button>
                        </li>
                    </TransitionGroup>
                </ul>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import { TrashIcon } from '@heroicons/vue/24/outline'
import { nlDateMedium } from '@/Utilities/Utilities'

const props = defineProps({
    user: { type: Object, required: true },
    twoFactor: { type: Object, required: true },
})

const busy = ref(false)
const errors = ref({})
const chosen = ref([...props.twoFactor.methods])

watch(() => props.twoFactor.methods, (methods) => (chosen.value = [...methods]))

const isOff = computed(() => !props.twoFactor.methods.length)

const has = (method) => props.twoFactor.methods.includes(method)

const explanation = computed(() => (isOff.value
    ? `Alleen het wachtwoord; een apparaat blijft ${props.twoFactor.trustDays} dagen ingelogd.`
    : `Na het wachtwoord volgt een tweede stap. Een apparaat kan die ${props.twoFactor.trustDays} dagen overslaan als het is onthouden.`))

const methodHint = computed(() => (isOff.value
    ? 'Niets aangevinkt: inloggen met alleen het wachtwoord.'
    : props.twoFactor.methods.length > 1 ? 'Bij het inloggen kiest de gebruiker er één.' : ''))

const methodLabels = computed(() => (isOff.value
    ? 'Uit: alleen het wachtwoord'
    : props.twoFactor.options.filter((option) => has(option.id)).map((option) => option.name).join(', ')))

const methodError = computed(() => Object.entries(errors.value).find(([key]) => key.startsWith('methods'))?.[1])

const noDevices = computed(() => (isOff.value ? 'Geen.' : 'Geen; elk apparaat vraagt om de tweede stap.'))

function send(method, url, data = {}) {
    busy.value = true
    router.visit(url, {
        method,
        data,
        preserveScroll: true,
        preserveState: true,
        onError: (response) => {
            errors.value = response
            chosen.value = [...props.twoFactor.methods]
        },
        onSuccess: () => (errors.value = {}),
        onFinish: () => (busy.value = false),
    })
}

function save() {
    send('put', `/users/${props.user.id}/two-factor`, { methods: chosen.value })
}

function resetLink() {
    send('delete', `/users/${props.user.id}/two-factor`)
}

function removePasskey(passkey) {
    send('delete', `/users/${props.user.id}/passkeys/${passkey.id}`)
}

function forgetDevices() {
    send('delete', `/users/${props.user.id}/trusted-devices`)
}

function forgetDevice(device) {
    send('delete', `/users/${props.user.id}/trusted-devices/${device.id}`)
}
</script>
