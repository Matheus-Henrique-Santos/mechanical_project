<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RegisterWorkshop;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, RegisterWorkshop $registerWorkshop): RedirectResponse
    {
        // Only validated fields are read: a workshop_id or role smuggled into the form is ignored.
        $user = $registerWorkshop->handle(
            workshopName: $request->string('workshop_name')->toString(),
            cnpj: $request->validated('cnpj'),
            phone: $request->validated('phone'),
            ownerName: $request->string('name')->toString(),
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
        );

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('dashboard')->with('status', 'Oficina cadastrada! Bem-vindo ao Torque.');
    }
}
