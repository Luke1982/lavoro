import { onBeforeUnmount, onMounted, ref, toValue } from 'vue'

/**
 * Een teller voor een geanimeerde illustratie: telt van 0 tot `steps` - 1 en
 * begint dan opnieuw. Wie liever geen beweging ziet, krijgt de stap die het
 * meest zegt en verder niets.
 *
 * Het aantal stappen mag een getter zijn: een illustratie die meegroeit met de
 * ingevulde waarde, loopt dan ook zo lang als nodig.
 *
 * @param {number|(() => number)} steps
 * @param {number} interval  milliseconden per stap
 * @param {number|(() => number)} rest  de stap die stil blijft staan zonder beweging
 */
export function useIllustrationLoop(steps, interval, rest = () => toValue(steps) - 1) {
    const step = ref(0)
    let timer = null

    onMounted(() => {
        if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
            step.value = toValue(rest)
            return
        }
        timer = setInterval(() => {
            step.value = (step.value + 1) % Math.max(1, toValue(steps))
        }, interval)
    })

    onBeforeUnmount(() => clearInterval(timer))

    return step
}
