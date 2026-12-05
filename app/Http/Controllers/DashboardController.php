<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('dashboard.index', [
            'user' => $user,
            'workshop' => $user->workshop,
            'month' => Carbon::today()->locale('pt_BR')->translatedFormat('F \d\e Y'),
        ]);
    }
}
