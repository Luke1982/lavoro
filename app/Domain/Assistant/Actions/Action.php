<?php

namespace App\Domain\Assistant\Actions;

use App\Domain\Assistant\Reading\RecordKinds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;

/**
 * Something a person can do on a screen that saves: one route of the app, read
 * from the code itself, never from a list kept beside it.
 *
 * An action is every route of the signed-in app that changes something (POST,
 * PUT, PATCH or DELETE) and whose controller takes a form request: the form
 * says who may do it (authorize) and what it accepts (rules), so there is
 * nothing for the assistant to know that the code does not already say. A route
 * added next month is an action next month. Left out, by what they are: routes
 * outside the signed-in app (the login screens, MajorLabel's own panel, links
 * customers use from an e-mail), routes without a form, the assistant's own
 * controllers, which it has no reason to call, and a route its controller marks
 * as only the browser's own business (NotForTheAssistant).
 *
 * The assistant runs an action through the route itself (RouteRunner): the
 * same middleware, form request, policy, controller and signals as the click.
 */
final class Action
{
    private const CHANGING = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** A controller method's first word as a person says it; anything else is spelled out as written. */
    private const VERBS = [
        'store' => 'aanmaken',
        'create' => 'aanmaken',
        'update' => 'wijzigen',
        'destroy' => 'verwijderen',
        'delete' => 'verwijderen',
        'remove' => 'verwijderen',
        'attach' => 'koppelen',
        'link' => 'koppelen',
        'detach' => 'ontkoppelen',
        'unlink' => 'ontkoppelen',
        'restore' => 'terugzetten',
        'duplicate' => 'kopiëren',
        'copy' => 'kopiëren',
        'send' => 'versturen',
        'email' => 'mailen',
        'mail' => 'mailen',
        'upload' => 'uploaden',
        'import' => 'importeren',
        'move' => 'verplaatsen',
        'sync' => 'bijwerken',
        'toggle' => 'omzetten',
        'reorder' => 'herordenen',
        'cancel' => 'annuleren',
        'close' => 'sluiten',
        'reopen' => 'heropenen',
        'approve' => 'goedkeuren',
        'complete' => 'afronden',
        'generate' => 'genereren',
        'fetch' => 'ophalen',
    ];

    /** @var array<string, self>|null */
    private static ?array $all = null;

    /**
     * @param  class-string<FormRequest>  $request
     * @param  array<string, class-string<Model>|null>  $parameters  route parameter => the model it binds, or null for a plain value
     */
    private function __construct(
        public readonly string $name,
        public readonly string $method,
        public readonly string $uri,
        public readonly string $request,
        public readonly string $controller_method,
        public readonly array $parameters,
    ) {}

    /** @return array<string, self> */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $actions = [];

        foreach (Routes::getRoutes() as $route) {
            $action = self::from($route);

            if ($action !== null) {
                $actions[$action->name] = $action;
            }
        }

        ksort($actions);

        return self::$all = $actions;
    }

    public static function named(?string $name): ?self
    {
        return $name === null ? null : self::all()[trim($name)] ?? null;
    }

    /**
     * The actions whose name starts the same way, for when the model asked for
     * one that does not exist.
     *
     * @return array<int, string>
     */
    public static function near(string $name): array
    {
        $prefix = explode('.', trim($name))[0];

        return array_values(array_filter(array_keys(self::all()), fn (string $known) => str_starts_with($known, $prefix . '.')));
    }

    /**
     * Every action as one line per screen, with the parameters each needs:
     * "serviceorders: store, update{serviceorder}, destroy{serviceorder}". For
     * the overview the assistant gets with every question.
     */
    public static function overview(): string
    {
        $grouped = [];

        foreach (self::all() as $name => $action) {
            [$group, $rest] = str_contains($name, '.') ? explode('.', $name, 2) : [$name, ''];
            $grouped[$group][] = ($rest === '' ? $name : $rest)
                . ($action->parameters === [] ? '' : '{' . implode(',', array_keys($action->parameters)) . '}');
        }

        return implode("\n", array_map(fn (string $group, array $names) => '- ' . $group . ': ' . implode(', ', $names), array_keys($grouped), $grouped));
    }

    /** The record the action is about, by its last bound parameter: the task of a werkbon's task. */
    public function subjectParameter(): ?string
    {
        $bound = array_keys(array_filter($this->parameters));

        return $bound === [] ? null : end($bound);
    }

    /** Whether it changes a record that is already there, so a field left out keeps the record's own value. */
    public function changesARecord(): bool
    {
        return $this->subjectParameter() !== null
            && ($this->controller_method === 'update' || in_array($this->method, ['PUT', 'PATCH'], true));
    }

    /** Whether the record it is about is gone after it. */
    public function removes(): bool
    {
        return $this->method === 'DELETE' || $this->controller_method === 'destroy';
    }

    /** What it does, in a word or two: "wijzigen", "ontkoppelen asset", "mailen pdf". */
    public function verb(): string
    {
        $words = explode(' ', Str::lower(Str::headline($this->controller_method)));
        $verb = self::VERBS[$words[0]] ?? null;

        return $verb === null ? implode(' ', $words) : trim($verb . ' ' . implode(' ', array_slice($words, 1)));
    }

    /** The kind of record the action is about: its subject's, the screen's it belongs to, or the table its path is named after. */
    public function noun(): string
    {
        $subject = $this->subjectParameter();

        if ($subject !== null) {
            return RecordKinds::noun($this->parameters[$subject]);
        }

        $path = explode('/', $this->uri)[0];
        $kind = RecordKinds::SCREENS[$path]['kind'] ?? collect(array_keys(RecordKinds::readable()))
            ->first(fn (string $class) => (new $class)->getTable() === $path);

        return $kind === null ? '' : RecordKinds::noun($kind);
    }

    /**
     * Whether the assistant may go through this route at all: one of the
     * signed-in app's, handled by a controller method, not the assistant's own
     * and not marked as only the browser's business. What an action may do and
     * what a page shows is then the route's own business.
     */
    public static function reachable(Route $route): bool
    {
        $uses = $route->getActionName();

        if (!str_contains($uses, '@') || !in_array('auth', $route->gatherMiddleware(), true)) {
            return false;
        }

        [$controller, $controller_method] = explode('@', $uses, 2);

        return method_exists($controller, $controller_method)
            && !str_starts_with(class_basename($controller), 'Assistant')
            && (new \ReflectionMethod($controller, $controller_method))->getAttributes(NotForTheAssistant::class) === [];
    }

    private static function from(Route $route): ?self
    {
        $methods = array_values(array_intersect(self::CHANGING, $route->methods()));
        $name = $route->getName();

        if ($methods === [] || $name === null || !self::reachable($route)) {
            return null;
        }

        [$controller, $controller_method] = explode('@', $route->getActionName(), 2);
        $reflection = new \ReflectionMethod($controller, $controller_method);

        $request = null;
        $types = [];

        foreach ($reflection->getParameters() as $parameter) {
            $type = $parameter->getType();
            $class = $type instanceof \ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;

            if ($class !== null && is_subclass_of($class, FormRequest::class)) {
                $request ??= $class;
            }

            $types[$parameter->getName()] = $class !== null && is_subclass_of($class, Model::class) ? $class : null;
        }

        if ($request === null) {
            return null;
        }

        $parameters = [];

        foreach ($route->parameterNames() as $parameter) {
            $parameters[$parameter] = $types[$parameter] ?? null;
        }

        return new self($name, $methods[0], $route->uri(), $request, $controller_method, $parameters);
    }
}
