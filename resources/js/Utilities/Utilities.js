import dayjs from '@/Utilities/dayjs';
import { imageFileUrl } from '@/Utilities/imageFiles.js';

export const nlDate = (date) => dayjs(date).format("DD-MM-YYYY");

/** The days of the week as the server numbers them, Monday first (ISO 8601). */
export const WEEKDAYS = [
    { value: 1, label: 'Ma' },
    { value: 2, label: 'Di' },
    { value: 3, label: 'Wo' },
    { value: 4, label: 'Do' },
    { value: 5, label: 'Vr' },
    { value: 6, label: 'Za' },
    { value: 7, label: 'Zo' },
];

/** "19 nov 2026": a date in a heading, where 19-11-2026 reads like a code. */
export const nlDateMedium = (date) => (date ? dayjs(date).format("D MMM YYYY") : "");

/**
 * "4 – 10 mei 2026", "28 april – 4 mei 2026" or "29 december 2026 – 4 januari 2027":
 * the month and year are said once when both days share them.
 */
export const nlDateRange = (first, last) => {
    const from = dayjs(first);
    const until = dayjs(last);
    const end = until.format("D MMMM YYYY");

    if (!from.isSame(until, "year")) return `${from.format("D MMMM YYYY")} – ${end}`;
    if (!from.isSame(until, "month")) return `${from.format("D MMMM")} – ${end}`;

    return `${from.format("D")} – ${end}`;
};

/** Days between today and this date, negative when it has passed; counted in calendar days. */
export const daysFromToday = (date) => dayjs(date).startOf("day").diff(dayjs().startOf("day"), "day");

export const nlDateOrEmpty = (date) => {
    if (!date || date === "0000-00-00") return "";
    const parsed = dayjs(date);
    if (!parsed.isValid() || parsed.year() < 1900) return "";
    return parsed.format("DD-MM-YYYY");
};

/** Parse a "YYYY-MM-DD" (or ISO) string into a local-midnight Date. */
export const parseYmd = (str) =>
    dayjs(String(str).slice(0, 10), "YYYY-MM-DD").toDate();

export const formatLocalDateAsISO = (date) => dayjs(date).format("YYYY-MM-DD");

export const formatUtcDatetime = (date) =>
    dayjs(date).utc().format("YYYY-MM-DD HH:mm:ss");

export const localToUtcDatetime = (dateStr, timeStr) =>
    dayjs(`${dateStr}T${timeStr}`).utc().format("YYYY-MM-DD HH:mm:ss");

export const nlTime = (date) => dayjs(date).format("HH:mm");

/** "12-05-2026 11:30", or nothing for no moment. */
export const nlDateTime = (date) => (date ? `${nlDate(date)} ${nlTime(date)}` : "");

/**
 * "Vandaag 07:45", "Gisteren 16:15" or "12-05-2026 11:30" — the time stays put,
 * only the date turns into a word for the two days that have one.
 */
export const nlRelativeDateTime = (date) => {
    if (!date) return "";
    const moment = dayjs(date);
    if (!moment.isValid()) return "";
    const today = dayjs().startOf("day");
    if (moment.isSame(today, "day")) return `Vandaag ${moment.format("HH:mm")}`;
    if (moment.isSame(today.subtract(1, "day"), "day")) return `Gisteren ${moment.format("HH:mm")}`;
    return moment.format("DD-MM-YYYY HH:mm");
};

export const mapsLinkFromAddress = (address) =>
    `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`;

/**
 * Why an address is the one shown: the rung of the location escalation it came
 * from, as the server reports it next to the address.
 */
const LOCATION_SOURCE_LABELS = {
    event_location: "Locatie van de afspraak",
    event_text: "Adres ingevuld bij de afspraak",
    location: "Locatie van de werkbon",
    execution_location: "Uitvoeringslocatie van de werkbon",
    project: "Locatie van het project",
    customer: "Adres van de klant",
};

export const locationSourceLabel = (source) => LOCATION_SOURCE_LABELS[source] ?? "";

/** "Onderhoud: jaarlijkse beurt" — the appointment's type, with its own name after it when it has one. */
export const eventTitle = (event) =>
    (event.event_type?.name || "Afspraak") + (event.name ? ": " + event.name : "");

