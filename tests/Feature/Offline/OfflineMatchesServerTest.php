<?php

namespace Tests\Feature\Offline;

use App\Domain\Planning\Clock;
use App\Domain\ServiceOrders\DailyPhotos;
use App\Enums\DailyPhotosEnforcement;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\Material;
use App\Models\MaterialUnit;
use App\Models\MaterialUsageUnit;
use App\Models\Product;
use App\Models\Remark;
use App\Models\ServiceCheck;
use App\Models\ServiceCheckInstance;
use App\Models\ServiceCheckValue;
use App\Models\ServiceJob;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderTaskInstance;
use App\Models\Ticket;
use App\Models\User;
use App\Services\MateriableService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\AttachesPhotos;
use Tests\Concerns\BooksAppointments;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The server leads; the phone must come out the same.
 *
 * Without internet the phone shows a save by changing its stored copies of the
 * pages and answers the way the server would (`page()` and `response()` in
 * resources/js/Offline/routes.js). Each save that may wait is made here twice
 * on a werkbon with one of everything: for real on the server, and on the phone
 * by replay.spec.js, which lays it over the copies from before the save. Every
 * kept page and answer must then be the same on both sides, field by field.
 *
 * A controller that renames a prop, or a screen that starts sending a field
 * differently, fails this test, naming the page and the field. So does a route
 * in OFFLINE_ROUTES without a save here.
 *
 * What only one side can know is left out, by name, in SERVER_ONLY and
 * PHONE_ONLY. Something the save creates (a remark, a photo) is compared on the
 * fields the phone gives it: the screen shows only those until the save arrives.
 */
class OfflineMatchesServerTest extends TestCase
{
    use AttachesPhotos;
    use BooksAppointments;
    use CreatesAuthenticatedUsers;

    /** Fields the server writes and the phone cannot know before the save arrives. */
    private const SERVER_ONLY = [
        'updated_at' => 'the moment the server stores it',
        'flash' => 'the message after a save, shown once by the screen itself',
        'errors' => 'none after a save that went through',
        'nav' => 'the menu\'s counts, over every record the server has',
        'activities' => 'the trail the server writes about the save; the phone shows the save on the record itself',
        'next_service_date' => 'worked out by the server from the machine\'s interval and the outcome',
        'path' => 'where the server stores a photo; the phone shows it from local_url',
        'stock' => 'the count in stock, which others book from as well; the phone cannot know it until it is back online',
    ];

    /** Fields the phone adds to show that something is still waiting. */
    private const PHONE_ONLY = [
        'offline' => 'marks a record the phone made',
        'local_url' => 'a photo shown from the phone until it is uploaded',
    ];

    /** KEPT_PAGES and KEPT_RESPONSES in routes.js; the werkbon first, as the page on screen when a save is made. */
    private const KEPT_PAGES = ['/serviceorders/:id', '/servicejobs/:id', '/tickets/:id', '/planner'];

    private const KEPT_ANSWERS = ['/api/events', '/api/events/:id/execution', '/api/serviceorders/:id/event-widget'];

    private User $mechanic;

