<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\Insights;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Booking numbers. Members who do not manage the calendar see only their own meetings. */
final class CalendarInsightsController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly Insights $insights) {}

    public function index(Request $r): View
    {
        $q = $r->validate(['workspace' => ['nullable', 'uuid'], 'period' => ['nullable', Rule::in(array_keys(Insights::PERIODS))], 'group' => ['nullable', Rule::in(array_keys(Insights::GROUPS))]]);
        $workspace = $this->access->workspace($r->user(), $q['workspace'] ?? null);
        $manage = $this->access->canManage($r->user(), $workspace);
        $period = $q['period'] ?? '30';
        $group = $q['group'] ?? 'type';
        if (! $manage && $group === 'host') {
            $group = 'type';
        }

        return view('calendar.insights', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()), 'manage' => $manage,
            'period' => $period, 'group' => $group, 'groups' => $manage ? Insights::GROUPS : array_diff_key(Insights::GROUPS, ['host' => 1]),
            'report' => $this->insights->report($workspace->id, $period, $group, $manage ? null : $r->user()->id),
        ]);
    }
}