/** A number as people type it ("06 - 12 34 56 78") made dialable: only its digits and plus sign remain. */
export const phoneLink = (number) => "tel:" + String(number).replace(/[^\d+]/g, "");

export const mapsLinkFromCustomer = (customer) =>
    mapsLinkFromAddress(
        customer.address + " " + customer.postal_code + " " + customer.city,
    );

import { usePage } from "@inertiajs/vue3";

export const hasPermission = (permission) => {
    const page = usePage();
    const auth = page?.props?.auth || {};
    if (auth.isAdmin) {
        return true;
    }
    const perms = new Set(auth.permissions || []);
    return perms.has(permission);
};

/**
 * Whether this customer subscribes to a module, such as "quotes". A button for
 * a module the customer does not have leads to a page the server turns away.
 */
/** De plaats uit het abonnement die een soort gebruiker bezet, zoals in een zin: "buitendienstplaats". */
export const seatPlace = (seat_type) => ({ field: 'buitendienstplaats', office: 'binnendienstplaats' })[seat_type] ?? ''

export const hasModule = (module) => (usePage()?.props?.tenant?.modules ?? []).includes(module);

/** Whether "Offerte maken" belongs on this screen: the customer has quotes, and this person may make them. */
export const canMakeQuotes = () => hasModule('quotes') && hasPermission('quote.create');

export const hasAnyPermission = (permissions) => {
    const page = usePage();
    const auth = page?.props?.auth || {};
    if (auth.isAdmin) {
        return true;
    }
    const perms = new Set(auth.permissions || []);
    if (Array.isArray(permissions)) {
        return permissions.some((p) => perms.has(p));
    }
    return perms.has(permissions);
};

/** Creating a contract means entering its price, so it takes both rights, as the server's policy does. */
export const canCreateMaintenanceContract = () =>
    hasPermission("maintenancecontract.create") && hasPermission("maintenancecontract.see_financials");

export const serviceOrderSentState = (order) => {
    if (!order) return "none";
    const a = !!order.sent_to_administration;
    const c = !!order.sent_to_customer;
    if (a && c) return "both";
    if (a && !c) return "administration";
    if (!a && c) return "customer";
    return "none";
};

/**
 * A task on a werkbon may override its template, so the title that counts is its own where
 * it has one and the template's otherwise. Four screens show the same task; they had better
 * call it the same thing.
 *
 * Note the `||`: an emptied title falls back to the template. Editing forms deliberately use
 * `??` instead, so clearing a field there does not silently re-inherit what was just removed.
 */
export const taskInstanceTitle = (instance) =>
    instance?.title || instance?.service_order_task?.title || "(geen titel)";

export const taskInstanceDescription = (instance) =>
    instance?.description || instance?.service_order_task?.description || "";

export const serviceOrderPillText = (order) => {
    switch (serviceOrderSentState(order)) {
        case "both":
            return "Verzonden klant & administratie";
        case "administration":
            return "Verzonden administratie";
        case "customer":
            return "Verzonden klant";
        default:
            return "Niet verzonden";
    }
};

export const serviceOrderPillColorClasses = (order) => {
    switch (serviceOrderSentState(order)) {
        case "both":
        case "administration":
            return "bg-green-100 text-green-700 border-green-300 dark:bg-green-900/30 dark:text-green-300 dark:border-green-700/50";
        case "customer":
            return "bg-blue-100 text-blue-700 border-blue-300 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-700/50";
        default:
            return "bg-gray-100 text-gray-600 border-gray-300 dark:bg-slate-700/40 dark:text-slate-300 dark:border-slate-600";
    }
};

export const ticketStatusColor = (status) => {
    const s = (status || "").toLowerCase();
    if (s === "open") return "red";
    if (s === "in behandeling") return "orange";
    if (s === "gesloten") return "green";
    return "gray";
};

export const ticketPriorityColor = (priority) => {
    const p = (priority || "").toLowerCase();
    if (p === "hoog") return "red";
    if (p === "normaal") return "yellow";
    if (p === "laag") return "green";
    return "gray";
};

export const ticketStatusDotClasses = (status) => {
    switch (ticketStatusColor(status)) {
        case "red": return "bg-red-500";
        case "orange": return "bg-amber-500";
        case "green": return "bg-green-500";
        default: return "bg-gray-400";
    }
};