    /** @var array<string, int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        $this->werkbonWithOneOfEverything();
    }

    private function werkbonWithOneOfEverything(): void
    {
        Product::factory()->create();
        DailyPhotos::save(2, DailyPhotosEnforcement::everyone);

        $this->mechanic = $this->admin();
        $this->mechanic->update(['plannable' => true]);

        $order = ServiceOrder::factory()->create(['customer_id' => Customer::factory()->create()->id]);
        $asset = Asset::factory()->create(['customer_id' => $order->customer_id]);
        $job = ServiceJob::factory()->create(['asset_id' => $asset->id, 'service_order_id' => $order->id, 'completed_on' => null]);
        $check = ServiceCheck::factory()->create(['type' => 'checkgroup']);
        $values = ServiceCheckValue::factory()->count(2)->create(['service_check_id' => $check->id]);
        $instance = ServiceCheckInstance::create(['service_check_id' => $check->id, 'service_job_id' => $job->id]);
        $instance->values()->attach($values->first()->id);
        $ticket = Ticket::factory()->create(['asset_id' => $asset->id, 'service_order_id' => $order->id, 'status' => 'Open']);
        $task = ServiceOrderTaskInstance::create(['service_order_id' => $order->id, 'description' => 'Airco plaatsen']);
        $material = Material::create(['name' => 'Filter F7', 'code' => 'F7-100', 'stock' => 100, 'price' => 5]);
        $box = MaterialUnit::create([
            'material_id' => $material->id,
            'material_usage_unit_id' => MaterialUsageUnit::create(['name' => 'doos'])->id,
            'factor' => 12,
            'price' => 55,
        ]);
        $lines = app(MateriableService::class);

        $remarks = collect([$order, $ticket, $instance])->map(function ($record) {
            $remark = Remark::create(['content' => 'Filter vervangen', 'user_id' => $this->mechanic->id]);
            $record->remarks()->attach($remark->id, ['internal' => 0]);
            $this->photoOn($record);

            return $remark;
        });

        $event = $this->booked($this->mechanic, '09:00', '11:00', ['no_service_order' => false]);
        $event->serviceOrders()->attach($order->id);
        $this->travelTo($this->localAt('07:00'));

        $this->ids = [
            'serviceorders' => $order->id,
            'servicejobs' => $job->id,
            'servicecheckinstances' => $instance->id,
            'servicecheckvalues' => $values->last()->id,
            'tickets' => $ticket->id,
            'serviceordertaskinstances' => $task->id,
            'remarks' => $remarks->first()->id,
            'events' => $event->id,
            'customers' => $order->customer_id,
            'materials' => $material->id,
            'boxes' => $box->id,
            'orderline' => $lines->attach($order, $material, ['quantity' => 2]),
            'taskline' => $lines->attach($task, $material, ['quantity' => 1]),
            'ticketline' => $lines->attach($order, $material, ['quantity' => 1], null, $ticket),
            'orderfreeline' => $order->freeformMaterials()->create(['quantity' => 1, 'description' => 'Kabelbinders'])->id,
            'taskfreeline' => $task->freeformMaterials()->create(['quantity' => 4, 'description' => 'Pluggen'])->id,
        ];
    }

    /**
     * Every save that may wait, sent as its screen sends it. `files` are the
     * fields of the form that hold a photo; `prepare` puts the werkbon in the
     * state the save is made in.
     *
     * @return array<string, array{method: string, path: string, data: array<string, mixed>, files?: list<string>, prepare?: Closure}>
     */
    private function saves(): array
    {
        $order = $this->ids['serviceorders'];
        $today = Clock::today();
        $sign = 'data:image/png;base64,' . base64_encode('signature');
        $finished = fn () => ServiceJob::find($this->ids['servicejobs'])->update(['outcome' => 'Goedkeur', 'completed_on' => $today]);
        $closed_ticket = fn () => Ticket::find($this->ids['tickets'])->update(['status' => 'Gesloten']);
        $only_our_checkpoint = fn () => ServiceCheckInstance::where('service_job_id', $this->ids['servicejobs'])
            ->whereKeyNot($this->ids['servicecheckinstances'])->delete();
        $no_photos_asked = fn () => DailyPhotos::save(0, DailyPhotosEnforcement::everyone);
        $on_its_way = function () use ($no_photos_asked) {
            $no_photos_asked();
            $this->actingAs($this->mechanic)
                ->postJson($this->address('/api/events/:events/execution/transition'), ['status' => 'Gaande'])
                ->assertOk();
        };

        return [
            ...$this->materialLineSaves('serviceorders/:serviceorders', 'orderline', 'orderfreeline'),
            ...$this->materialLineSaves('serviceordertaskinstances/:serviceordertaskinstances', 'taskline', 'taskfreeline'),
            'werkbon materiaal geboekt per doos' => ['method' => 'post', 'path' => '/serviceorders/:serviceorders/materials/:materials', 'data' => [
                'quantity' => 2, 'unforseen' => false, 'material_unit_id' => $this->ids['boxes'],
            ]],
            'storing materiaal geboekt' => ['method' => 'post', 'path' => '/serviceorders/:serviceorders/materials/:materials', 'data' => [
                'quantity' => 2, 'unforseen' => false, 'ticket_id' => $this->ids['tickets'],
            ]],
            'storing vrije regel geboekt' => ['method' => 'post', 'path' => '/serviceorders/:serviceorders/freeform-materials', 'data' => [
                'quantity' => 1, 'unforseen' => true, 'description' => 'Pakking', 'ticket_id' => $this->ids['tickets'],
            ]],
            'storing materiaal aangepast' => ['method' => 'put', 'path' => '/serviceorders/:serviceorders/materials/:ticketline', 'data' => ['quantity' => 4]],
            'storing materiaal verwijderd' => ['method' => 'delete', 'path' => '/serviceorders/:serviceorders/materials/:ticketline', 'data' => []],
            'keurpunt' => ['method' => 'put', 'path' => '/servicecheckinstances/:servicecheckinstances', 'data' => [
                'values' => [$this->ids['servicecheckvalues']], 'description' => 'Lekt bij de koppeling', 'switch_state' => true,
            ]],
            'keuring' => ['method' => 'patch', 'path' => '/servicejobs/:servicejobs', 'data' => [
                'outcome' => 'Goedkeur', 'days_temporary_approval' => 0, 'completed_on' => $today, 'description' => 'In orde',
            ], 'prepare' => $only_our_checkpoint],
            'keuring heropend' => ['method' => 'post', 'path' => '/servicejobs/:servicejobs/clearcompletedon', 'data' => [], 'prepare' => $finished],
            'keuringen afgerond' => ['method' => 'post', 'path' => '/servicejobs/:servicejobs/bulk-complete', 'data' => [
                'outcome' => 'Afkeur', 'days_temporary_approval' => 0, 'completed_on' => $today, 'description' => 'Lekt',
            ], 'prepare' => $only_our_checkpoint],
            'serienummer' => ['method' => 'patch', 'path' => '/servicejobs/:servicejobs/serial', 'data' => ['serial_number' => 'SN-4471']],
            'taak afgevinkt' => ['method' => 'patch', 'path' => '/serviceordertaskinstances/:serviceordertaskinstances/toggle', 'data' => ['is_complete' => true]],
            'storing status' => ['method' => 'patch', 'path' => '/tickets/:tickets', 'data' => ['status' => 'In behandeling']],
            'storing gesloten' => ['method' => 'patch', 'path' => '/tickets/:tickets', 'data' => ['status' => 'Gesloten']],
            'storing heropend' => ['method' => 'patch', 'path' => '/tickets/:tickets', 'data' => ['status' => 'Open'], 'prepare' => $closed_ticket],
            'storing prioriteit' => ['method' => 'patch', 'path' => '/tickets/:tickets', 'data' => ['priority' => 'Hoog']],
            'storing omschrijving' => ['method' => 'patch', 'path' => '/tickets/:tickets', 'data' => ['description' => 'Ketel slaat af']],
            'werkbon werk klaar' => ['method' => 'patch', 'path' => '/serviceorders/:serviceorders', 'data' => [
                'customer_id' => $this->ids['customers'], 'work_completed' => true,
            ]],
            'werkbon getekend' => ['method' => 'patch', 'path' => '/serviceorders/:serviceorders', 'data' => [
                'customer_id' => $this->ids['customers'], 'signed_by' => 'J. de Vries', 'signature_base64' => $sign,
            ]],
            'opmerking' => ['method' => 'post', 'path' => '/remarks', 'data' => [
                'content' => 'Klant niet thuis', 'user_id' => $this->mechanic->id,
                'remarkable_type' => ServiceOrder::class, 'remarkable_id' => $order, 'internal' => false,
            ]],
            'opmerking via api' => ['method' => 'post', 'path' => '/api/remarks', 'data' => [
                'content' => 'Klant niet thuis', 'user_id' => $this->mechanic->id,
                'remarkable_type' => Ticket::class, 'remarkable_id' => $this->ids['tickets'], 'internal' => false,
            ]],
            'opmerking weg' => ['method' => 'delete', 'path' => '/remarks/:remarks', 'data' => []],
            'opmerking weg via api' => ['method' => 'delete', 'path' => '/api/remarks/:remarks', 'data' => []],
            'foto' => ['method' => 'post', 'path' => '/images', 'files' => ['images[0]'], 'data' => [
                'titles[0]' => 'Ketel', 'imageable_id' => $order, 'imageable_type' => ServiceOrder::class, 'internal' => '0',
            ]],
            'foto via api' => ['method' => 'post', 'path' => '/api/images', 'files' => ['images[0]'], 'data' => [
                'titles[0]' => 'Ketel', 'imageable_id' => $this->ids['tickets'], 'imageable_type' => Ticket::class, 'internal' => '0',
            ]],
            'tijden' => ['method' => 'patch', 'path' => '/api/events/:events/execution', 'prepare' => $no_photos_asked, 'data' => [
                'actual_start' => CarbonImmutable::now()->addHours(2)->utc()->format('Y-m-d H:i:s'),
                'actual_end' => CarbonImmutable::now()->addHours(4)->utc()->format('Y-m-d H:i:s'),
                'travel_time_minutes' => 20, 'actual_breaktime_minutes' => 0, 'signature_base64' => $sign,
            ]],
            'onderweg' => ['method' => 'post', 'path' => '/api/events/:events/execution/transition', 'data' => ['status' => 'Gaande']],
            'afgerond' => ['method' => 'post', 'path' => '/api/events/:events/execution/transition', 'prepare' => $on_its_way, 'data' => [
                'status' => 'Afgerond', 'signature_base64' => $sign,
            ]],
        ];
    }

