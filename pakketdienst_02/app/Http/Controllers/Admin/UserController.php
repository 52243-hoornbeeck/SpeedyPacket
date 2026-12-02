<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Region;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public const ROLES = ['klant' => 'Klant (verzender / ontvanger)', 'distributie' => 'Distributiemedewerker', 'koerier' => 'Chauffeur', 'beheerder' => 'ICT-beheerder'];

    public function index(Request $request)
    {
        $users = User::orderBy('name')->paginate(20);

        return view('admin.users', ['users' => $users, 'roles' => self::ROLES, 'regions' => Region::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        if (is_string($request->email)) {
            $request->merge(['email' => strtolower(trim($request->email))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(12), 'max:72', 'confirmed'],
            'account_role' => ['required', Rule::in(array_keys(self::ROLES))],
            'courier_region_code' => ['required_if:account_role,koerier', 'nullable', 'exists:regions,code'],
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Het wachtwoord mag maximaal 72 bytes bevatten.']);
        }
        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password'])]);
        $user->forceFill(['account_role' => $data['account_role'], 'courier_region_code' => $data['account_role'] === 'koerier' ? $data['courier_region_code'] : null, 'is_active' => true])->save();

        return back()->with('status', 'Account aangemaakt. De medewerker moet bij het inloggen het e-mailadres bevestigen en 2FA instellen.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate(['account_role' => ['required', Rule::in(array_keys(self::ROLES))], 'is_active' => ['required', 'boolean'], 'courier_region_code' => ['required_if:account_role,koerier', 'nullable', 'exists:regions,code']]);
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages(['account_role' => 'Je kunt je eigen beheerdersaccount niet wijzigen.']);
        }

        DB::transaction(function () use ($user, $data): void {
            // Vergrendel beheerders om te voorkomen dat het laatste actieve account verdwijnt.
            $admins = User::where('account_role', 'beheerder')->where('is_active', true)->lockForUpdate()->get();
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->hasRole('beheerder') && ($data['account_role'] !== 'beheerder' || ! $data['is_active']) && $admins->count() <= 1) {
                throw ValidationException::withMessages(['account_role' => 'Er moet minstens één actieve beheerder overblijven.']);
            }
            $region = $data['account_role'] === 'koerier' ? $data['courier_region_code'] : null;
            if ($locked->hasRole('koerier') && ($data['account_role'] !== 'koerier' || $region !== $locked->courier_region_code || ! $data['is_active'])
                && $locked->assignedShipments()->whereHas('latestScan', fn ($q) => $q->whereNotIn('status_code', ['afgeleverd', 'afgeleverd_buren', 'retour_distributie']))->exists()) {
                throw ValidationException::withMessages(['account_role' => 'Deze chauffeur heeft nog openstaande pakketten. Wijs ze eerst opnieuw toe.']);
            }
            $locked->forceFill(['account_role' => $data['account_role'], 'courier_region_code' => $region, 'is_active' => (bool) $data['is_active']])->save();
            if (! $locked->is_active) {
                $locked->tokens()->delete();
            }
        }, 3);

        return back()->with('status', 'Account bijgewerkt.');
    }
}
