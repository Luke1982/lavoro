/** A soft wash of one dashboard series colour, behind the icon of a list row. */
export const tint = (variable) => ({ backgroundColor: `color-mix(in srgb, var(${variable}) 12%, transparent)` });

/** "Vandaag", "Binnen 1 dag", "3 dagen te laat": how far off a keuring is. */
export const dueLabel = (days) => {
    if (days < 0) return days === -1 ? '1 dag te laat' : `${-days} dagen te laat`;
    if (days === 0) return 'Vandaag';
    if (days === 1) return 'Binnen 1 dag';
    return `Binnen ${days} dagen`;
};

export const dueClasses = (days) => {
    if (days <= 7) {
        return 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-900/30 dark:text-red-300 dark:ring-red-700/50';
    }
    if (days <= 13) {
        return 'bg-orange-50 text-orange-700 ring-orange-200 dark:bg-orange-900/30 dark:text-orange-300 dark:ring-orange-700/50';
    }
    return 'bg-lavoro-lightblue text-lavoro-blue ring-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:ring-blue-700/50';
};