    /**
     * The six saves on the material lines of the werkbon or of its task, as the
     * picker and the line lists send them.
     *
     * @return array<string, array{method: string, path: string, data: array<string, mixed>}>
     */
    private function materialLineSaves(string $owner, string $line, string $free_line): array
    {
        $base = '/' . $owner;

        return [
            $owner . ' materiaal geboekt' => ['method' => 'post', 'path' => $base . '/materials/:materials', 'data' => ['quantity' => 2, 'unforseen' => false]],
            $owner . ' materiaal aangepast' => ['method' => 'put', 'path' => $base . '/materials/:' . $line, 'data' => ['quantity' => 3]],
            $owner . ' materiaal onvoorzien' => ['method' => 'put', 'path' => $base . '/materials/:' . $line, 'data' => ['unforseen' => true]],
            $owner . ' materiaal verwijderd' => ['method' => 'delete', 'path' => $base . '/materials/:' . $line, 'data' => []],
            $owner . ' vrije regel geboekt' => ['method' => 'post', 'path' => $base . '/freeform-materials', 'data' => [
                'quantity' => 1, 'unforseen' => false, 'description' => 'Tyraps',
            ]],
            $owner . ' vrije regel aangepast' => ['method' => 'put', 'path' => $base . '/freeform-materials/:' . $free_line, 'data' => ['description' => 'Tyraps 200 mm']],
            $owner . ' vrije regel verwijderd' => ['method' => 'delete', 'path' => $base . '/freeform-materials/:' . $free_line, 'data' => []],
        ];
    }

