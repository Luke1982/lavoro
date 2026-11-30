<template>
    <div class="relative h-[13.5rem] w-[19rem] bg-gray-50 p-4 dark:bg-slate-800">
        <div class="rounded-md border border-indigo-300 bg-indigo-50 px-2 py-1 dark:border-indigo-800 dark:bg-indigo-950/50">
            <div class="text-xs font-semibold text-indigo-900 dark:text-indigo-200">Nieuwbouw De Linde</div>
            <div class="text-[10px] text-indigo-600/80 dark:text-indigo-300/80">Bakker Installatietechniek</div>
        </div>
        <div class="mt-1 flex gap-1">
            <div class="rounded-md border border-gray-200 bg-white px-2 py-1 text-xs font-semibold dark:border-slate-700 dark:bg-slate-900">#1042</div>
            <div class="rounded-md border border-gray-200 bg-white px-2 py-1 text-xs font-semibold dark:border-slate-700 dark:bg-slate-900">#1043</div>
        </div>
        <div class="scene-menu absolute left-3 top-10 w-44 rounded-md bg-white py-1 text-[13px] shadow-xl ring-1 ring-black/10 dark:bg-slate-900 dark:ring-white/10">
            <div class="px-3 py-1 text-gray-400">Project P-2026-0012</div>
            <div class="scene-item scene-item-first px-3 py-1">Openen</div>
            <div class="px-3 py-1 truncate">Open klant — Bakker</div>
            <div class="my-1 border-t border-gray-100 dark:border-slate-700" />
            <div class="scene-item scene-item-second flex items-center justify-between px-3 py-1">Status <span class="text-gray-400">›</span></div>
        </div>
        <div class="scene-submenu absolute left-[11.5rem] top-[8.2rem] w-28 rounded-md bg-white py-1 text-[13px] shadow-xl ring-1 ring-black/10 dark:bg-slate-900 dark:ring-white/10">
            <div class="px-3 py-1">Niet gestart</div>
            <div class="px-3 py-1 text-gray-400">Gestart ✓</div>
            <div class="px-3 py-1">Afgerond</div>
        </div>
        <svg class="scene-cursor absolute left-8 top-8" width="18" height="21" viewBox="0 0 26 30">
            <path d="M2 2 L2 24 L8 18.5 L12.5 28 L16.5 26.2 L12 16.8 L20 16.8 Z" fill="white" stroke="#081020" stroke-width="2" />
        </svg>
    </div>
</template>

<style scoped>
.scene-menu {
    transform-origin: 0 0;
    animation: menu-pop 5s ease-out infinite;
}

.scene-submenu {
    transform-origin: 0 0;
    animation: submenu-pop 5s ease-out infinite;
}

.scene-item-first {
    animation: hover-first 5s infinite;
}

.scene-item-second {
    animation: hover-second 5s infinite;
}

.scene-cursor {
    animation: cursor-move 5s ease-in-out infinite;
}

@keyframes menu-pop {
    0%, 10% { opacity: 0; transform: scale(0.85); }
    16%, 92% { opacity: 1; transform: scale(1); }
    100% { opacity: 0; transform: scale(1); }
}

@keyframes submenu-pop {
    0%, 66% { opacity: 0; transform: scale(0.85); }
    70%, 92% { opacity: 1; transform: scale(1); }
    100% { opacity: 0; transform: scale(1); }
}

@keyframes hover-first {
    0%, 28% { background: transparent; }
    32%, 54% { background: var(--tour-hot); }
    58%, 100% { background: transparent; }
}

@keyframes hover-second {
    0%, 60% { background: transparent; }
    64%, 92% { background: var(--tour-hot); }
    100% { background: transparent; }
}

@keyframes cursor-move {
    0%, 16% { transform: translate(0, 0); }
    32%, 54% { transform: translate(40px, 34px); }
    64%, 100% { transform: translate(40px, 104px); }
}
</style>
