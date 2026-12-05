<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Reports\ReportPeriod;
use App\Reports\WorkshopReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function __invoke(Request $request, WorkshopReport $report): View
    {
        /** @var User $user */
        $user = $request->user();

        $from = $request->string('de')->toString() ?: null;
        $to = $request->string('ate')->toString() ?: null;
        // Picking both dates is choosing a custom range, even with the select left as it was.
        $preset = $request->string('periodo')->toString() ?: ($from !== null && $to !== null ? 'personalizado' : null);

        $period = ReportPeriod::resolve($preset, $from, $to, Carbon::today());

        return view('dashboard.index', [
            'user' => $user,
            'workshop' => $user->workshop,
            'summary' => $report->for($user->workshop_id, $period, $user),
        ]);
    }
}
