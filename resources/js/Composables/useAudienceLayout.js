import { computed, useAttrs } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { Lock, Users } from '@lucide/vue'

/** The two sides, as every switch between them names them. */
export const AUDIENCES = [
    { value: 'internal', label: 'Intern', icon: Lock },
    { value: 'external', label: 'Extern (klant)', icon: Users },
]

/**
 * How a werkbon shows its two sides, internal and for the customer, as the
 * administrator set it: `separate` boxes, one `tabbed` box behind a switch, or
 * one `unified` list of remarks that says per remark which side it is on.
 * Photos have no such list and stay tabbed in it. Laid out as separate boxes,
 * the internal one carries the caller's tour spot with `.internal`.
 */
export function useAudienceLayout() {
    const page = usePage()
    const attrs = useAttrs()

    return {
        layout: computed(() => page.props.remarksAndPhotosLayout ?? 'separate'),
        internalTour: computed(() => attrs['data-tour'] && attrs['data-tour'] + '.internal'),
    }
}
