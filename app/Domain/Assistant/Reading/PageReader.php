<?php

namespace App\Domain\Assistant\Reading;

use App\Domain\Assistant\Actions\Action;
use App\Domain\Assistant\Actions\RouteRunner;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Inertia\Inertia;
use Throwable;

/**
 * A page of Lavoro as the person sees it: the assistant sees what the user sees.
 *
 * The page is opened through its own route as the person (RouteRunner::open), so
 * what comes back is what their screen gets, decided by the same form request,
 * policy and controller: a chapter only some people get is only in theirs, and
 * a chapter added to a page next month is in it next month, without anything
 * here knowing about it. Only the routes an action may also go through are
 * opened (Action::reachable), and only a page comes back: a download or a
 * redirect out of the app is refused.
 *
 * What every page shares (who is logged in, the menu's counters) is left out;
 * what a module adds to the page is its content and stays. Long lists are cut,
 * and the cut says how many more there are.
 */
final class PageReader
{
    /** What every page is sent that is still this page's own content. */
    private const KEPT_SHARED = ['moduleBlocks'];

    /** How large the page may be as JSON, so it does not bury the question it was opened for. */
    private const LARGEST = 60000;

    /** A list is never cut shorter than this. */
    private const SHORTEST_LIST = 10;

    /** A text longer than this (a long remark, a pasted mail) is cut. */
    private const LONGEST_TEXT = 1500;

    /** How many redirects within the app are followed, as a browser would. */
    private const REDIRECTS = 3;

    public function __construct(private readonly RouteRunner $runner) {}

    /**
     * The page at $address for $user, or the reason it cannot be read. A
     * redirect within the app is followed, as the browser would, and the page
     * it ends on says its own address.
     *
     * @return array<string, mixed>|string
     */
    public function read(string $address, User $user): array|string
    {
        $path = $this->pathOf($address);

        if ($path === null) {
            return 'Geef het adres van een pagina in Lavoro, zoals /products/20.';
        }

        for ($redirects = 0; $redirects <= self::REDIRECTS; $redirects++) {
            if (!$this->reachable($path)) {
                return 'Deze pagina kan de assistent niet openen.';
            }

            [$response, $flashed] = $this->runner->open($path, $user);
            $onward = $response->headers->get('X-Inertia-Location') ?? ($response->isRedirection() ? $response->headers->get('Location') : null);

            if ($onward !== null) {
                if (($refusal = $this->sentBackWith($flashed)) !== null) {
                    return $refusal;
                }

                $path = $this->pathOf($onward);

                if ($path === null) {
                    return 'Deze pagina stuurt door naar een adres buiten Lavoro.';
                }

                continue;
            }

            return match (true) {
                $response->getStatusCode() === 403 => 'Deze gebruiker mag deze pagina niet openen.',
                $response->getStatusCode() === 404 => 'Die pagina bestaat niet (meer).',
                $response->isServerError() => 'Deze pagina liep vast bij het openen.',
                !$response->isOk() || !$response->headers->has('X-Inertia') => 'Op dit adres staat geen pagina die de assistent kan lezen.',
                default => $this->pageOf(json_decode((string) $response->getContent(), true) ?: [], $path),
            };
        }

        return 'Deze pagina blijft doorsturen.';
    }