export const ticketStatusClasses = (status) => {
    const s = (status || "").toLowerCase();
    if (s === "open") return "bg-red-50 text-red-700 ring-red-200 dark:bg-red-900/30 dark:text-red-300 dark:ring-red-700/50";
    if (s === "in behandeling") return "bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-700/50";
    if (s === "wacht op terugkoppeling klant") return "bg-purple-50 text-purple-700 ring-purple-200 dark:bg-purple-900/30 dark:text-purple-300 dark:ring-purple-700/50";
    if (s === "gesloten") return "bg-green-50 text-green-700 ring-green-200 dark:bg-green-900/30 dark:text-green-300 dark:ring-green-700/50";
    return "bg-gray-50 text-gray-700 ring-gray-200 dark:bg-slate-800/60 dark:text-slate-200 dark:ring-slate-600/60";
};

export const ticketPriorityClasses = (priority) => {
    if (!priority) return "bg-gray-100 text-gray-700 ring-gray-300 dark:bg-slate-800/60 dark:text-slate-200 dark:ring-slate-600/60";
    const p = priority.toLowerCase();
    if (p === "hoog") return "bg-red-100 text-red-700 ring-red-300 dark:bg-red-900/30 dark:text-red-300 dark:ring-red-700/50";
    if (p === "normaal") return "bg-yellow-100 text-yellow-700 ring-yellow-300 dark:bg-amber-900/30 dark:text-amber-300 dark:ring-amber-700/50";
    if (p === "laag") return "bg-green-100 text-green-700 ring-green-300 dark:bg-green-900/30 dark:text-green-300 dark:ring-green-700/50";
    return "bg-gray-100 text-gray-700 ring-gray-300 dark:bg-slate-800/60 dark:text-slate-200 dark:ring-slate-600/60";
};

export const initials = (name = "") => {
    const parts = String(name).trim().split(/\s+/).filter(Boolean);
    return (
        parts
            .slice(0, 2)
            .map((p) => p[0])
            .join("")
            .toUpperCase() || "US"
    );
};

export const roleInitials = (name = "") =>
    String(name)
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .map((word) => word[0])
        .join("")
        .slice(0, 3)
        .toUpperCase();

export const eventStatusBadgeClass = (status) => {
    const base = "inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-medium";
    switch (status) {
        case "Gepland":
            return base + " bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-800";
        case "Gaande":
            return base + " bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800";
        case "Afgerond":
            return base + " bg-green-50 text-green-700 border-green-200 dark:bg-green-900/30 dark:text-green-300 dark:border-green-800";
        case "Geannuleerd":
            return base + " bg-red-50 text-red-700 border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800";
        default:
            return base + " bg-gray-100 text-gray-600 border-gray-200 dark:bg-slate-700 dark:text-slate-300 dark:border-slate-600";
    }
};

/** How a project is named wherever it is picked or linked: its number, then its title. */
export const projectLabel = (project) => [project?.number, project?.title].filter(Boolean).join(' ')

export const projectStatusClass = (status) => {
    const map = {
        "Niet gestart": "text-gray-500 dark:text-slate-400",
        Gestart: "text-blue-600 dark:text-blue-400",
        Afgerond: "text-green-600 dark:text-green-400",
        Geannuleerd: "text-red-600 dark:text-red-400",
    };
    return map[status] || "";
};

export const quoteStatusClass = (status) => {
    const map = {
        Concept: "text-gray-500 dark:text-slate-400",
        Verzonden: "text-blue-600 dark:text-blue-400",
        "Wijziging gevraagd": "text-amber-700 dark:text-amber-400",
        Geaccepteerd: "text-green-600 dark:text-green-400",
        Afgewezen: "text-red-600 dark:text-red-400",
        Vervallen: "text-amber-600 dark:text-amber-400",
    };
    return map[status] || "";
};

/** De status van een offerte als pilletje: achtergrond en tekst in dezelfde kleur. */
export const quoteStatusPillClass = (status) => {
    const map = {
        Concept: "bg-gray-100 text-gray-700 dark:bg-slate-800 dark:text-slate-300",
        Verzonden: "bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300",
        "Wijziging gevraagd": "bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300",
        Geaccepteerd: "bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300",
        Afgewezen: "bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300",
        Vervallen: "bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300",
    };
    return map[status] || map.Concept;
};

