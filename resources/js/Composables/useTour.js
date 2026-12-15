/**
 * What a component needs to take part in a rondleiding: the spots it shows and
 * the actions it can take. Everything else about running one lives in
 * Tours/engine.js.
 */
export { useTour, temporarily, remembered, requestTour, announceTourPage, leaveTourPage, openPicker, findSpot, findSpotAll, cellsOf, visibleRect, addressStartingTour, isDesktop, prefersReducedMotion, onceIntoChapter } from '@/Tours/engine'
