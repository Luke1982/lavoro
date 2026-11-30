import { computed, useAttrs } from 'vue'
import { usePage } from '@inertiajs/vue3'

/**
 * How a werkbon shows its two sides, internal and for the customer: in one box
 * behind a toggle, or as two boxes, as the administrator set it. Laid out as
 * two boxes, the internal one carries the caller's tour spot with `.internal`.
 */
export function useAudienceLayout() {
    const page = usePage()
    const attrs = useAttrs()

    return {
        tabbed: computed(() => Boolean(page.props.tabbedRemarksAndPhotos)),
        internalTour: computed(() => attrs['data-tour'] && attrs['data-tour'] + '.internal'),
    }
}