// Single source of truth for maintenance-contract status presentation.
// `label`, `badge` (BadgeComponent color) and `color` (svg/dot hex) all derive
// from here. The raw tailwind classes below stay literal because the JIT
// compiler can't build class names from runtime data.
export const maintenanceContractStatusMeta = {
    actief: { label: "Actief", badge: "green", color: "#22c55e" },
    toekomstig: { label: "Toekomstig", badge: "blue", color: "#3b82f6" },
    verlopen: { label: "Verlopen", badge: "orange", color: "#f97316" },
    geannuleerd: { label: "Geannuleerd", badge: "gray", color: "#94a3b8" },
};

export const maintenanceContractStatusText = (status) =>
    maintenanceContractStatusMeta[status]?.label ?? status ?? "";

export const maintenanceContractStatusColor = (status) =>
    maintenanceContractStatusMeta[status]?.color ?? "#94a3b8";

// Maps to BadgeComponent's `color` prop (a fixed palette of named colors).
export const maintenanceContractStatusBadgeColor = (status) =>
    maintenanceContractStatusMeta[status]?.badge ?? "gray";

export const maintenanceContractStatusClasses = (status) => {
    switch (status) {
        case "actief":
            return "bg-green-100 text-green-700 border-green-300 dark:bg-green-900/30 dark:text-green-300 dark:border-green-700/50";
        case "toekomstig":
            return "bg-blue-100 text-blue-700 border-blue-300 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-700/50";
        case "verlopen":
            return "bg-orange-100 text-orange-700 border-orange-300 dark:bg-orange-900/30 dark:text-orange-300 dark:border-orange-700/50";
        case "geannuleerd":
            return "bg-gray-100 text-gray-600 border-gray-300 dark:bg-slate-700/40 dark:text-slate-300 dark:border-slate-600";
        default:
            return "bg-gray-100 text-gray-600 border-gray-300 dark:bg-slate-700/40 dark:text-slate-300 dark:border-slate-600";
    }
};

/** The interval that means nothing on its own; its day count carries the meaning. */
export const CUSTOM_CONTRACT_INTERVAL = "Aangepast (dagen)";

/** An interval as it is spoken: "elke 45 dagen" rather than "Aangepast (dagen)". */
export const contractIntervalLabel = (interval, days) =>
    interval === CUSTOM_CONTRACT_INTERVAL && days ? `elke ${days} dagen` : (interval ?? "");

/**
 * What an empty genereerinterval falls back to, which is a different frequency
 * depending on where this contract keeps it.
 */
export const contractAutoGenerateFollowsLabel = (managePerAsset) =>
    managePerAsset ? "Volgt de frequentie per machine" : "Volgt de servicefrequentie";

/**
 * The tokens a contract template's title may hold: what they are called, how they
 * read in the hint under the field, and what they are filled with. All three in
 * one place, so a new token is one entry and never half an implementation.
 */
const _contractTitlePlaceholders = [
    {
        token: "{klant}",
        description: "de naam van de klant",
        fill: ({ customerName }) => customerName,
    },
    {
        token: "{jaar}",
        description: "het jaar van de startdatum",
        fill: ({ startDate }) => {
            const start = startDate ? dayjs(startDate) : null;

            return start?.isValid() ? String(start.year()) : "";
        },
    },
];

const _placeholderList = _contractTitlePlaceholders
    .map((p) => `${p.token} voor ${p.description}`)
    .join(" en ");

/** The one wording of that list, for every field that accepts the tokens. */
export const contractTitlePlaceholderHint =
    `Gebruik ${_placeholderList}. Die worden ingevuld zodra het sjabloon gebruikt wordt.`;

/**
 * Fills a template title with the contract it is being applied to. A token whose
 * value isn't known yet is left standing, so it still fills in once the customer
 * is picked; anything that isn't a known token is left alone, which keeps a typo
 * visible instead of silently eating it.
 */
