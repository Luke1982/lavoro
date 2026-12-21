import { router } from '@inertiajs/vue3';
import { Capacitor } from '@capacitor/core';

const inTheApp = Capacitor.isNativePlatform();

/**
 * A page that opens on top of the one it came from: a window of its own in a
 * browser, beside the page that opened it. The phone app has one window, so
 * there it becomes the next page, and closing it goes back to the page it
 * came from without loading that again.
 */
export function openWindow(address, name) {
    if (inTheApp) {
        router.visit(address);
    } else {
        window.open(address, name, 'width=1200,height=800');
    }
}

/**
 * Whether this page was opened on top and can be closed: a browser closes only
 * windows a page opened itself, and in the app every page can go back.
 */
export function canCloseWindow() {
    return inTheApp || window.opener !== null;
}

/**
 * Back to the page this one was opened from. In the app, opened straight from
 * a link there is nothing to go back to, and it goes to the start page.
 */
export function closeWindow() {
    if (!inTheApp) {
        window.close();
    } else if (window.history.length > 1) {
        window.history.back();
    } else {
        window.location.assign('/');
    }
}