    /**
     * The address with every :name filled in by the record of that kind, and
     * :id by the kind the address starts with. The week list is asked as the
     * phone planner asks it.
     */
    private function address(string $path): string
    {
        if ($path === '/api/events') {
            $monday = Clock::startOfLocalDay(Clock::today())->setTimezone(Clock::zone())->startOfWeek()->utc();

            return '/api/events?' . http_build_query([
                'start' => $monday->format('Y-m-d H:i:s'),
                'end' => $monday->addDays(7)->format('Y-m-d H:i:s'),
            ]);
        }

        $kind = explode('/', preg_replace('#^/api/#', '/', $path))[1];

        return preg_replace_callback('/:([a-z]+)/', fn ($name) => (string) $this->ids[$name[1] === 'id' ? $kind : $name[1]], $path);
    }

    private function plain(mixed $value): mixed
    {
        return json_decode(json_encode($value), true);
    }

    /**
     * Every kept page and answer as the server shows them now, each under its
     * address: what the phone keeps.
     *
     * @return array{pages: list<array{url: string, content: mixed}>, answers: list<array{url: string, content: mixed}>}
     */
    private function copies(): array
    {
        $this->actingAs($this->mechanic);
        $page = fn ($url) => $this->plain($this->get($url)->assertOk()->viewData('page')['props']);
        $answer = fn ($url) => $this->getJson($url)->assertOk()->json();
        $each = fn (array $paths, Closure $read) => array_map(fn ($path) => [
            'url' => $this->address($path),
            'content' => $read($this->address($path)),
        ], $paths);

        return ['pages' => $each(self::KEPT_PAGES, $page), 'answers' => $each(self::KEPT_ANSWERS, $answer)];
    }

