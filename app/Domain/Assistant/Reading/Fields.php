<?php

namespace App\Domain\Assistant\Reading;

use App\Exceptions\Refusal;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Which columns of one kind one person may read, and what they mean.
 *
 * The same maps the timeline uses decide it, so a field the timeline hides from
 * somebody is a field the assistant cannot read, count or filter on for them:
 *
 * - a password, a token and anything stored encrypted is never read, whatever
 *   permission someone holds;
 * - a column in `$activity_permissions` needs that permission, whether or not the
 *   model also lists it in `$hidden` (that only keeps it out of JSON that travels
 *   to pages without the check);
 * - any other column in `$hidden` is never read;
 * - a foreign key is named through `$activity_relations`.
 */
final class Fields
{
    private const NUMERIC = ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'numeric', 'float', 'double', 'real'];

    private const NEVER = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** The columns a record goes by, in this order: a column of just that names the record itself. */
    public const NAME_COLUMNS = ['name', 'title', 'number', 'subject'];

    /** @var array<string, bool> */
    private static array $returns_a_relation = [];

    /** @var array<string, Measure>|null */
    private ?array $measures = null;

    /** @var array<string, State>|null */
    private ?array $states = null;

    private Model $model;

    /** @param  class-string<Model>  $class */
    public function __construct(public readonly string $class, private readonly User $user)
    {
        $this->model = new $class;
    }

    /**
     * Every column of the table with its database type.
     *
     * @return array<string, string>
     */
    public function columns(): array
    {
        return app(TableColumns::class)->of($this->model->getConnectionName(), $this->model->getTable());
    }

    /** Whether the column is unique on its own, so that grouping on it gives one group per record. */
    public function isUnique(string $column): bool
    {
        return in_array($column, app(TableColumns::class)->uniqueOf($this->model->getConnectionName(), $this->model->getTable()), true);
    }

    /**
     * The columns this person may read, and the measures (worked-out fields such
     * as a werkbon's planned hours) and states (a contract's status) after them.
     *
     * @return array<int, string>
     */
    public function readable(): array
    {
        return array_values(array_filter(
            [...array_keys($this->columns()), ...array_keys($this->measures()), ...array_keys($this->states())],
            fn (string $column) => $this->refusal($column) === null,
        ));
    }

    /**
     * The measures the kind declares (Measure), by name.
     *
     * @return array<string, Measure>
     */
    public function measures(): array
    {
        return $this->measures ??= Measure::forKind($this->class);
    }

    public function isMeasure(string $name): bool
    {
        return !isset($this->columns()[$name]) && isset($this->measures()[$name]);
    }

    public function measure(string $name): Measure
    {
        return $this->measures()[$name];
    }

    /**
     * The states the kind declares (State), by name.
     *
     * @return array<string, State>
     */
    public function states(): array
    {
        return $this->states ??= State::forKind($this->class);
    }

    public function isState(string $name): bool
    {
        return !isset($this->columns()[$name]) && isset($this->states()[$name]);
    }

    public function state(string $name): State
    {
        return $this->states()[$name];
    }

    /**
     * The field a word stands for: the field itself, or the one whose label it
     * is ("Plaats" for city, "naam" for the name column), else the word as given
     * so the refusal can say what there is. A relation keeps its name: "product"
     * on a machine is the product, not the product_id its label is "Product" of. Shown a list in Dutch, the model
     * filtered roles on "naam" twenty times and was refused twenty times.
     */
    public function columnFor(string $word): string
    {
        if (isset($this->columns()[$word]) || $this->isMeasure($word) || $this->isState($word) || self::relationOf($this->class, $word) !== null) {
            return $word;
        }

        $wanted = mb_strtolower(trim($word));

        foreach ($this->readable() as $column) {
            if (mb_strtolower($this->label($column)) === $wanted || mb_strtolower($column) === $wanted) {
                return $column;
            }
        }

        if (in_array($wanted, ['naam', 'titel', 'nummer', 'onderwerp'], true)) {
            return collect(self::NAME_COLUMNS)->first(fn (string $column) => isset($this->columns()[$column]) && $this->refusal($column) === null) ?? $word;
        }

        return $word;
    }

    /** What a text search never looks in: how to reach somebody, keys, codes for machines. */
    private const NOT_SEARCHED = '/(email|phone|mobile|iban|bic|token|password|secret|url|signature|base64|_type$|_id$|uuid|hash|path|mime|color|colour|icon|google|ical|_ip$)/';

    /**
     * The text fields a word is looked for in: every readable column that holds
     * text (names, numbers, omschrijvingen), except the ones above. Derived, not
     * declared, so a new kind is searchable the day it becomes readable.
     *
     * @return array<int, string>
     */
    public function searchable(): array
    {
        return array_values(array_filter(
            array_keys($this->columns()),
            fn (string $column) => in_array($this->columns()[$column], ['varchar', 'char', 'text', 'mediumtext', 'longtext', 'tinytext'], true)
                && !preg_match(self::NOT_SEARCHED, $column)
                && $this->refusal($column) === null,
        ));
    }

    /** Null when the column may be read, otherwise why not, in words the model can act on. */
    public function refusal(string $column): ?string
    {
        $noun = RecordKinds::noun($this->class);

        if ($this->isState($column)) {
            return null;
        }

        if ($this->isMeasure($column)) {
            $permission = $this->measure($column)->permission;

            return $permission === null || $this->user->hasPermission($permission)
                ? null
                : 'Het veld "' . $column . '" van een ' . $noun . ' mag deze gebruiker niet zien.';
        }

        if (!isset($this->columns()[$column]) && self::relationOf($this->class, $column) !== null) {
            return '"' . $column . '" is een relatie van een ' . $noun . ', geen veld: gebruik {"has": "' . $column
                . '", "where": [...]} voor een voorwaarde op die records, of "' . $column . '" in group of columns.';
        }

        if (!isset($this->columns()[$column])) {
            $toward = Paths::toward($this->class, $column, $this->user);

            return 'Een ' . $noun . ' heeft geen veld "' . $column . '". '
                . ($toward ?? 'Velden: ' . implode(', ', $this->readable()) . '.');
        }

        if (!in_array($column, ['id', 'name'], true) && RecordKinds::namesOnly($this->class, $this->user)) {
            return 'Van een ' . $noun . ' mag deze gebruiker alleen de naam zien.';
        }

        $unreadable = 'Het veld "' . $column . '" van een ' . $noun . ' is niet te lezen.';

        if (in_array($column, self::NEVER, true) || $this->isEncrypted($column)) {
            return $unreadable;
        }

        $permission = $this->permissionFor($column);

        if ($permission !== null) {
            return $this->user->hasPermission($permission)
                ? null
                : 'Het veld "' . $column . '" van een ' . $noun . ' mag deze gebruiker niet zien.';
        }

        return in_array($column, $this->model->getHidden(), true) ? $unreadable : null;
    }

    public function check(string $column): void
    {
        if (($refusal = $this->refusal($column)) === null) {
            return;
        }

        throw $this->isClosedByPermission($column) ? new ClosedToThisPerson($refusal) : new Refusal($refusal);
    }

    /** Whether the column is there to be read, only not by this person. */
    private function isClosedByPermission(string $column): bool
    {
        $permission = isset($this->columns()[$column]) ? $this->permissionFor($column) : null;

        return $permission !== null && !$this->user->hasPermission($permission);
    }

    /** Hidden columns this person may read after all, because their permission says so. */
    public function unlockedHidden(): array
    {
        return array_values(array_filter(
            $this->model->getHidden(),
            fn (string $column) => $this->permissionFor($column) !== null && $this->refusal($column) === null,
        ));
    }

    public function type(string $column): string
    {
        if ($this->isState($column)) {
            return 'text';
        }

        if ($this->isMeasure($column)) {
            return 'number';
        }

        $cast = $this->model->getCasts()[$column] ?? null;

        if (in_array($cast, ['bool', 'boolean'], true)) {
            return 'boolean';
        }

        $type = $this->columns()[$column] ?? 'varchar';

        return match (true) {
            $type === 'date' => 'date',
            in_array($type, ['datetime', 'timestamp'], true) => 'moment',
            in_array($type, self::NUMERIC, true) => 'number',
            default => 'text',
        };
    }

    /** The readable name of a column, as the timeline labels it. */
    public function label(string $column): string
    {
        if ($this->isState($column)) {
            return $this->state($column)->label;
        }

        if ($this->isMeasure($column)) {
            return $this->measure($column)->label;
        }

        return $this->map('activity_labels')[$column] ?? str_replace('_', ' ', $column);
    }

    /**
     * The columns the timeline has a name for and this person may read: the
     * fields that mean something to people, as opposed to keys and bookkeeping.
     *
     * @return array<int, string>
     */
    public function labelled(): array
    {
        return array_values(array_filter(
            [...array_keys($this->map('activity_labels')), ...array_keys($this->measures()), ...array_keys($this->states())],
            fn (string $column) => (isset($this->columns()[$column]) || $this->isMeasure($column) || $this->isState($column)) && $this->refusal($column) === null,
        ));
    }

    /** Whether the timeline shows this column as an amount in euros (`$activity_formats`: `[Money::class, 'euros']`). */
    public function isEuros(string $column): bool
    {
        $source = $this->map('activity_formats')[$column] ?? null;

        return is_array($source) && array_values($source) === [Money::class, 'euros'];
    }

    /**
     * A file kept in a column as a data URL (a signature, a drawn sketch) stands
     * in for itself in a few words. Sent whole, one signature is tens of
     * thousands of tokens of base64 that tell nobody anything.
     */
    public static function withoutFileData(mixed $value): mixed
    {
        if (!is_string($value) || !str_starts_with($value, 'data:') || !str_contains(substr($value, 0, 100), ';base64,')) {
            return $value;
        }

        return str_starts_with($value, 'data:image/') ? '(afbeelding)' : '(bestand)';
    }

    /**
     * The relation and display column a foreign key is named by, or null.
     *
     * @return array{0: string, 1: string}|null
     */
    public function nameSource(string $column): ?array
    {
        return $this->nameSources()[$column] ?? null;
    }

    /**
     * Every foreign key named through `$activity_relations`, as column => [relation,
     * display column]. Only an entry whose first element is a relation of the
     * model names a record; anything else is left out.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function nameSources(): array
    {
        $sources = [];

        foreach ($this->map('activity_relations') as $column => $source) {
            if (!is_array($source) || count($source) !== 2) {
                continue;
            }

            [$relation, $display] = array_values($source);

            if (is_string($relation) && is_string($display) && !class_exists($relation) && method_exists($this->model, $relation)) {
                $sources[$column] = [$relation, $display];
            }
        }

        return $sources;
    }

    /**
     * A real Eloquent relation method of the model, to a kind this person may read.
     *
     * Only a method that declares a relation as its return type, or whose body
     * returns one of Eloquent's relation builders, is ever called: the name comes
     * from a language model, and a method like save() or delete() must never run
     * because it was spelled as a relation.
     */
    public function relation(string $name): Relation
    {
        $noun = RecordKinds::noun($this->class);
        $relation = self::relationOf($this->class, $name);

        if ($relation === null) {
            $names = $this->relationNames();

            $toward = Paths::toward($this->class, $name, $this->user);

            throw new Refusal('Een ' . $noun . ' heeft geen relatie "' . $name . '". ' . ($toward ?? ($names === []
                ? 'Er zijn geen relaties die deze gebruiker kan volgen.'
                : 'Relaties: ' . implode(', ', $names) . '.')));
        }

        $related = $relation->getRelated()::class;

        if (!RecordKinds::mayRead($related, $this->user)) {
            throw new ClosedToThisPerson('Via "' . $name . '" kom je bij ' . RecordKinds::noun($related) . ', en die mag deze gebruiker niet lezen.');
        }

        return $relation;
    }

    /**
     * The relations of this kind that lead to a kind this person may read.
     *
     * @return array<int, string>
     */
    public function relationNames(): array
    {
        return array_keys(array_filter(
            self::relationsOf($this->class),
            fn (Relation $relation) => RecordKinds::mayRead($relation->getRelated()::class, $this->user),
        ));
    }

    /**
     * Every relation of the kind, by method name, sorted: the methods relationOf
     * accepts. Who may follow which is the caller's business.
     *
     * @param  class-string<Model>  $class
     * @return array<string, Relation>
     */
    public static function relationsOf(string $class): array
    {
        $relations = [];

        foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getDeclaringClass()->getName(), 'Illuminate\\')
                && ($relation = self::relationOf($class, $method->getName())) !== null) {
                $relations[$method->getName()] = $relation;
            }
        }

        ksort($relations);

        return $relations;
    }

    /** Whether the relation gives one record rather than a list. */
    public static function isToOne(Relation $relation): bool
    {
        return $relation instanceof BelongsTo
            || $relation instanceof HasOne
            || $relation instanceof MorphOne
            || $relation instanceof HasOneThrough;
    }

    /** @param  class-string<Model>  $class */
    public static function relationOf(string $class, string $name): ?Relation
    {
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', $name) || !method_exists($class, $name)) {
            return null;
        }

        $method = new \ReflectionMethod($class, $name);

        if (!$method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0
            || str_starts_with($method->getDeclaringClass()->getName(), 'Illuminate\\')) {
            return null;
        }

        $type = $method->getReturnType();
        $declared = $type instanceof \ReflectionNamedType && is_a($type->getName(), Relation::class, true);

        if (!$declared && !self::bodyReturnsARelation($method)) {
            return null;
        }

        $relation = (new $class)->{$name}();

        return $relation instanceof Relation && !$relation instanceof MorphTo ? $relation : null;
    }

    /** Read from the source once per method and process: the code does not change between requests. */
    private static function bodyReturnsARelation(\ReflectionMethod $method): bool
    {
        $key = $method->getDeclaringClass()->getName() . '::' . $method->getName();

        if (isset(self::$returns_a_relation[$key])) {
            return self::$returns_a_relation[$key];
        }

        $file = $method->getFileName();

        if ($file === false) {
            return self::$returns_a_relation[$key] = false;
        }

        $lines = array_slice(file($file), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);

        return self::$returns_a_relation[$key] = preg_match(
            '/return\s+\$this\s*->\s*(hasOne|hasMany|belongsTo|belongsToMany|morphOne|morphMany|morphToMany|morphedByMany|hasManyThrough|hasOneThrough)\s*\(/',
            implode('', $lines),
        ) === 1;
    }

    /**
     * The columns behind a permission, as column => permission.
     *
     * @return array<string, string>
     */
    public function gated(): array
    {
        return $this->map('activity_permissions');
    }

    private function permissionFor(string $column): ?string
    {
        return $this->map('activity_permissions')[$column] ?? null;
    }

    /** Cast `encrypted`, `encrypted:array`, ..., or with one of Eloquent's AsEncrypted* classes. */
    private function isEncrypted(string $column): bool
    {
        $cast = $this->model->getCasts()[$column] ?? null;

        if (!is_string($cast)) {
            return false;
        }

        $cast = explode(':', $cast, 2)[0];

        return str_starts_with($cast, 'encrypted') || str_starts_with(class_basename($cast), 'AsEncrypted');
    }

    private function map(string $property): array
    {
        return self::mapOf($this->model, $property);
    }

    /** A protected map off a model (`$activity_labels`, ...), read the way RecordsHistory reads it. */
    public static function mapOf(Model $model, string $property): array
    {
        $read = function () use ($property) {
            return property_exists($this, $property) && is_array($this->{$property}) ? $this->{$property} : [];
        };

        return \Closure::bind($read, $model, $model::class)();
    }
}
