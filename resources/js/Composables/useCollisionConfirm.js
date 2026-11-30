import { reactive, ref, watch } from 'vue'
import dayjs from '@/Utilities/dayjs'

/**
 * An appointment that would land on another is refused once by the server, as
 * a 409 with a `collision`: the appointments in the way and, when there is one,
 * the nearest free time that day. Whoever placed it then chooses: go ahead
 * anyway (sent again with `allow_collisions`), take the free time (sent again
 * at that time, and checked again), or leave it.
 *
 * Two ways of asking, one meaning: a dialog over the screen for a drag or a
 * menu action (sendCheckingCollisions), or a warning inside a form that is
 * already open (useInlineCollisions).
 */
const state = reactive({
    question: null,
})

export class CollisionDeclined extends Error {}

export const isCollisionDeclined = (error) => error instanceof CollisionDeclined

/** The collision the server refused with, or null when it refused for another reason. */
export function collisionOf(error) {
    return error?.response?.status === 409 ? error.response.data?.collision ?? null : null
}

/** The free time offered, as moments on this device's clock. */
export function alternativeMoments(alternative) {
    return {
        start: dayjs.utc(alternative.start, 'YYYY-MM-DD HH:mm').toDate(),
        end: dayjs.utc(alternative.end, 'YYYY-MM-DD HH:mm').toDate(),
    }
}

/** Puts the collision to the person: resolves to 'anyway', 'alternative' or null. */
function ask(collision, confirm) {
    state.question?.resolve(null)
    return new Promise(resolve => {
        state.question = { collision, confirm, resolve }
    })
}

export function answerCollision(answer) {
    const question = state.question
    state.question = null
    question?.resolve(answer)
}

/**
 * Sends a change, and on a collision asks what to do. `send` takes what to add
 * to the payload. Turned down, it throws CollisionDeclined, so the caller puts
 * its screen back without an error message: nothing went wrong, somebody said no.
 * Taken, the free time replaces the times sent; read the saved times from the
 * answer.
 *
 *     await sendCheckingCollisions(extra => axios.put(url, { ...payload, ...extra }), 'Toch verplaatsen')
 */
export async function sendCheckingCollisions(send, confirm) {
    try {
        return await send({})
    } catch (error) {
        const collision = collisionOf(error)
        if (!collision) throw error

        const answer = await ask(collision, confirm)
        if (answer === 'anyway') return send({ allow_collisions: true })
        if (answer === 'alternative') {
            const { start, end } = collision.alternative
            return sendCheckingCollisions(extra => send({ start, end, ...extra }), confirm)
        }
        throw new CollisionDeclined()
    }
}

/**
 * The same question inside a form: the collision shows above its buttons
 * (CollisionList), the save button turns into "Toch …", and saving again goes
 * ahead. Anything that changes where or with whom the appointment would be
 * drops the warning again.
 *
 *     const warning = useInlineCollisions(() => [form.date, form.start_time])
 *     axios.post(url, { ...payload, ...warning.allow() })
 *     catch (e) { if (warning.caught(e)) return }
 */
export function useInlineCollisions(watched) {
    const collision = ref(null)

    watch(watched, () => { collision.value = null }, { deep: true })

    return reactive({
        collision,
        allow: () => (collision.value ? { allow_collisions: true } : {}),
        caught: (error) => {
            collision.value = collisionOf(error)
            return !!collision.value
        },
    })
}

export function useCollisionConfirm() {
    return { state }
}
