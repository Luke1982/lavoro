import { eventsAddress, startOfPlannerWeek } from '@/Composables/usePlannerEvents.js'
import dayjs from '@/Utilities/dayjs'
import { storedResponse } from './snapshots.js'

/**
 * The planner's weeks on the phone: which are downloaded in advance, and which
 * one to show instead of a week that is not there.
 */
const weekAddress = (week) => eventsAddress(week, 7)

const weeksFromNow = (count) => dayjs(startOfPlannerWeek(new Date())).add(count, 'week').toDate()

/**
 * This week and the next, at the addresses the planner asks for them: as far
 * ahead as a mechanic can look on the phone.
 */
export const plannerWeeks = () => [0, 1].map(weeksFromNow).map(weekAddress)

/** Counted from this week, the nearest first. */
const WEEKS_AROUND_NOW = [0, 1, -1, 2, -2, 3, -3, 4, -4]

/**
 * The week to show when `wanted` is not on the phone and cannot be fetched: the
 * one that was on screen, otherwise the kept week nearest to today. Null when
 * the phone holds none within a month of today.
 */
export async function keptWeekInstead(wanted, shown = null) {
    const others = [shown, ...WEEKS_AROUND_NOW.map(weeksFromNow)]
        .filter((week) => week && !dayjs(week).isSame(wanted, 'day'))

    for (const week of others) {
        const appointments = await storedResponse(weekAddress(week)).catch(() => null)
        if (appointments) return week
    }

    return null
}
