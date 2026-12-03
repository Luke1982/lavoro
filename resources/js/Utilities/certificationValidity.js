import dayjs from '@/Utilities/dayjs'

const VALIDITY = {
    none: { label: 'Geen einddatum', classes: 'bg-gray-100 text-gray-700 dark:bg-slate-800 dark:text-slate-200' },
    valid: { label: 'Geldig', classes: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' },
    expiring: { label: 'Verloopt binnenkort', classes: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' },
    expired: { label: 'Verlopen', classes: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
}

/**
 * Hoe het met een certificering staat op de dag dat hij verloopt, die dag zelf
 * nog meegeteld. Binnen twee maanden valt hij op, zodat er nog tijd is om de
 * herhaling in te plannen.
 */
export function certificationValidity(validUntil) {
    if (!validUntil) return VALIDITY.none

    const end = dayjs(validUntil).endOf('day')

    if (end.isBefore(dayjs())) return VALIDITY.expired
    if (end.isBefore(dayjs().add(2, 'month'))) return VALIDITY.expiring

    return VALIDITY.valid
}
