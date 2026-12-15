const CACHE_NAME = "lavoro-cache-12e76f16";
const urlsToCache = ["/manifest.json"]; // do NOT pre-cache "/"

/**
 * The page the app starts with when there is no internet: the app itself, with
 * nobody's data in it (OfflineController::shell). It then reads the werkbonnen
 * from this login's own storage on the phone.
 */
const SHELL_URL = "/offline-shell";

/**
 * Everything the build made (JavaScript, CSS, fonts), by the build's own list:
 * without it the shell above has no app to start. The files carry a hash in
 * their names and are the same for every customer, so they may be kept.
 */
async function precacheBuild(cache) {
    const response = await fetch("/build/manifest.json", { cache: "no-store" });
    if (!response.ok) return;

    const manifest = await response.json();
    const files = new Set();

    for (const chunk of Object.values(manifest)) {
        if (chunk.file) files.add("/build/" + chunk.file);
        (chunk.css ?? []).forEach((file) => files.add("/build/" + file));
        (chunk.assets ?? []).forEach((file) => files.add("/build/" + file));
    }

    await Promise.all([...files].map((file) => cache.add(file).catch(() => null)));
}

self.addEventListener("install", (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then(async (cache) => {
                await cache.addAll(urlsToCache);
                await cache.add(SHELL_URL).catch(() => null);
                await precacheBuild(cache).catch(() => null);
            })
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener("activate", (event) => {
    const cacheWhitelist = [CACHE_NAME];
    event.waitUntil(
        caches
            .keys()
            .then((cacheNames) =>
                Promise.all(
                    cacheNames.map((cacheName) => {
                        if (!cacheWhitelist.includes(cacheName)) {
                            return caches.delete(cacheName);
                        }
                    }),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

/**
 * Only what is the same for every customer may come out of this cache: the
 * app's own icons and images, the manifest, the build and the empty shell.
 * Everything else belongs to one customer, under an address another customer
 * uses too -- /files/companies/1/logo is a different logo in each of them. That
 * used to be cache-first as well, so whoever worked in two customers saw the
 * first one's logo, photos and search results in the second, and within one
 * customer a replaced logo or a new notification stayed out of sight until the
 * next deploy.
 */
const STATIC_FILES = ["/manifest.json", "/favicon.ico", "/favicon.svg", "/apple-touch-icon.png"];
const STATIC_FOLDERS = ["/icons/", "/img/", "/build/"];

const isStatic = (pathname) =>
    STATIC_FILES.includes(pathname) || STATIC_FOLDERS.some((folder) => pathname.startsWith(folder));

/**
 * A photo from the phone's own storage, for when the server cannot be reached.
 * Only from the storage of the login that used the app last (resources/js/Offline):
 * the day's photos were downloaded there, under that login's own key. Opening
 * the database never creates it: that is the app's job, with its tables. It is
 * opened at whatever version the app made, and closed again at once, so it never
 * holds up the app when that makes a new version.
 */
function photoFromPhone(url) {
    return new Promise((resolve) => {
        const request = indexedDB.open("lavoro-offline");

        request.onupgradeneeded = () => request.transaction.abort();
        request.onerror = () => resolve(null);
        request.onsuccess = () => {
            const db = request.result;
            const answer = (blob) => {
                db.close();
                resolve(blob);
            };

            try {
                const meta = db.transaction("meta").objectStore("meta").get("active_store");
                meta.onerror = () => answer(null);
                meta.onsuccess = () => {
                    const store = meta.result?.value;
                    if (!store) return answer(null);

                    const file = db.transaction("files").objectStore("files").get([store, url.pathname + url.search]);
                    file.onerror = () => answer(null);
                    file.onsuccess = () => answer(file.result?.blob ?? null);
                };
            } catch {
                answer(null);
            }
        };
    });
}

self.addEventListener("fetch", (event) => {
    if (event.request.method !== "GET") return;
    const url = new URL(event.request.url);
    if (url.origin !== self.location.origin) return;

    /**
     * Pages are never kept: a page is one customer's data, and the one shown
     * offline could belong to another customer or to whoever logged out. Without
     * a connection the empty shell comes instead, and the app finds the page in
     * the storage of whoever is logged in.
     */
    if (event.request.mode === "navigate") {
        event.respondWith(
            fetch(event.request).catch(async () => {
                const shell = await caches.match(SHELL_URL);

                return shell ?? new Response("Offline", { status: 503, headers: { "Content-Type": "text/plain" } });
            }),
        );
        return;
    }

    if (url.pathname.startsWith("/files/images/")) {
        event.respondWith(
            fetch(event.request).catch(async () => {
                const blob = await photoFromPhone(url);

                return blob ? new Response(blob) : Response.error();
            }),
        );
        return;
    }

    if (!isStatic(url.pathname)) return;

    event.respondWith(
        caches.match(event.request).then((response) => {
            if (response) return response;

            return fetch(event.request).then((networkResponse) => {
                if (networkResponse && networkResponse.ok && networkResponse.type === "basic") {
                    const responseToCache = networkResponse.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(event.request, responseToCache));
                }
                return networkResponse;
            });
        }),
    );
});

self.addEventListener('push', (event) => {
    if (!event.data) return;

    let payload;
    try {
        payload = event.data.json();
    } catch {
        payload = { notification: { title: 'Lavoro', body: event.data.text() } };
    }

    const title   = payload.notification?.title ?? 'Lavoro';
    const data    = payload.data ?? {};

    // One banner per record: a second message about the same storing
    // replaces the first instead of stacking up behind it. The server names
    // the tag.
    const tag = data.tag;

    const options = {
        body:  payload.notification?.body ?? '',
        icon:  '/icons/icon-192.png',
        badge: '/icons/badge-96.png',
        data,
        tag,

        /**
         * A replacement is still news: without this, a reminder that takes the
         * place of an earlier message about the same appointment arrives silently.
         */
        renotify: Boolean(tag),

        // Priority 3 is "hoog". Those stay on screen until they are dealt with;
        // the rest fade on their own like any other notification.
        requireInteraction: Number(data.priority) === 3,

        /**
         * Buttons the server put on it, such as the route and the customer's
         * number on a reminder. Only the label goes here; where each one leads
         * stays in data until it is pressed.
         */
        actions: (data.actions ?? []).map(({ action, title }) => ({ action, title })),
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const data = event.notification.data;

    /**
     * A button opens what it names in a window of its own, the route in Maps or
     * the number in the dialer, and leaves the app where it was.
     */
    const button = data?.actions?.find((candidate) => candidate.action === event.action);

    if (button) {
        event.waitUntil(openOutside(button.url, data.url));
        return;
    }

    // A notification brings its own destination, worked out by the server that
    // wrote it. The native app draws its own and never comes through here.
    const url = data?.url ?? '/';

    // Reuse the window that is already open rather than stacking up another one.
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

        for (const client of windows) {
            if (new URL(client.url).origin !== self.location.origin) continue;

            await client.focus();

            // navigate() rejects for a window this worker does not control, in
            // which case a new one is still better than a focused window sitting
            // on the wrong page.
            try {
                if ('navigate' in client) {
                    await client.navigate(url);
                }

                return;
            } catch (error) {
                console.error('notification navigate failed:', error);
                break;
            }
        }

        await self.clients.openWindow(url);
    })());
});

/**
 * Only the two kinds of address a button is meant to have. The route opens Maps
 * directly. A browser hands tel: from a notification to the dialer unreliably, so
 * calling goes through a page of our own with one big button that does. Anything
 * else lands where tapping the banner would have taken the person.
 */
async function openOutside(url, fallback) {
    const target = url.startsWith('https://')
        ? url
        : url.startsWith('tel:')
            ? '/dial?number=' + encodeURIComponent(url.slice('tel:'.length))
            : (fallback ?? '/');

    try {
        await self.clients.openWindow(target);
    } catch (error) {
        console.error('notification action failed:', error);
    }
}