export const fillContractTitlePlaceholders = (title, context = {}) =>
    _contractTitlePlaceholders.reduce((filled, { token, fill }) => {
        const value = fill(context);

        return value ? filled.split(token).join(value) : filled;
    }, title ?? "");

export const formatProductSalePeriod = (startDate, endDate) => {
    const start = nlDateOrEmpty(startDate);
    const end = nlDateOrEmpty(endDate);

    if (!start && !end) return "";
    if (start && !end) {
        return `van ${start} tot nu`;
    }
    if (!start && end) {
        return `tot ${end}`;
    }
    return `Verkocht tussen ${start} en ${end}`;
};

/**
 * Today where the user is, not in UTC: just after midnight Dutch time
 * toISOString() still reads yesterday, which would date a record a day out.
 */
export const todayIso = () => dayjs().format("YYYY-MM-DD");

/** "Maandag": the weekday on its own, so it opens a sentence or a heading. */
export const nlDayName = (date) => {
    const name = dayjs(date).format("dddd");

    return name.charAt(0).toUpperCase() + name.slice(1);
};

export const formatWbNumber = (serviceOrderId) => `WB-${String(serviceOrderId).padStart(4, "0")}`;

const _currencyFormatter = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' });
export const nlCurrency = (value) => _currencyFormatter.format(Number(value) || 0);

const _oneDecimal = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 1 });
export const nlDecimal = (value) => _oneDecimal.format(Number(value) || 0);

/** A quantity as the server keeps it: at most two decimals, no trailing zeros (2, 2,5, 0,33). */
const _quantity = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 2 });
export const nlQuantity = (value) => _quantity.format(Number(value) || 0);

/**
 * Byte count as "245 KB" / "1,2 MB". Whole units below a megabyte, because a
 * tenth of a kilobyte tells nobody anything.
 */
export const formatFileSize = (bytes) => {
    const value = Number(bytes);

    if (!Number.isFinite(value) || value <= 0) return "";
    if (value < 1024) return `${Math.round(value)} B`;
    if (value < 1024 * 1024) return `${Math.round(value / 1024)} KB`;
    if (value < 1024 * 1024 * 1024) return `${_oneDecimal.format(value / (1024 * 1024))} MB`;

    return `${_oneDecimal.format(value / (1024 * 1024 * 1024))} GB`;
};

// Mirrors App\Models\DocumentCategory::COLORS. The classes below stay literal
// because the Tailwind JIT compiler can't build class names from runtime data.
export const documentCategoryColors = ["blue", "green", "amber", "red", "purple", "gray"];

const _documentCategoryThemes = {
    blue: {
        pill: "bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-900/20 dark:text-blue-300 dark:ring-blue-500/30",
        swatch: "bg-blue-500",
    },
    green: {
        pill: "bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-900/20 dark:text-green-300 dark:ring-green-500/30",
        swatch: "bg-green-500",
    },
    amber: {
        pill: "bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-900/20 dark:text-amber-300 dark:ring-amber-500/30",
        swatch: "bg-amber-500",
    },
    red: {
        pill: "bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-900/20 dark:text-red-300 dark:ring-red-500/30",
        swatch: "bg-red-500",
    },
    purple: {
        pill: "bg-purple-50 text-purple-700 ring-purple-600/20 dark:bg-purple-900/20 dark:text-purple-300 dark:ring-purple-500/30",
        swatch: "bg-purple-500",
    },
    gray: {
        pill: "bg-gray-50 text-gray-700 ring-gray-600/20 dark:bg-slate-800/60 dark:text-slate-300 dark:ring-slate-500/30",
        swatch: "bg-gray-400",
    },
};

export const documentCategoryPillClasses = (color) =>
    (_documentCategoryThemes[color] ?? _documentCategoryThemes.gray).pill;

export const documentCategorySwatchClasses = (color) =>
    (_documentCategoryThemes[color] ?? _documentCategoryThemes.gray).swatch;