    /**
     * Opening the times answer for the first time makes the person's row of
     * times. That is not any save's doing, so it happens before the first one.
     */
    private function openEverythingOnce(): void
    {
        $this->copies();
    }

    /**
     * The save as the phone sends it once there is internet again. A photo goes
     * in a form, where the field `images[0]` reaches the server as `images => [0 => file]`.
     */
    private function send(array $save, string $now): mixed
    {
        $headers = [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Offline-Save' => (string) Str::uuid(),
            'X-Offline-Performed-At' => $now,
        ];
        $url = $this->address($save['path']);
        $request = $this->actingAs($this->mechanic)->withHeaders($headers);

        if (empty($save['files'])) {
            $response = $request->json(strtoupper($save['method']), $url, $save['data']);
        } else {
            parse_str(http_build_query($save['data']), $form);
            foreach ($save['files'] as $field) {
                parse_str(http_build_query([$field => 'x']), $file);
                array_walk_recursive($file, fn (&$leaf) => $leaf = UploadedFile::fake()->image('ketel.jpg'));
                $form = array_replace_recursive($form, $file);
            }
            $response = $request->withHeader('Accept', 'application/json')->post($url, $form);
        }

        $this->flushHeaders();
        $this->assertLessThan(400, $response->status(), $save['method'] . ' ' . $url . ': ' . ($response->exception?->getMessage() ?? $response->getContent()));

        return $response->status() >= 300 ? null : $response->json();
    }

