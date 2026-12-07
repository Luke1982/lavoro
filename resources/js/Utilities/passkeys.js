/**
 * The browser's passkey calls take and give binary data; the server sends and
 * expects it as base64url text. These translate between the two, so the page
 * only passes the server's options in and posts the result back.
 */

function toBuffer(value) {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((value.length + 3) % 4)

    return Uint8Array.from(atob(base64), (char) => char.charCodeAt(0)).buffer
}

function toText(buffer) {
    return btoa(String.fromCharCode(...new Uint8Array(buffer)))
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/, '')
}

function withBufferIds(descriptors) {
    return (descriptors || []).map((descriptor) => ({ ...descriptor, id: toBuffer(descriptor.id) }))
}

export function passkeysSupported() {
    return typeof window !== 'undefined' && !!window.PublicKeyCredential && !!navigator.credentials
}

/** Makes a new passkey on this device; returns what the server stores, as JSON. */
export async function createPasskey(options_json) {
    const options = JSON.parse(options_json)

    const credential = await navigator.credentials.create({
        publicKey: {
            ...options,
            challenge: toBuffer(options.challenge),
            user: { ...options.user, id: toBuffer(options.user.id) },
            excludeCredentials: withBufferIds(options.excludeCredentials),
        },
    })

    return JSON.stringify({
        id: credential.id,
        rawId: toText(credential.rawId),
        type: credential.type,
        response: {
            clientDataJSON: toText(credential.response.clientDataJSON),
            attestationObject: toText(credential.response.attestationObject),
            transports: credential.response.getTransports?.() ?? [],
        },
    })
}

/** Signs the server's challenge with a passkey on this device, after the fingerprint or PIN. */
export async function signWithPasskey(options_json) {
    const options = JSON.parse(options_json)

    const credential = await navigator.credentials.get({
        publicKey: {
            ...options,
            challenge: toBuffer(options.challenge),
            allowCredentials: withBufferIds(options.allowCredentials),
        },
    })

    return JSON.stringify({
        id: credential.id,
        rawId: toText(credential.rawId),
        type: credential.type,
        response: {
            clientDataJSON: toText(credential.response.clientDataJSON),
            authenticatorData: toText(credential.response.authenticatorData),
            signature: toText(credential.response.signature),
            userHandle: credential.response.userHandle ? toText(credential.response.userHandle) : null,
        },
    })
}
