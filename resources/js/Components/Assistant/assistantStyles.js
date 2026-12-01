/**
 * The few shapes the assistant draws, taken from the rest of the app: the white
 * cards, the icon tiles of a section header, the drawer's grey bands, the badge
 * pills, the flat blue and white bordered buttons. Every card under an answer is
 * the same card, and colour says what something is, never where it stands in a
 * list: blue to act on, amber to watch or confirm, red failed, emerald done or a
 * file, grey for structure.
 */
export const CARD_FRAME = 'rounded-lavoro-sm border p-3 shadow-lavoro-box dark:shadow-none'
export const CARD = CARD_FRAME + ' border-gray-200/80 bg-white dark:border-slate-800 dark:bg-slate-900'

export const TILE = 'flex size-8 flex-none items-center justify-center rounded-lavoro-sm'
export const BLUE = 'bg-lavoro-blue/10 text-lavoro-blue dark:text-blue-400'
export const EMERALD = 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
export const AMBER = 'bg-amber-500/10 text-amber-600 dark:text-amber-400'
export const RED = 'bg-red-500/10 text-red-600 dark:text-red-400'

export const CARD_TITLE = 'text-sm font-semibold text-gray-900 dark:text-slate-100'
export const META = 'text-xs text-gray-500 dark:text-slate-400'

export const PRIMARY = 'inline-flex items-center gap-1.5 rounded-md bg-lavoro-blue px-3 py-1.5 text-xs font-semibold text-white hover:opacity-90 disabled:opacity-50'
export const SECONDARY = 'inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700'
export const GHOST = 'inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900 disabled:opacity-50 dark:text-slate-300 dark:hover:bg-slate-800'

export const NOTICE = 'rounded-lavoro-sm bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-900/20 dark:text-amber-200 dark:ring-amber-500/30'
export const NOTICE_BLUE = 'rounded-lavoro-sm bg-lavoro-lightblue px-3 py-2 text-xs text-gray-800 ring-1 ring-inset ring-lavoro-blue/20 dark:bg-blue-900/20 dark:text-slate-200 dark:ring-blue-500/30'

export const CHIP_ON = 'rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset bg-lavoro-lightblue text-lavoro-blue ring-lavoro-blue/20 dark:bg-blue-900/20 dark:text-blue-300 dark:ring-blue-500/30'
export const CHIP_OFF = 'rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset bg-white text-gray-600 ring-gray-300 hover:bg-gray-50 dark:bg-transparent dark:text-slate-300 dark:ring-slate-600'

export const THREAD_ROW = 'flex w-full items-start gap-3 border-b border-gray-100 px-4 py-3 text-left hover:bg-gray-50 dark:border-slate-800 dark:hover:bg-slate-800/50'