    public function test_every_save_that_may_wait_comes_out_on_the_phone_as_on_the_server(): void
    {
        $now = CarbonImmutable::now()->utc()->format('Y-m-d\TH:i:s.v\Z');
        $cases = [];
        $after = [];
        $this->openEverythingOnce();

        foreach ($this->saves() as $key => $save) {
            DB::beginTransaction();
            ($save['prepare'] ?? fn () => null)();

            $before = $this->copies();
            $answered = $this->send($save, $now);
            $after[$key] = [...$this->copies(), 'answered' => $answered];

            DB::rollBack();

            $cases[$key] = [
                'key' => $key,
                'method' => $save['method'],
                'url' => $this->address($save['path']),
                'data' => $save['data'],
                'files' => $save['files'] ?? [],
                'now' => $now,
                ...$before,
            ];
        }

        $phone = $this->replayedOnThePhone(array_values($cases));

        $this->assertEqualsCanonicalizing(
            ['pages' => $phone['kept']['pages'], 'answers' => $phone['kept']['answers']],
            ['pages' => self::KEPT_PAGES, 'answers' => self::KEPT_ANSWERS],
            'compare every page and answer the phone keeps: KEPT_PAGES and KEPT_ANSWERS here',
        );

        $uncovered = array_diff($phone['routes'], array_column($phone['results'], 'route'));
        $differences = array_map(fn ($route) => $route . ': no save in saves()', array_values($uncovered));

        foreach ($phone['results'] as $result) {
            $key = $result['key'];
            if (!$result['kept']) {
                $differences[] = $key . ': the phone does not keep this save';

                continue;
            }

            foreach (['pages', 'answers'] as $kind) {
                foreach ($after[$key][$kind] as $index => $copy) {
                    $differences = [...$differences, ...$this->differences(
                        $copy['content'],
                        $result[$kind][$index],
                        $cases[$key][$kind][$index]['content'],
                        $key . ' ' . $copy['url'],
                    )];
                }
            }

            if ($result['answered'] !== null) {
                $differences = [...$differences, ...$this->answerDifferences($after[$key]['answered'], $result['answered'], $key . ' answer')];
            }
        }

        $this->assertSame([], $differences, 'the phone shows these saves differently from the server');
    }

    /** @return array{routes: list<string>, results: list<array<string, mixed>>} */
    private function replayedOnThePhone(array $cases): array
    {
        $in = tempnam(sys_get_temp_dir(), 'offline-replay-in');
        $out = tempnam(sys_get_temp_dir(), 'offline-replay-out');
        file_put_contents($in, json_encode($cases));

        $run = Process::path(base_path())
            ->timeout(180)
            ->env(['OFFLINE_REPLAY_IN' => $in, 'OFFLINE_REPLAY_OUT' => $out])
            ->run([base_path('node_modules/.bin/vitest'), 'run', 'resources/js/Offline/__tests__/replay.spec.js']);

        $this->assertTrue($run->successful(), $run->output() . $run->errorOutput());
        $phone = json_decode(file_get_contents($out), true);
        unlink($in);
        unlink($out);

        return $phone;
    }

    /**
     * Where the phone's copy differs from the server's. `$before` is the same
     * thing before the save, to tell a record that was there from one the save
     * made; null inside something the save made.
     *
     * @return list<string>
     */
    private function differences(mixed $server, mixed $phone, mixed $before, string $where): array
    {
        if (!is_array($server) || !is_array($phone)) {
            return $this->same($server, $phone) ? [] : [$where . ': server ' . json_encode($server) . ', phone ' . json_encode($phone)];
        }

        if (array_is_list($server) && array_is_list($phone) && $this->isListOfRecords([...$server, ...$phone])) {
            return $this->listDifferences($server, $phone, is_array($before) ? $before : null, $where);
        }

        $differences = [];
        foreach (array_unique([...array_keys($server), ...array_keys($phone)]) as $key) {
            if (isset(self::SERVER_ONLY[$key]) || isset(self::PHONE_ONLY[$key])) {
                continue;
            }

            $path = $where . '.' . $key;
            $on_server = array_key_exists($key, $server);
            $on_phone = array_key_exists($key, $phone);

            if ($on_server && !$on_phone) {
                if ($before !== null) {
                    $differences[] = $path . ': only on the server';
                }

                continue;
            }

            if (!$on_server) {
                $differences[] = $path . ': only on the phone';

                continue;
            }

            $differences = [...$differences, ...$this->differences($server[$key], $phone[$key], $this->beforeOf($before, $key), $path)];
        }

        return $differences;
    }

    /**
     * The field as it was before the save. Null when the save made it: inside
     * something new, or where there was nothing.
     */
    private function beforeOf(mixed $before, string|int $key): mixed
    {
        if (!is_array($before)) {
            return null;
        }

        return array_key_exists($key, $before) ? $before[$key] : [];
    }