    /**
     * The path and query of an address in this app, given with or without its
     * own host; null for an address elsewhere or without a path.
     */
    private function pathOf(string $address): ?string
    {
        $parts = parse_url(trim($address));

        if ($parts === false || trim($parts['path'] ?? '') === '' || (isset($parts['host']) && $parts['host'] !== app('request')->getHost())) {
            return null;
        }

        return '/' . ltrim($parts['path'], '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /**
     * What a page that refuses says when it sends the person back to where they
     * came from: its error, or what is wrong with the address's query. The
     * screen shows that message over the page they were on, so the page that
     * redirect leads to is not this one, and is not read in its place.
     *
     * @param  array<string, mixed>  $flashed
     */
    private function sentBackWith(array $flashed): ?string
    {
        $errors = ($flashed['errors'] ?? null) instanceof ViewErrorBag ? $flashed['errors']->getBag('default')->all() : [];
        $said = implode(' ', array_filter([$flashed['error'] ?? null, ...$errors], is_string(...)));

        return $said === '' ? null : 'Lavoro opent deze pagina niet: ' . $said;
    }

    private function reachable(string $path): bool
    {
        try {
            return Action::reachable(app('router')->getRoutes()->match(Request::create($path, 'GET')));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $page  Inertia's page: component, props, url
     * @return array<string, mixed>
     */
    private function pageOf(array $page, string $path): array
    {
        $shared = array_diff(array_keys(Inertia::getShared()), self::KEPT_SHARED);
        $props = array_diff_key((array) ($page['props'] ?? []), array_flip($shared));

        [$data, $cut] = $this->fitted($props);

        return array_filter([
            'pagina' => $page['component'] ?? null,
            'adres' => $path,
            'gegevens' => $data,
            'let_op' => $cut ? 'De langste lijsten zijn ingekort, meestal keuzelijsten van het scherm; "… en nog" zegt hoeveel er meer zijn.' : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * The page's own data made to fit: long texts cut, files named rather than
     * sent, and while it is too large the largest list halved, never below
     * SHORTEST_LIST items. The largest is nearly always a catalogue the page
     * sends for a picker (every material, every product), so the record's own
     * lists stay whole. A cut list ends with how many more there are.
     *
     * A list is always larger than any list inside it, so it is cut first and
     * is at most SHORTEST_LIST long before anything inside it is: no list is
     * ever cut away under a list that was already cut, and the paths noted
     * in $counts still lead to their lists when the ends are written.
     *
     * @param  array<string, mixed>  $props
     * @return array{0: array<string, mixed>, 1: bool} the data, and whether a list was cut
     */
    private function fitted(array $props): array
    {
        $props = $this->withoutLongTexts($props);
        $counts = [];

        while (strlen((string) json_encode($props)) > self::LARGEST && ($path = $this->largestList($props)) !== null) {
            $list = &self::at($props, $path);
            $counts[json_encode($path)] ??= count($list);
            $list = array_slice($list, 0, max(self::SHORTEST_LIST, intdiv(count($list), 2)));
            unset($list);
        }

        foreach ($counts as $path => $count) {
            $list = &self::at($props, json_decode($path, true));
            $list[] = '… en nog ' . ($count - count($list));
            unset($list);
        }

        return [$props, $counts !== []];
    }

    /**
     * The keys leading to the largest list that may still be cut, or null.
     *
     * @param  array<int|string, mixed>  $value
     * @return array<int, int|string>|null
     */
    private function largestList(array $value): ?array
    {
        $largest = null;
        $size = 0;

        $walk = function (array $node, array $path) use (&$walk, &$largest, &$size) {
            if (array_is_list($node) && count($node) > self::SHORTEST_LIST && ($length = strlen((string) json_encode($node))) > $size) {
                [$largest, $size] = [$path, $length];
            }

            foreach ($node as $key => $child) {
                if (is_array($child)) {
                    $walk($child, [...$path, $key]);
                }
            }
        };

        $walk($value, []);

        return $largest;
    }

    /**
     * @param  array<int|string, mixed>  $value
     * @param  array<int, int|string>  $path
     */
    private static function &at(array &$value, array $path): mixed
    {
        $node = &$value;

        foreach ($path as $key) {
            $node = &$node[$key];
        }

        return $node;
    }

    /** Every text in $value no longer than LONGEST_TEXT, and a file in it named rather than sent. */
    private function withoutLongTexts(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->withoutLongTexts($item), $value);
        }

        if (!is_string($value)) {
            return $value;
        }

        $value = Fields::withoutFileData($value);

        return mb_strlen($value) > self::LONGEST_TEXT ? mb_substr($value, 0, self::LONGEST_TEXT) . '…' : $value;
    }
}