const _documentFileThemes = {
    pdf: "bg-red-50 text-red-600 ring-red-600/20 dark:bg-red-900/20 dark:text-red-300 dark:ring-red-500/30",
    word: "bg-blue-50 text-blue-600 ring-blue-600/20 dark:bg-blue-900/20 dark:text-blue-300 dark:ring-blue-500/30",
    sheet: "bg-green-50 text-green-600 ring-green-600/20 dark:bg-green-900/20 dark:text-green-300 dark:ring-green-500/30",
    slides: "bg-orange-50 text-orange-600 ring-orange-600/20 dark:bg-orange-900/20 dark:text-orange-300 dark:ring-orange-500/30",
    image: "bg-purple-50 text-purple-600 ring-purple-600/20 dark:bg-purple-900/20 dark:text-purple-300 dark:ring-purple-500/30",
    other: "bg-gray-50 text-gray-500 ring-gray-600/20 dark:bg-slate-800/60 dark:text-slate-300 dark:ring-slate-500/30",
};

const _documentFileFamilies = {
    pdf: "pdf",
    doc: "word", docx: "word", odt: "word", odf: "word", rtf: "word",
    xls: "sheet", xlsx: "sheet", csv: "sheet", ods: "sheet",
    ppt: "slides", pptx: "slides", odp: "slides",
    jpg: "image", jpeg: "image", png: "image", gif: "image", webp: "image", heic: "image",
};

export const documentExtension = (filename) => {
    const match = /\.([a-z0-9]+)$/i.exec(String(filename || ""));

    return match ? match[1].toLowerCase() : "";
};

/** Badge label + colour for a filename's type, e.g. "invoice.xlsx" -> XLSX in green. */
export const documentFileBadge = (filename) => {
    const extension = documentExtension(filename);
    const family = _documentFileFamilies[extension] ?? "other";

    return {
        label: (extension || "?").toUpperCase().slice(0, 4),
        classes: _documentFileThemes[family],
    };
};

export const nextServiceIso = (product, fallbackDays = 365) => {
    const days =
        product?.typical_certificate_days ??
        product?.product_type_typical_certificate_days ??
        fallbackDays;
    return dayjs().add(days, "day").format("YYYY-MM-DD");
};

/**
 * Reduces both sides of a comparison to letters and digits: accents off, every
 * space, dash, comma and slash gone. What people type is what they would write,
 * and what is stored is what someone once typed -- a location called
 * 'Rustenburg 24  - Wageningen' (two spaces) could not be found by typing it the
 * way you would write it, and a postcode typed as '6702AE' missed '6702 AE'.
 * Dropping the separators can only widen a match, never narrow one.
 */
