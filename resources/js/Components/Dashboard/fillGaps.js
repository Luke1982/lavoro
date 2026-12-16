/**
 * Laat geen gat op het dashboard: na elke verschuiving groeien tegels in de lege
 * ruimte naast, onder en boven zich, tot alles aansluit en de onderkant recht is.
 *
 * Tegels worden alleen groter, nooit kleiner: kleiner maken is altijd een keuze
 * van iemand zelf. Eerst groeit iedereen opzij, pas daarna in de hoogte: een gat
 * in een rij hoort bij de buren in die rij, niet bij de tegel erboven die er een
 * lange sliert van zou maken. Een tegel die alleen in zijn rij staat, is dus
 * altijd zo breed als het dashboard.
 *
 * Twee tegels worden ontzien, omdat iemand er net iets mee deed:
 * - `keepSize`: net vergroot of verkleind. Die maat blijft; is er naast of onder
 *   hem ruimte die niemand anders kan vullen, dan schuift hij die kant op en
 *   groeit de buurman in wat hij achterlaat. Staat hij alleen in zijn rij, dan
 *   komt de eerste tegel van verderop die in de ruimte past naast hem staan.
 *   Pas als ook dat niet gaat, groeit hij zelf, want een gat is erger dan een
 *   maat die net anders uitvalt.
 * - `keepPlace`: net versleept of toegevoegd. Die blijft waar hij is neergezet;
 *   de anderen vullen eerst, en wat dan nog leeg is vult hij zelf.
 *
 * @param {Array<{i: string, x: number, y: number, w: number, h: number, minW?: number, minH?: number}>} items
 * @returns {Array} nieuwe tegels; de meegegeven worden niet aangeraakt
 */
export function fillGaps(items, columns, { keepSize = null, keepPlace = null, maxHeight = Infinity } = {}) {
    const tiles = items.map((item) => ({ ...item }));

    const overlap = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;

    const isFree = (x, y, w, h, except) => x >= 0 && y >= 0 && x + w <= columns
        && tiles.every((tile) => tile === except || !overlap(tile, { x, y, w, h }));

    const bottom = () => tiles.reduce((lowest, tile) => Math.max(lowest, tile.y + tile.h), 0);

    const readingOrder = () => [...tiles].sort((a, b) => a.y - b.y || a.x - b.x);

    const growSideways = (tile) => {
        const before = tile.w;

        while (isFree(tile.x + tile.w, tile.y, 1, tile.h, tile)) tile.w++;
        while (isFree(tile.x - 1, tile.y, 1, tile.h, tile)) {
            tile.x--;
            tile.w++;
        }

        return tile.w > before;
    };

    const growUpright = (tile) => {
        const before = tile.h;
        const floor = bottom();

        while (tile.h < maxHeight && tile.y + tile.h < floor && isFree(tile.x, tile.y + tile.h, tile.w, 1, tile)) tile.h++;
        while (tile.h < maxHeight && isFree(tile.x, tile.y - 1, tile.w, 1, tile)) {
            tile.y--;
            tile.h++;
        }

        return tile.h > before;
    };

    /** Until nobody can grow any more; tiles only grow, so that point always comes. */
    const growAll = (grow, spared = []) => {
        while (readingOrder().filter((tile) => !spared.includes(tile.i)).map(grow).some(Boolean));
    };

    /**
     * Twee tegels op één plek: dat gebeurt als er een terugkomt die een tijd weg
     * was, omdat iemand het recht erop kwijt was en terugkreeg. De latere in
     * leesvolgorde schuift omlaag tot hij vrij ligt.
     */
    const pushApart = () => readingOrder().forEach((tile, index, ordered) => {
        const earlier = ordered.slice(0, index);

        while (earlier.some((other) => overlap(other, tile))) tile.y++;
    });

    const floatUp = () => readingOrder().forEach((tile) => {
        while (isFree(tile.x, tile.y - 1, tile.w, 1, tile)) tile.y--;
    });

    /** The first tile further down that fits in the room beside `anchor` comes up into it. */
    const pullUpBeside = (anchor) => {
        let from = anchor.x;
        while (isFree(from - 1, anchor.y, 1, anchor.h, anchor)) from--;

        let to = anchor.x + anchor.w;
        while (isFree(to, anchor.y, 1, anchor.h, anchor)) to++;

        const [x, width] = anchor.x - from >= to - anchor.x - anchor.w
            ? [from, anchor.x - from]
            : [anchor.x + anchor.w, to - anchor.x - anchor.w];

        const below = width > 0 && readingOrder().find((tile) => tile.y >= anchor.y + anchor.h
            && (tile.minW ?? 1) <= width && (tile.minH ?? 1) <= anchor.h);

        if (!below) return;

        Object.assign(below, { x, y: anchor.y, w: width, h: anchor.h });
        floatUp();
    };

    /** The topmost, then leftmost empty cell above the bottom, or null when the dashboard is closed. */
    const firstHole = () => {
        for (let y = 0; y < bottom(); y++) {
            for (let x = 0; x < columns; x++) {
                if (isFree(x, y, 1, 1)) return { x, y };
            }
        }

        return null;
    };

    /**
     * Groeien vult bijna elk gat, maar niet een gat waar elke buur langs
     * uitsteekt: geen rechthoek kan erin zonder over een andere heen te gaan. Dan
     * gaat alles onder de laatste rechte snede boven dat gat opnieuw op een rij,
     * in leesvolgorde: zoveel tegels naast elkaar als er passen, samen zo breed als
     * het dashboard en zo hoog als de hoogste ertussen. Ook hier wordt geen tegel
     * kleiner. Wat boven de snede staat, sloot al en blijft zoals het was.
     */
    const shelveBelow = (hole) => {
        let cut = hole.y;
        while (tiles.some((tile) => tile.y < cut && tile.y + tile.h > cut)) cut--;

        let shelf = [];
        let y = cut;

        const close = () => {
            const width = shelf.reduce((total, tile) => total + tile.w, 0);
            const height = Math.max(...shelf.map((tile) => tile.h));
            let x = 0;

            shelf.forEach((tile, index) => {
                tile.w += index === shelf.length - 1 ? columns - width : 0;
                Object.assign(tile, { x, y, h: height });
                x += tile.w;
            });

            y += height;
            shelf = [];
        };

        readingOrder().filter((tile) => tile.y >= cut).forEach((tile) => {
            if (shelf.reduce((total, other) => total + other.w, 0) + tile.w > columns) close();
            shelf.push(tile);
        });

        if (shelf.length) close();
    };

    const resized = tiles.find((tile) => tile.i === keepSize);
    const spared = [keepSize, keepPlace];

    pushApart();
    floatUp();

    growAll(growSideways, spared);
    if (resized) {
        while (isFree(resized.x + resized.w, resized.y, 1, resized.h, resized)) resized.x++;
        growAll(growSideways, spared);
        pullUpBeside(resized);
        growAll(growSideways, spared);
    }
    growAll(growSideways);

    growAll(growUpright, spared);
    if (resized) {
        while (resized.y + resized.h < bottom() && isFree(resized.x, resized.y + resized.h, resized.w, 1, resized)) resized.y++;
        growAll(growUpright, spared);
    }
    growAll(growUpright);

    const hole = firstHole();
    if (hole) shelveBelow(hole);

    return tiles;
}