    /** What the phone answers in the server's place, compared as records the save made: by order, without their ids. */
    private function answerDifferences(mixed $server, mixed $phone, string $where): array
    {
        if ($server === null) {
            return [$where . ': the server answers with a redirect, the phone with ' . json_encode($phone)];
        }

        $as_list = fn ($answer) => is_array($answer) && array_is_list($answer) ? $answer : [$answer];
        if (!$this->isListOfRecords([...$as_list($server), ...$as_list($phone)])) {
            return $this->differences($server, $phone, [], $where);
        }

        return $this->listDifferences($as_list($server), $as_list($phone), [], $where);
    }

    /**
     * Which record an item in a list is: its own id, or for a record booked
     * through a link, such as a material on a werkbon, the link's id, as the
     * same material can be on it twice.
     */
    private function identity(array $item): string
    {
        return (string) ($item['pivot']['id'] ?? $item['id'] ?? '');
    }

    private function isListOfRecords(array $items): bool
    {
        return $items !== [] && collect($items)->every(fn ($item) => is_array($item) && array_key_exists('id', $item));
    }

    /**
     * Records that were there are paired by id; records the save made, by order,
     * as the phone gives them an id of its own.
     */
    private function listDifferences(array $server, array $phone, ?array $before, string $where): array
    {
        $existing = $before === null ? [] : array_map($this->identity(...), array_values(array_filter($before, 'is_array')));
        $was = fn ($id) => collect($before ?? [])->first(fn ($item) => is_array($item) && $this->identity($item) === $id);
        $made = fn ($items) => array_values(array_filter($items, fn ($item) => !in_array($this->identity($item), $existing, true)));
        $kept = fn ($items) => collect($items)->filter(fn ($item) => in_array($this->identity($item), $existing, true))->keyBy($this->identity(...));

        $differences = [];
        $on_server = $kept($server);
        $on_phone = $kept($phone);

        foreach ($on_server->keys()->merge($on_phone->keys())->unique() as $id) {
            $path = $where . '[id ' . $id . ']';
            if (!$on_phone->has($id)) {
                $differences[] = $path . ': still on the server, gone on the phone';
            } elseif (!$on_server->has($id)) {
                $differences[] = $path . ': gone on the server, still on the phone';
            } else {
                $differences = [...$differences, ...$this->differences($on_server[$id], $on_phone[$id], $was($id), $path)];
            }
        }

        $new_on_server = $made($server);
        $new_on_phone = $made($phone);
        if (count($new_on_server) !== count($new_on_phone)) {
            return [...$differences, $where . ': ' . count($new_on_server) . ' new on the server, ' . count($new_on_phone) . ' on the phone'];
        }

        foreach ($new_on_server as $index => $item) {
            unset($item['id'], $item['pivot']['id'], $new_on_phone[$index]['id'], $new_on_phone[$index]['pivot']['id']);
            $differences = [...$differences, ...$this->differences($item, $new_on_phone[$index], null, $where . '[new ' . $index . ']')];
        }

        return $differences;
    }

    /** The same value as a screen reads it: 1 and true, '5' and 5, one moment written two ways. */
    private function same(mixed $server, mixed $phone): bool
    {
        if ($server === $phone) {
            return true;
        }

        if (is_bool($server) || is_bool($phone)) {
            $yes_or_no = fn ($value) => in_array($value, [true, 1, '1'], true) ? 'yes' : (in_array($value, [false, 0, '0'], true) ? 'no' : 'neither');

            return $yes_or_no($server) !== 'neither' && $yes_or_no($server) === $yes_or_no($phone);
        }

        if (is_numeric($server) && is_numeric($phone)) {
            return (float) $server === (float) $phone;
        }

        $moment = '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}|$)/';
        if (is_string($server) && is_string($phone) && preg_match($moment, $server) && preg_match($moment, $phone)) {
            return CarbonImmutable::parse($server)->equalTo(CarbonImmutable::parse($phone));
        }

        return false;
    }
}
