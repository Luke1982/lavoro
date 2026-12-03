<?php

namespace App\Domain\Tools\Read;

use App\Domain\Assistant\Reading\RecordReader;
use App\Domain\Search\SearchTerm;
use App\Domain\Tools\Read\Concerns\OffersAChoice;
use App\Domain\Tools\Read\Concerns\ReportsTheWholeCount;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Collection;

class FindCustomerTool implements Tool
{
    use OffersAChoice;
    use ReportsTheWholeCount;

    private const MAX_CONTACTS = 10;

    private const STAFF_NOTE = 'Onder medewerkers staan collega\'s met deze naam. Haal uit de vraag wie bedoeld is: wie '
        . 'ergens moet zijn, gepland staat of iets doet is meestal een medewerker. Kun je het niet beslissen, vraag het '
        . 'dan met ask_which_one met de klanten en medewerkers samen.';

    /** Little words in "Ab van Kreeft" that join a name to its company; a surname keeps matching without them. */
    private const JOINING_WORDS = ['van', 'de', 'der', 'den', 'het', 'bij', 'te', 'ter', 'ten', 'voor', 'aan', 'op', 'in'];

    /**
     * Asked for "de werkbonnen van Ab Ortse", a search on customers alone found
     * nobody, and the assistant went on to tell the planner the system keeps no
     * contact person per werkbon. It does: on the werkbon, the offerte and the
     * project, each picked from the customer's own contact persons.
     */
    private const CONTACTS_NOTE = 'Onder contacts staan contactpersonen van een klant, geen klanten. Werkbonnen, offertes en '
        . 'projecten hebben elk een eigen contactpersoon (contact_id): zoek de werkbonnen van iemand met '
        . 'search_service_orders en contact_ids, tel ze met read_records op contact_id, of zet ze in Excel met '
        . 'make_spreadsheet.';

    public static function name(): string
    {
        return 'find_customer';
    }

