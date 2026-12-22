<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('team', [
            'members' => User::orderBy('name')->get(['id', 'name', 'email', 'is_admin', 'is_active']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', Password::min(8)],
            'is_admin' => ['boolean'],
        ]);

        User::create($data);
        Inertia::flash('success', "{$data['name']} can log in now.");

        return back();
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'is_admin' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'string', Password::min(8)],
        ]);

        if ($user->is($request->user()) && (isset($data['is_admin']) || isset($data['is_active']))) {
            throw ValidationException::withMessages(['member' => 'You cannot change your own access.']);
        }

        $user->update($data);
        Inertia::flash('success', "{$user->name} was updated.");

        return back();
    }
}
