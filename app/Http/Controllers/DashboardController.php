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

        $from = $this->text($request, 'de');
        $to = $this->text($request, 'ate');
        // Picking both dates is choosing a custom range, even with the select left as it was.
        $preset = $this->text($request, 'periodo') ?? ($from !== null && $to !== null ? 'personalizado' : null);

        $period = ReportPeriod::resolve($preset, $from, $to, Carbon::today());

        return view('dashboard.index', [
            'user' => $user,
            'workshop' => $user->workshop,
            'summary' => $report->for($user->workshop_id, $period, $user),
        ]);
    }

    /**
     * A query value as text, or null. Anything else (e.g. ?de[]=x) is ignored
     * instead of turning into an array-to-string error.
     */
    private function text(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