    public function description(): string
    {
        return 'Zoekt klanten op naam, plaats, e-mailadres of telefoonnummer, en contactpersonen op naam, e-mail of '
            . 'telefoon, met de klant waar ze bij horen, en medewerkers op naam; "Ab van Kreeft" vindt Ab bij Bouwbedrijf Kreeft. Gebruik dit '
            . 'zodra een vraag een klant of contactpersoon bij naam noemt en je het nummer nog niet hebt, want alle '
            . 'andere tools werken op id.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => [
                    'type' => 'integer',
                    'description' => 'Het klantnummer, als je dat al hebt — bijvoorbeeld omdat de gebruiker '
                        . 'een klant heeft aangewezen. Dan hoef je niet op naam te zoeken.',
                ],
                'city' => [
                    'type' => 'string',
                    'description' => 'Beperk tot klanten in deze plaats. Gebruik dit als er een plaats '
                        . 'genoemd wordt, in plaats van alles op te halen en zelf te filteren: dan komt '
                        . 'de gebruiker met een handvol treffers ook echt een keuze te zien.',
                ],
                'query' => [
                    'type' => 'string',
                    'description' => 'Deel van de naam, plaats, e-mailadres of telefoonnummer.',
                ],
            ],
            /** Either will do, and the tool says so itself when neither is given. */
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function authorize(User $user, array $arguments): bool
    {
        return $user->can('viewAny', Customer::class);
    }

    /** Eén zoekterm uit de vraag halen. Nauwelijks iets af te wegen. */
    public static function difficulty(): int
    {
        return 2;
    }

    public function requiresConfirmation(): bool
    {
        return false;
    }

    public static function availableTo(): array
    {
        return ToolProfile::all();
    }

    public function execute(ToolCall $call): ToolResult
    {
        /**
         * A number is the surest way in, and by this point in a conversation there
         * usually is one — somebody picked a customer and it came back as #1037.
         * Answered first, because searching for "1037" as text finds nothing and
         * reads as though the customer does not exist.
         */
        if ($id = $call->integerArgument('id')) {
            $found = Customer::query()
                ->whereKey($id)
                ->with('locations:id,customer_id,title,location_code,address,postal_code,city')
                ->get(['id', 'name', 'address', 'postal_code', 'city', 'email', 'phone']);

            return $found->isEmpty()
                ? ToolResult::notFound('Klant #' . $id)
                : $this->answerFor($call->user, $found, 'klant #' . $id);
        }

        $query = $call->stringArgument('query');
        $city = $call->stringArgument('city');
        $by_place_alone = blank($query) && filled($city) && mb_strlen($city) >= 2;

        /**
         * A place on its own is a question, not half of one. "Welke klanten zijn er
         * in Meteren" was refused three times in a row, each time asking for a name
         * the person had already said they did not have — which is the whole reason
         * they were asking.
         */
        if (!$by_place_alone && ($query === null || mb_strlen($query) < 2)) {
            return ToolResult::failed(
                'Geef een klantnummer, minimaal twee tekens om op te zoeken, of een plaats in city.'
            );
        }

        $limit = (int) config('assistant.max_results', 25);

        $like = $call->likeArgument('query');

        /**
         * "fysio waalkade" is how people name Fysiotherapie Waalkade: a piece of
         * each word. With more than one word, every word somewhere in the name,
         * place or address is a match too.
         */
        $words = $this->wordsOf($query);

        $matching = Customer::query()
            ->when(!$by_place_alone, fn ($q) => $q->where(fn ($inner) => $inner
                ->where('name', 'like', $like)
                ->orWhere('city', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('mobile', 'like', $like)
                ->when(count($words) > 1, fn ($any) => $any->orWhere(function ($every) use ($words) {
                    foreach ($words as $word) {
                        $every->where(fn ($either) => $either
                            ->where('name', 'like', SearchTerm::like($word))
                            ->orWhere('city', 'like', SearchTerm::like($word))
                            ->orWhere('address', 'like', SearchTerm::like($word)));
                    }
                }))))
            ->when(
                filled($city),
                fn ($q) => $q->where('city', 'like', $call->likeArgument('city'))
            );

        $customers = (clone $matching)
            ->orderBy('name')
            ->limit($limit)
            /**
             * The locations come too. A customer can have several sites, and a job
             * planned against the wrong one sends somebody to a real address that
             * happens to be the wrong building.
             */
            ->with('locations:id,customer_id,title,location_code,address,postal_code,city')
            ->get(['id', 'name', 'address', 'postal_code', 'city', 'email', 'phone']);

        $described = $by_place_alone ? 'plaats "' . $city . '"' : '"' . $query . '"';
        $contacts = $by_place_alone ? [[], false, []] : [...$this->contactsMatching($call), $this->staffMatching($call)];

        if ($customers->isEmpty()) {
            return ToolResult::ok(
                $this->withContacts(['customers' => [], 'note' => 'Geen klanten gevonden voor ' . $described . '.'], $contacts),
                'Geen klanten gevonden voor ' . $described . ($contacts[0] === [] && $contacts[2] === [] ? '.' : ', wel personen met die naam.'),
            );
        }

        /**
         * "Het contract van de linde" names Tandartspraktijk De Linde: it has the
         * words whole, where Van der Linden only has them inside a word. One
         * customer with the whole words is the one meant, not a choice.
         */
        $whole = $this->withWholeWords($customers, $query);

        if ($customers->count() > 1 && $whole->count() === 1) {
            $answer = $this->answerFor($call->user, $whole, $described, filled($city), contacts: $contacts);
            $others = $customers->count() - 1;

            return ToolResult::ok(
                [...$answer->content, 'note' => trim(($answer->content['note'] ?? '') . ' Alleen deze klant heeft "' . $query . '" als hele woorden; '
                    . $others . ' ' . ($others === 1 ? 'andere heeft' : 'andere hebben') . ' het alleen in een woord. Ga uit van deze.')],
                $answer->summary,
            );
        }

        $total = $this->howManyInAll($matching, $customers->count(), $limit);

        /** Only worth a query when there are too many to show and no place yet. */
        $per_place = $customers->count() > 8 && blank($city)
            ? (clone $matching)->reorder()->select('city')
                ->selectRaw('count(*) as found')
                ->groupBy('city')
                ->orderByDesc('found')
                ->limit(15)
                ->pluck('found', 'city')
                ->all()
            : null;

        return $this->answerFor($call->user, $customers, $described, filled($city), $total, $per_place, $contacts);
    }

    /**
     * The contact persons whose name, e-mail address or phone number matches,
     * with the customers they belong to; only for somebody who may read them.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool} the contacts, and whether there were more
     */
    private function contactsMatching(ToolCall $call): array
    {
        if (!$call->user->can('viewAny', Contact::class)) {
            return [[], false];
        }

        $like = $call->likeArgument('query');
        $words = $this->wordsOf($call->stringArgument('query'));

        /**
         * "Ab van Kreeft" is how people name a contact: the person, then the
         * company. With more than one word, every word has to be in the person's
         * name or in the name of a customer they belong to.
         */
        $found = Contact::query()
            ->where(fn ($q) => $q
                ->whereRaw("concat_ws(' ', first_name, last_name) like ?", [$like])
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('mobile', 'like', $like)
                ->when(count($words) > 1, fn ($q) => $q->orWhere(function ($every) use ($words) {
                    foreach ($words as $word) {
                        $every->where(fn ($either) => $either
                            ->whereRaw("concat_ws(' ', first_name, last_name) like ?", [SearchTerm::like($word)])
                            ->orWhereHas('customers', fn ($customer) => $customer->where('name', 'like', SearchTerm::like($word))));
                    }
                })))
            ->with('customers')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::MAX_CONTACTS + 1)
            ->get();

        $contacts = $found->take(self::MAX_CONTACTS)->map(fn (Contact $contact) => [
            'contact_id' => $contact->id,
            'name' => $contact->full_name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'mobile' => $contact->mobile,
            'customers' => $contact->customers->map(fn (Customer $customer) => [
                'customer_id' => $customer->id,
                'name' => $customer->name,
                'city' => $customer->city,
            ])->values()->all(),
        ])->values()->all();

        return [$contacts, $found->count() > self::MAX_CONTACTS];
    }

    /**
     * @param  Collection<int, Customer>  $customers
     * @return Collection<int, Customer>
     */
    private function withWholeWords(Collection $customers, ?string $query): Collection
    {
        $wanted = mb_strtolower(trim((string) $query));

        if (mb_strlen($wanted) < 2) {
            return collect();
        }

        $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($wanted, '/') . '(?![\p{L}\p{N}])/u';

        return $customers->filter(fn (Customer $customer) => preg_match($pattern, mb_strtolower((string) $customer->name)) === 1)->values();
    }

    /** @return array<int, string> the words of a search worth matching on their own */
    private function wordsOf(?string $query): array
    {
        return array_values(array_filter(
            preg_split('/\s+/', mb_strtolower(trim((string) $query))),
            fn (string $word) => mb_strlen($word) >= 2 && !in_array($word, self::JOINING_WORDS, true),
        ));
    }

    /**
     * The colleagues whose name matches, for somebody who may read users.
     *
     * "Bij wie moet Willems morgen zijn" names a monteur, but a search on
     * customers alone found two customers called Willems, and their buttons
     * became the question: the monteur was never on offer.
     *
     * @return array<int, array{user_id: int, name: string}>
     */
    private function staffMatching(ToolCall $call): array
    {
        return User::query()
            ->visibleTo($call->user)
            ->where('name', 'like', $call->likeArgument('query'))
            ->orderBy('name')
            ->limit(self::MAX_CONTACTS)
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['user_id' => $user->id, 'name' => $user->name])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  array{0: array<int, array<string, mixed>>, 1: bool, 2?: array<int, array<string, mixed>>}  $contacts
     * @return array<string, mixed>
     */
    private function withContacts(array $content, array $contacts): array
    {
        [$found, $more] = $contacts;
        $staff = $contacts[2] ?? [];

        if ($found !== []) {
            $content['contacts'] = $found;
            $content['note'] = trim(($content['note'] ?? '') . ' ' . self::CONTACTS_NOTE
                . ($more ? ' Er zijn meer dan ' . self::MAX_CONTACTS . ' contactpersonen; zoek preciezer.' : ''));
        }

        /**
         * A colleague of the same name makes the customers' buttons the wrong
         * question, so they are not offered: the model decides from the question
         * who is meant, and asks across both only when it cannot.
         */
        if ($staff !== []) {
            unset($content['choice']);
            $content['medewerkers'] = $staff;
            $content['note'] = trim(($content['note'] ?? '') . ' ' . self::STAFF_NOTE);
        }

        return $content;
    }

    /**
     * One shape for the answer, whether the customers were found by number or by
     * name. Built here because the locations and the choice that hangs off them
     * belong to the answer rather than to the way it was asked for.
     *
     * @param  Collection<int, Customer>  $customers
     */
    private function answerFor(
        User $user,
        Collection $customers,
        string $described,
        bool $place_already_given = false,
        ?int $total = null,
        ?array $counted_per_place = null,
        array $contacts = [[], false],
    ): ToolResult {
        $content = ['customers' => $customers->map(fn (Customer $customer) => [
            'customer_id' => $customer->id,
            'name' => $customer->name,
            'address' => $customer->address,
            'postal_code' => $customer->postal_code,
            'city' => $customer->city,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'locations' => $customer->locations->map(fn (Location $location) => [
                'location_id' => $location->id,
                'title' => $location->title,
                'code' => $location->location_code,
                'address' => $location->addressLine(),
            ])->all(),
        ])->all()];
        $content['customers'] = app(RecordReader::class)->alongside($content['customers'], $customers, $user);

        /**
         * One customer with more than one site is the next question, and it is
         * worth asking before anything gets planned: the address on the customer is
         * not necessarily where the work happens.
         */
        if ($customers->count() === 1 && $customers->first()->locations->count() > 1) {
            $sites = $this->choiceOf(
                $customers->first()->locations,
                'Op welke locatie van ' . $customers->first()->name . '?',
                'locatie',
                /** A location has its own page; hanging it off the customer's produced /customers/1911/7. */
                'locations',
                fn (Location $location) => trim(
                    ($location->title ?: $location->location_code ?: 'Locatie') . ' — ' . $location->addressLine(),
                    ' —'
                ),
            );

            if ($sites !== null) {
                $content['choice'] = $sites;
                $content['note'] = 'Deze klant heeft meerdere locaties en de gebruiker krijgt daar knoppen '
                    . 'voor te zien. Plan niets in en maak geen werkbon voordat duidelijk is welke locatie '
                    . 'het is; het adres van de klant is niet per se waar het werk gebeurt.';
            }
        }

        /**
         * Too many to choose between, and handing over the whole list is what lets
         * the narrowing happen out of sight: asked for a customer "iets met dijk"
         * it took twenty-five rows, picked out the three in Ede itself, and listed
         * them in prose where nothing could turn them into buttons.
         *
         * So a broad match comes back as a way to narrow instead. The next call
         * carries the place, returns a handful, and the choice offers itself.
         */
        $places = $this->choiceOfValues(
            $customers->pluck('city'),
            'In welke plaats?',
            'plaats',
        );

        if ($customers->count() > 8) {
            $found = $total ?? $customers->count();

            $content = [
                'customers' => [],
                'matches' => $found,
            ];

            /**
             * Counted over everything that matched, not over the handful that
             * fitted. Grouped on the loaded rows it said "Meteren: 25" for a
             * village with eighty, and that is the number a model reads out — the
             * honest total sat right beside it and lost.
             *
             * Left out entirely once a place is known, because then there is only
             * one and it is the one that was asked about.
             */
            if (!$place_already_given && $counted_per_place !== null) {
                $content['per_place'] = $counted_per_place;
            }

            /**
             * Asking for a place when the place was the question is the loop this
             * fell into: "welke klanten zijn er in Meteren" came back as "in welke
             * plaats?" three times over. With the place already given, the only
             * thing left to narrow by is the name — so that is what it asks for.
             */
            $content['note'] = $place_already_given
                ? 'Te veel klanten om iemand uit te laten kiezen, dus de regels zijn niet meegestuurd '
                    . '— noem er geen enkele bij naam. De plaats is al bekend, dus vraag om een deel '
                    . 'van de klantnaam en zoek opnieuw met city én query. Zeg er wel bij hoeveel het '
                    . 'er in die plaats zijn.'
                : 'Te veel klanten om iemand uit te laten kiezen, dus de regels zijn niet '
                    . 'meegestuurd — filter zelf niet op wat je niet hebt. Noemde de gebruiker een '
                    . 'plaats, zoek dan opnieuw met city erbij. Deed hij dat niet, vraag dan in welke '
                    . 'plaats, en gebruik daarvoor ask_which_one met de plaatsen hierboven.';

            /** Buttons only when there are few enough places for them to help. */
            if ($places !== null && !$place_already_given) {
                $content['choice'] = $places;
                $content['note'] .= ' De gebruiker krijgt hier al knoppen per plaats te zien; '
                    . 'som ze dan niet nog eens op.';
            }

            return ToolResult::ok(
                $this->withContacts($content, $contacts),
                $place_already_given
                    ? $found . ' klanten daar; een deel van de naam erbij maakt het een keuze.'
                    : $found . ' klanten gevonden; eerst de plaats kiezen.',
            );
        }

        /**
         * A few matches and no way to tell which was meant is a choice, and it is
         * offered from here rather than left to the model to think of. Asked the
         * same thing twice it offered buttons once and a bulleted list the next.
         */
        $choice = $this->choiceOf(
            $customers,
            'Welke klant bedoel je?',
            'klant',
            'customers',
            fn ($customer) => trim($customer->name . ' — ' . $customer->address . ', ' . $customer->city, ' —,'),
        );

        if ($choice !== null) {
            $content['choice'] = $choice;
            $content['note'] = 'De gebruiker krijgt hier knoppen voor te zien. Som ze niet nog eens op; '
                . 'zeg kort wat je vond en laat hem kiezen.';
        }

        return ToolResult::ok(
            $this->withContacts($content, $contacts),
            $customers->count() . ' klant(en) gevonden voor ' . $described . '.',
        );
    }
}
