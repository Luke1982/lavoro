<?php

namespace App\Services;

use App\Domain\Planning\Clock;
use App\Domain\Tools\Read\Concerns\ReportsTheWholeCount;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ServiceOrder;
use App\Models\User;

/**
 * One rounded picture of a project for whoever is looking: its own fields, the
 * milestones and how late they are, the werkbonnen they may see and the figures
 * from ProjectFigures. The assistant summarizes a project from it and the planner
 * shows it beside a project's bar, so neither tells a different story.
 */
class ProjectOverview
{
    use ReportsTheWholeCount;

    public function __construct(private ProjectFigures $figures) {}

    /**
     * The newest werkbonnen up to the limit; total_orders says how many there are.
     *
     * @return array{project: array, milestones: array, service_orders: array, total_orders: int, figures: array}
     */
    public function of(Project $project, User $viewer, int $limit): array
    {
        $project->loadMissing([
            'customer:id,name',
            'projectManager:id,name',
            'contact',
            'linkedLocation',
            'milestones.assignedUser:id,name',
        ]);

        $today = Clock::todayAsDate();

        $visible_orders = ServiceOrder::query()
            ->visibleTo($viewer)
            ->where('project_id', $project->id);

        $orders = (clone $visible_orders)
            ->with('serviceOrderStage:id,name,is_closed_state,is_invoiced_state,is_plannable_state,is_planned_state')
            ->withMin('events', 'start')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $milestone_titles = $project->milestones->pluck('title', 'id');

        return [
            'project' => [
                'project_id' => $project->id,
                'number' => $project->number,
                'title' => $project->title,
                'description' => $project->description,
                'status' => $project->status,
                'is_closed' => $project->isClosed(),
                'start_date' => $project->start_date,
                'end_date' => $project->end_date,
                'customer' => $project->customer?->name,
                'customer_id' => $project->customer_id,
                'project_leader' => $project->projectManager?->name,
                'contact' => $project->contact?->full_name,
                'location' => $project->addressLine(),
            ],
            'milestones' => $project->milestones->map(fn (ProjectMilestone $milestone) => [
                'milestone_id' => $milestone->id,
                'title' => $milestone->title,
                'projected_date' => $milestone->projected_date,
                'actual_date' => $milestone->actual_date,
                'assigned_to' => $milestone->assignedUser?->name,
                ...$milestone->lateness($today),
            ])->all(),
            'service_orders' => $orders->map(fn (ServiceOrder $order) => [
                'service_order_id' => $order->id,
                'number' => $order->number,
                'description' => $order->description,
                'stage' => $order->serviceOrderStage?->name,
                'is_closed' => $order->is_closed,
                'awaits_planning' => (bool) $order->serviceOrderStage?->awaitsPlanning(),
                'first_appointment' => $order->events_min_start
                    ? Clock::toLocal($order->events_min_start)->toIso8601String()
                    : null,
                'milestone' => $milestone_titles[$order->project_milestone_id] ?? null,
            ])->all(),
            'total_orders' => $this->howManyInAll($visible_orders, $orders->count(), $limit),
            'figures' => $this->figures->summary($project, $viewer),
        ];
    }
}
