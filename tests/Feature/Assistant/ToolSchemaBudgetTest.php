<?php

namespace Tests\Feature\Assistant;

use App\Domain\Tools\ToolRegistry;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The tool definitions are sent on every single question.
 *
 * They sit behind the cache marker so they are usually read rather than
 * rewritten, but they are still the largest fixed thing in every request, and
 * nothing about adding a tool makes that visible. This is a tripwire, not a
 * rule: if it fails, look at whether the newest tool needs everything it asks
 * for, then move the number.
 *
 * The old version of this guarded a hard limit of twenty-four optional
 * parameters, which the supplier enforces only under strict validation. That is
 * off now — deliberately, because the limit cost real capability and never
 * caught a real fault — so what is left to watch is size.
 */
class ToolSchemaBudgetTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    /**
     * Seventeen tools. Raised four times now — 12000, 14000, 16000, 18000,
     * 19000 — each time for something the assistant could not work without,
     * most recently the manual of the application itself, so questions about
     * how Lavoro works stopped being answered from a model's general idea of
     * what a field-service system probably does.
     *
     * The bytes themselves cost little, since these sit behind the cache marker
     * and are read rather than rewritten. What is worth watching at seventeen is
     * not the size but the choosing: every tool added is one more thing to pick
     * wrongly from, and that shows up as a bad answer rather than a bill.
     *
     * 34000 for turning a signed offerte into a werkbon: creating a customer, a
     * location and a maintenance contract, filing the offerte itself, and a
     * planner that keeps to the right group and weighs experience by product.
     *
     * 34500 for macros: reading a company's fixed werkbon routines and running
     * one through the same checks as the button on the werkbon.
     *
     * 35300 for the rondleidingen: one tool that puts a button under the answer
     * to show somebody how the planner works instead of telling them.
     *
     * 36800 for projects: finding one by its number and saying how it stands,
     * milestones and hours included, where before the assistant could only guess
     * at a project from its werkbonnen.
     *
     * 37000 for the rondleidingen that followed the planner's: the projects,
     * the maintenance contracts, the werkbonnen, the checklists and the macros,
     * each one more name and its chapters in what offer_tour can start.
     *
     * 41000 for price formulas: reading them, trying a draft on example
     * machines, saving one, and putting one on contracts, so somebody can say
     * or type how they want to charge and have the assistant build it.
     *
     * 41200 for history: search_activity names every record type that now has a
     * timeline -- machines, materials, suppliers, users, roles, settings and the
     * rest -- so "who changed this" has an answer for all of them.
     *
     * 41500 for named formula versions: saving a new version asks whether the
     * running contracts come along and what the version is called, instead of
     * leaving every contract behind without a word.
     *
     * 49000 for what the gap probe found missing on 2026-11-23: changing an
     * appointment, finding and changing contracts, booking material and hours,
     * quotes, and the planner's backlog. Eight tools, none over 925 bytes as the
     * registry sends them.
     *
     * 50100 on 2026-11-25 for read_records: counts, totals and groupings over
     * any readable kind, and a link to the overview with exactly those records,
     * so a question about forty werkbonnen is no longer answered with forty rows.
     * 1176 bytes, its kind list given as examples rather than an enum.
     *
     * 52000 on 2026-12-01 for make_spreadsheet: an Excel file of anything the
     * person may read, with the columns the question asks for (1704 bytes), and
     * contact persons in find_customer and search_service_orders, after the
     * assistant told a planner the system keeps no contact person per werkbon.
     *
     * 53000 on 2026-12-01 for perform_action: anything a person can save on a
     * screen, run through that screen's own route, read from the code rather
     * than built as a tool per screen (893 bytes).
     *
     * 53200 on 2026-12-03 for read_records' describe, every field, state and
     * relation of a kind on request, so the catalogue in the prompt could shrink
     * to what a kind is instead of every column it has.
     *
     * 54100 on 2026-12-03 for maximum_faults (723 bytes): which readings of a
     * keuring are outside their fault and what that holds back, so "why can't I
     * approve this" gets the answer the keuring page shows instead of a guess.
     *
     * 54200 on 2026-12-03 for certifications: search_activity names them (16
     * bytes), so "who gave Jan his NEN 3140" and "since when does the hefbrug
     * ask for it" have an answer.
     *
     * 55200 on 2026-12-03 for search_everywhere, a word looked for in every kind
     * at once (after "is de subsidie al aangevraagd" was searched in five kinds
     * and not the one it was in), and members on read_records, the names per
     * group that took thirteen reads, and sort with limit, so "het duurste
     * product" is one record instead of a list compared by hand or a
     * spreadsheet, and columns, so the opmerkingen of a bon are one read
     * instead of one per opmerking. read_file and note_file are left out of conversations
     * without a file, so most questions carry less than this.
     *
     * 55300 on 2026-12-15 for the rondleiding door Lavoro on the dashboard: one
     * more name and two chapter ids in what offer_tour can start (28 bytes), so
     * "hoe werkt Lavoro" can be shown instead of told. The total also moves a few
     * bytes between runs with the factory data, and sat within ten of the old line.
     *
     * 55500 on 2026-12-15 for the rondleidingen that followed it: klanten,
     * materialen, producten, gebruikers, aankondigingen, meldingen, extra velden
     * and koppelingen, each one more name and its chapters in offer_tour (about
     * 190 bytes), so every chapter of the manual has something to show.
     *
     * 56100 on 2026-12-17 for open_page (about 580 bytes): the assistant opens a
     * page as the person asking and sees what they see, after it told somebody
     * Lavoro did not keep the installation materials of a product that were on
     * the screen in front of them.
     */
    private const ROOM_FOR = 56100;

    public function test_the_tool_definitions_do_not_quietly_balloon(): void
    {
        /** Counted for an admin: the widest set anybody can be offered. */
        $definitions = app(ToolRegistry::class)->definitionsFor($this->admin());

        $sizes = [];

        foreach ($definitions as $definition) {
            $sizes[$definition['name']] = strlen(json_encode($definition));
        }

        arsort($sizes);
        $total = array_sum($sizes);

        $breakdown = implode(', ', array_map(
            fn (string $name, int $size) => $name . ': ' . $size,
            array_keys($sizes),
            $sizes,
        ));

        $this->assertLessThanOrEqual(
            self::ROOM_FOR,
            $total,
            'The tool definitions come to ' . $total . ' bytes and go out with every question. '
            . 'Largest first — ' . $breakdown,
        );
    }

    /**
     * Strict is what ties the schemas to a hard ceiling, so turning it back on
     * without reading why it went off would break every question at once.
     */
    public function test_strict_validation_stays_off(): void
    {
        foreach (app(ToolRegistry::class)->definitionsFor($this->admin()) as $definition) {
            $this->assertFalse($definition['strict'], $definition['name']);
        }
    }
}
