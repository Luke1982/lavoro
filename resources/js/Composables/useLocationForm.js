import { useForm } from '@inertiajs/vue3'

/**
 * A new location of a customer, as the customer page and the location pickers
 * both make one.
 */
export function useLocationForm(customerId = null) {
    return useForm({
        customer_id: customerId,
        title: '',
        location_code: '',
        address: '',
        postal_code: '',
        city: '',
    })
}
