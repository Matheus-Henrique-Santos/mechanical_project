<?php

namespace App\Http\Controllers\Team;

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\DeactivateMember;
use App\Actions\Team\ReactivateMember;
use App\Exceptions\TeamRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Team\UpdateMemberRoleRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * `{member}` is bound to users of the current workshop only (see AppServiceProvider),
 * so a member id from another workshop is a 404.
 */
class MemberController extends Controller
{
    public function update(UpdateMemberRoleRequest $request, User $member, ChangeMemberRole $changeRole): RedirectResponse
    {
        try {
            $changeRole->handle($member, $request->role());
        } catch (TeamRuleViolation $violation) {
            return to_route('team.index')->withErrors(['team' => $violation->getMessage()]);
        }

        return to_route('team.index')->with('status', "{$member->name} agora é {$member->role->label()}.");
    }

    public function deactivate(Request $request, User $member, DeactivateMember $deactivate): RedirectResponse
    {
        try {
            $deactivate->handle($member);
        } catch (TeamRuleViolation $violation) {
            return to_route('team.index')->withErrors(['team' => $violation->getMessage()]);
        }

        if ($request->user()?->is($member)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login');
        }

        return to_route('team.index')->with('status', "{$member->name} não tem mais acesso à oficina.");
    }

    public function reactivate(User $member, ReactivateMember $reactivate): RedirectResponse
    {
        $reactivate->handle($member);

        return to_route('team.index')->with('status', "{$member->name} voltou a ter acesso à oficina.");
    }
}
