<?php

namespace App\Domain\Tools;

use App\Models\User;

/**
 * The catalogue of capabilities the assistant has.
 *
 * Registration is explicit rather than discovered from the filesystem. A tool is
 * a hole in the wall between a language model and the database, and a hole that
 * appears because someone dropped a file in a directory is one nobody decided
 * to open.
 */
class ToolRegistry
{
    /** @var array<string, Tool> */
    private array $resolved = [];

    /**
     * @param  array<int, class-string<Tool>>  $tools
     */
    public function __construct(private readonly array $tools) {}

    public function find(string $name): ?Tool
    {
        if (array_key_exists($name, $this->resolved)) {
            return $this->resolved[$name];
        }

        foreach ($this->tools as $class) {
            if ($class::name() === $name) {
                return $this->resolved[$name] = app($class);
            }
        }

        return null;
    }

    /**
     * The tool definitions to send with a request, in a fixed order.
     *
     * Order is stable because the definitions are the very front of the prompt:
     * reordering them invalidates the cache for everything that follows.
     * Without files in the conversation the tools that read them are left out
     * (ReadsConversationFiles); the turn a file arrives costs one cache miss.
     *
     * @return array<int, array<string, mixed>>
     */
    public function definitionsFor(User $user, bool $with_files = true): array
    {
        $profile = ToolProfile::forUser($user);

        return array_values(array_map(
            fn (Tool $tool) => [
                'name' => $tool::name(),
                'description' => $tool->description(),
                'input_schema' => $tool->inputSchema(),
                /**
                 * Strict schema enforcement is off, and this is the tradeoff.
                 *
                 * It caps the optional parameters across every tool at
                 * twenty-four between them, and going over does not degrade
                 * anything: the supplier refuses each request outright and the
                 * assistant answers nothing at all. Adding one write tool was
                 * enough to hit it, and the cost of staying under was real
                 * capability — filtering storingen by customer, history by
                 * field — traded for a guarantee that was not paying for itself.
                 *
                 * It never caught the failures we actually get. A group that
                 * does not exist is a valid string; a crew of nought is a valid
                 * integer; the tool-call syntax that once arrived inside
                 * plan_group was a valid string too. Every one of those is
                 * caught by the tool itself, which is where the check has to be
                 * anyway — arguments come from a language model, so no tool here
                 * may assume its input is sane whatever the schema promised.
                 */
                'strict' => false,
            ],
            array_values(array_filter(
                $this->forProfile($profile),
                fn (Tool $tool) => $with_files || !$tool instanceof ReadsConversationFiles,
            )),
        ));
    }

    /**
     * @return array<int, Tool>
     */
    /**
     * Keeps the order the tools are configured in. Sorting them here would have
     * meant a new tool landing anywhere in the list and invalidating the cached
     * prefix for every tool after it; appending to the config invalidates
     * nothing, which is the whole reason the order is worth caring about.
     */
    public function forProfile(ToolProfile $profile): array
    {
        $matching = array_filter(
            $this->tools,
            fn (string $class) => in_array($profile, $class::availableTo(), true),
        );

        return array_values(array_map(fn (string $class) => app($class), $matching));
    }

    /**
     * How hard the hardest tool this person is offered is.
     *
     * Offered, not used: the model must cope with anything it might reach for,
     * and nobody knows in advance which that will be. So one demanding tool
     * lifts the whole conversation — the reason to rate them honestly rather
     * than generously.
     */
    public function requiredDifficultyFor(User $user): int
    {
        $difficulties = array_map(
            fn (Tool $tool) => $tool::difficulty(),
            $this->forProfile(ToolProfile::forUser($user)),
        );

        return $difficulties === [] ? 1 : max($difficulties);
    }

    /**
     * @return array<int, class-string<Tool>>
     */
    public function all(): array
    {
        return $this->tools;
    }
}
