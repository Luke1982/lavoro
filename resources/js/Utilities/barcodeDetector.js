/**
 * The barcode and QR reader, made once per page. Chrome on Android has one built in that
 * runs on the phone's own chip; everywhere else (iPhone, desktop Firefox) the same reader
 * is loaded as WebAssembly from our own build, never from a CDN, so it also works offline.
 */
const FORMATS = [
    'ean_13',
    'ean_8',
    'upc_a',
    'upc_e',
    'code_128',
    'code_39',
    'code_93',
    'codabar',
    'itf',
    'qr_code',
    'data_matrix',
]

let detector = null

export function barcodeDetector() {
    detector ??= createDetector().catch((error) => {
        detector = null
        throw error
    })

    return detector
}

async function createDetector() {
    const builtIn = await builtInDetector()
    if (builtIn) {
        return builtIn
    }

    const [{ BarcodeDetector, prepareZXingModule }, { default: wasmUrl }] = await Promise.all([
        import('barcode-detector/ponyfill'),
        import('zxing-wasm/reader/zxing_reader.wasm?url'),
    ])

    await prepareZXingModule({
        overrides: {
            locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path),
        },
        fireImmediately: true,
    })

    return new BarcodeDetector({ formats: FORMATS })
}

async function builtInDetector() {
    if (!('BarcodeDetector' in window)) {
        return null
    }

    try {
        const supported = await window.BarcodeDetector.getSupportedFormats()
        const formats = FORMATS.filter((format) => supported.includes(format))

        return formats.length ? new window.BarcodeDetector({ formats }) : null
    } catch {
        return null
    }
}