export const forMatching = (text) => String(text ?? '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '');

/**
 * The columns Location::scopeMatchesText searches, so a list in the browser
 * finds what every other location search finds.
 */
export const LOCATION_SEARCH_KEYS = ['title', 'location_code', 'address', 'postal_code', 'city', 'country'];

/**
 * The one address format used across the app: "Dorpsstraat 1, 1234AB Utrecht".
 * Mirrors App\Support\AddressFormatter so an address never renders two ways.
 * Takes anything with address/postal_code/city — a location, a customer.
 */
export const formatAddress = (addressable) => [
    addressable?.address,
    [addressable?.postal_code, addressable?.city].filter(Boolean).join(' '),
]
    .map((part) => (part || '').trim())
    .filter(Boolean)
    .join(', ');

/**
 * The one name a machine goes by: merk en model, falling back to its serial
 * number and finally to its id, so a machine is never rendered nameless.
 */
export function assetDisplayName(asset) {
    const brand = asset.product?.brand?.name ?? '';
    const model = asset.product?.model ?? '';
    return `${brand} ${model}`.trim() || asset.serial_number || `Machine #${asset.id}`;
}

/**
 * What stands where a serienummer would: a bundel is a container and carries none, a
 * product that is not registreerbaar is counted rather than written down, and anything
 * else shows the number it was registered under, optionally spelled out with a prefix.
 */
export function assetSerialLabel(asset, prefix = '') {
    if (!asset) return '—';
    if (asset.product?.bundle) return 'Bundel';
    if (asset.product?.registable === false) return 'Geen serienummer';

    return asset.serial_number ? prefix + asset.serial_number : '—';
}

/**
 * Shape an asset into the object AssetSelectMenu expects.
 * Exposes brand, model, serial_number and location explicitly so the
 * component's search can filter on them precisely, and the machines hanging
 * under it so a bundle can be told apart from its look-alikes.
 */
export function mapAssetForSelect(asset) {
    const brand = asset.product?.brand?.name ?? '';
    const model = asset.product?.model ?? '';
    return {
        id: asset.id,
        name: assetDisplayName(asset),
        brand,
        model,
        category: asset.product?.product_type?.name ?? null,
        article_number: asset.product?.part_no ?? null,
        serial_number: asset.serial_number,
        is_bundle: !!asset.product?.bundle,
        parts: (asset.child_assets ?? []).map((child) => ({
            id: child.id,
            name: assetDisplayName(child),
            serial_number: child.serial_number,
        })),
        next_service_date: asset.next_service_date,
        location: asset.linked_location
            ? { id: asset.linked_location.id, title: asset.linked_location.title, city: asset.linked_location.city }
            : null,
        thumbnail_url: asset.product?.images?.length > 0 ? imageFileUrl(asset.product.images[0]) : null,
    };
}

/**
 * The subject a widget is hanging off, article included so de/het agreement
 * survives interpolation. Accepts a bare or fully qualified morph type.
 */
const SUBJECT_PHRASES = {
    Asset: 'deze machine',
    Customer: 'deze klant',
    Event: 'deze afspraak',
    Location: 'deze locatie',
    MaintenanceContract: 'dit onderhoudscontract',
    Material: 'dit materiaal',
    Product: 'dit product',
    Project: 'dit project',
    ServiceOrder: 'deze werkbon',
    Supplier: 'deze leverancier',
    Ticket: 'dit ticket',
    User: 'deze gebruiker',
};

/**
 * The model a morph type names, without its namespace: 'Project' for both
 * 'App\\Models\\Project' and '\\App\\Models\\Project'.
 */
export const morphBasename = (morph_type) => (morph_type ?? '').split('\\').pop();

const SHARE_AUDIENCES = { Project: 'de werkbonnen', Quote: 'de klant' };

/**
 * Who gets what is shared from a record, as the share buttons say it: a
 * project's photos go to its werkbonnen, a quote's photos and documents to the
 * customer, with the mail that sends it. Null where sharing goes nowhere.
 */
export const shareAudience = (morph_type) => SHARE_AUDIENCES[morphBasename(morph_type)] ?? null;

/** What a share button does next, for what is shared already or not yet. */
export const shareLabel = (shared, audience) => (shared ? 'Niet meer delen met ' : 'Delen met ') + audience;

export function subjectPhrase(morph_type) {
    const key = morphBasename(morph_type).toLowerCase();

    return Object.entries(SUBJECT_PHRASES)
        .find(([model]) => model.toLowerCase() === key)?.[1] ?? null;
}

/**
 * Build a widget subtitle around the subject a morph type points at, falling
 * back to a subject-less variant when the type is unknown.
 */
export function subjectSubtitle(morph_type, with_subject, without_subject) {
    const subject = subjectPhrase(morph_type);

    return subject ? with_subject(subject) : without_subject;
}

/**
 * Hoe een aankondiging zich laat samenvatten. Doelgroep en voortgang leunen op
 * de tellingen die de index meestuurt, zodat de lijst niets hoeft uit te rekenen
 * wat de database al geteld heeft.
 */
export const announcementAudienceLabel = (announcement) => {
    if (announcement.is_for_everyone) return "Iedereen";

    const count = announcement.recipient_count ?? 0;

    return count === 1 ? "1 gebruiker" : `${count} gebruikers`;
};

export const announcementProgressLabel = (announcement) =>
    `${announcement.acknowledged_count ?? 0} van de ${announcement.recipient_count ?? 0}`;

/**
 * "Tot en met" telt de einddag mee, dus verlopen is pas de dag erna.
 */
export const announcementIsExpired = (announcement) =>
    Boolean(announcement.expires_on) && dayjs(announcement.expires_on).isBefore(dayjs(), "day");

/** Tekst en kleur voor de BadgeComponent, in één zet met v-bind te gebruiken. */
export const announcementStatus = (announcement) =>
    announcementIsExpired(announcement)
        ? { text: "Verlopen", color: "gray" }
        : { text: "Loopt", color: "green" };

/** "Buitendeel single split" from "Airco → Single split → Buitendeel single split": a product type by its own name. */
export const productTypeLeaf = (path) => String(path ?? '').split(' → ').pop()
