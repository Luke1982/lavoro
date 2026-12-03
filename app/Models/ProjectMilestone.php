<?php

namespace App\Models;

use App\Domain\Assistant\Reading\Concept;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A step a project has to pass. Its history is written by the milestone signals
 * onto the project, which is where people read it; the milestone has no page.
 */
#[Concept(
    what: 'Een stap in een project die je afvinkt, zoals opname, subsidie aangevraagd, oplevering of eindafrekening verstuurd. Afgevinkt is: actual_date ingevuld.',
    recognised_by: 'De titel en het project.',
)]
class ProjectMilestone extends Model
{
    public const REACHED = 'reached';

    public const REACHED_LATE = 'reached_late';

    public const OVERDUE = 'overdue';

    public const OPEN = 'open';

    /**
     * How people call its fields, and the records its keys name: read by the
     * assistant's read layer (Fields) for its labels and names, the milestone
     * signals write the history themselves.
     */
    protected array $activity_labels = [
        'project_id' => 'Project',
        'title' => 'Titel',
        'description' => 'Omschrijving',
        'projected_date' => 'Geplande datum',
        'actual_date' => 'Behaald op',
        'assigned_user_id' => 'Uitvoerder',
    ];

    protected array $activity_relations = [
        'project_id' => ['project', 'title'],
        'assigned_user_id' => ['assignedUser', 'name'],
    ];

    protected $fillable = [
        'project_id',
        'title',
        'description',
        'projected_date',
        'actual_date',
        'assigned_user_id',
        'overdue_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'overdue_notified_at' => 'datetime',
        ];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /** The milestones of the projects this person may read. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->whereIn($query->qualifyColumn('project_id'), Project::visibleTo($user)->select('projects.id'));
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** The werkbonnen that complete this step once they are all closed. */
    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'project_milestone_id');
    }

    public function isReached(): bool
    {
        return filled($this->actual_date);
    }

    /**
     * Where this step stands on the given day, and by how many days it is or was
     * late. One reading for the project page, the export and the reminders, so a
     * milestone is never late on one screen and on time on the next.
     *
     * @return array{state: string, days_late: ?int}
     */
    public function lateness(CarbonInterface $today): array
    {
        $planned = $this->projected_date ? Carbon::parse($this->projected_date)->startOfDay() : null;
        $reached = $this->actual_date ? Carbon::parse($this->actual_date)->startOfDay() : null;
        $today = Carbon::parse($today->toDateString());

        $days_late = match (true) {
            $planned === null => null,
            $reached !== null => max(0, (int) $planned->diffInDays($reached, false)),
            $planned->lt($today) => (int) $planned->diffInDays($today, false),
            default => null,
        };

        return [
            'state' => match (true) {
                $reached !== null => $days_late ? self::REACHED_LATE : self::REACHED,
                $days_late !== null => self::OVERDUE,
                default => self::OPEN,
            },
            'days_late' => $days_late,
        ];
    }
}
