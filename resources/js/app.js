import { createApp, h } from "vue";
import { createInertiaApp, router } from "@inertiajs/vue3";
import MainLayout from "@/Layouts/MainLayout.vue";
import FloatingVue, { createTooltip, destroyTooltip } from "floating-vue";
import { autoAnimatePlugin } from "@formkit/auto-animate/vue";
import ContextMenu from "@imengyu/vue3-context-menu";
import "floating-vue/dist/style.css";
import "@imengyu/vue3-context-menu/lib/vue3-context-menu.css";
import axios from "axios";
import { refreshRestoredPages } from "@/Utilities/refreshRestoredPages";
import { installHistoryGuard } from "@/Utilities/historyGuard";
import { afterFirstPage, startOffline } from "@/Offline/index.js";

/**
 * Een verlopen sessie: de server weigert een opslag met 419, omdat het
 * CSRF-token bij de oude sessie hoort. Met "Onthoud mij" ben je bij die
 * weigering al opnieuw aangemeld, dus met een vers token lukt hetzelfde verzoek
 * wel. Eén keer opnieuw; lukt dat ook niet, dan krijgt het scherm de fout.
 */
axios.interceptors.response.use(undefined, async (error) => {
    const config = error.config;

    if (error.response?.status !== 419 || !config || config.retriedAfterExpiredSession) {
        return Promise.reject(error);
    }

    config.retriedAfterExpiredSession = true;
    await axios.get("/sanctum/csrf-cookie");

    return axios(config);
});

/**
 * De titel ("Lavoro - <onderdeel> - <klant>") maakt de server, in
 * App\Support\PageTitle, en stuurt hem met elke pagina mee.
 *
 * Inertia gooit bij het opstarten de titel uit de server weg en vraagt de
 * title-callback om een nieuwe; zonder <Head> op de pagina krijgt die een
 * lege string. Gaf de callback die gewoon terug, dan stond er na elke volledige
 * paginalading niets in het tabblad.
 */
let currentTitle = document.title;

const applyTitle = (page) => {
    currentTitle = page?.props?.title ?? currentTitle;
    document.title = currentTitle;
};

/**
 * Het eerste v-tooltip met tekst start in floating-vue een eigen Vue-app, en
 * die mount() voert meteen alles uit wat in de app wachtte tot na het tekenen.
 * Gebeurt dat midden in het opbouwen van een pagina, dan draait dat werk terwijl
 * de lay-out nog niet in het document staat: de knop die de planner met
 * <Teleport defer> in de blauwe balk zet vond zijn plek niet, en elke volgende
 * update en het weggaan naar een werkbon liepen daarop vast. Dus start die app
 * hier, voordat er iets getekend wordt.
 */
function startTooltipApp() {
    const anchor = document.createElement("span");
    createTooltip(anchor, "-", {});
    destroyTooltip(anchor);
}

installHistoryGuard();
startTooltipApp();
startOffline();

createInertiaApp({
    title: (title) => title || currentTitle,
    resolve: async (name) => {
        const pages = import.meta.glob("./Pages/**/*.vue", { eager: true });
        const page = await pages[`./Pages/${name}.vue`];
        page.default.layout = page.default.layout || MainLayout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        applyTitle(props.initialPage);
        router.on("navigate", (event) => applyTitle(event.detail.page));
        refreshRestoredPages();

        createApp({
            render: () => h(App, props),
        })
            .use(plugin)
            .use(FloatingVue)
            .use(autoAnimatePlugin)
            .use(ContextMenu)
            .mount(el);

        afterFirstPage();
    },
});
