<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\StationInventory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate(['q' => 'nullable|string|max:100']);
        $search = $filter['q'] ?? '';
        $users = User::with('roles')->orderBy('name')->get();

        return view('users.index', [
            'users' => $search === '' ? $users : $users->filter(fn (User $user) =>
                Str::contains(implode(' ', [$user->name, $user->email, $user->employee_id]), $search, ignoreCase: true)),
            'search' => $search,
            'staffSummary' => [
                'Total staff' => $users->count(),
                'Managers' => $users->filter(fn (User $user) => $user->hasAnyRole(['Immediate Manager', 'System Admin']))->count(),
                'Cashiers' => $users->filter(fn (User $user) => $user->hasRole('Cashier'))->count(),
                'Attendants' => $users->filter(fn (User $user) => $user->hasRole('Pump Attendant'))->count(),
            ],
            'activeSystemAdmins' => $users->filter(fn (User $user) => $user->is_active && $user->hasRole('System Admin', 'web'))->count(),
            'roles' => Role::with('permissions')->where('guard_name', 'web')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, StationInventory $inventory)
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower($email)]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email',
            'employee_id' => 'required|string|max:30|unique:users,employee_id',
            'password' => 'required|string|min:10|max:72', 'role' => 'required|exists:roles,name,guard_name,web', 'shift_slot' => 'sometimes|nullable|string|max:50',
        ]);
        $inventory->transaction(function () use ($data, $inventory) {
            $user = User::create(Arr::except($data, 'role') + ['is_active' => true]);
            $user->assignRole($data['role']);
            $inventory->audit('created', 'station_user', $user->id, [], ['role' => $data['role'], 'is_active' => true, 'shift_slot' => $user->shift_slot]);
        });

        return back()->with('success', 'Staff account created.');
    }

    public function update(Request $request, User $user, StationInventory $inventory)
    {
        $ownAccount = $user->is($request->user());
        abort_if($ownAccount && $request->hasAny(['role', 'is_active']), 403, 'You cannot change your own role or account status.');
        $data = $request->validate($ownAccount ? ['shift_slot' => 'present|nullable|string|max:50'] : [
            'role' => 'required|string|exists:roles,name,guard_name,web', 'shift_slot' => 'sometimes|nullable|string|max:50', 'is_active' => 'required|boolean',
        ]);
        $inventory->transaction(function () use ($user, $data, $inventory, $ownAccount) {
            $user->refresh();
            if (! $ownAccount && (! $data['is_active'] || $data['role'] !== 'System Admin')) {
                $this->protectLastSystemAdmin($user);
            }
            $before = ['roles' => $user->getRoleNames()->all(), 'is_active' => (bool) $user->is_active, 'shift_slot' => $user->shift_slot];
            if (! $ownAccount) {
                $user->syncRoles([$data['role']]);
            }
            $user->update(Arr::only($data, ['is_active', 'shift_slot']));
            $inventory->audit('permissions_updated', 'station_user', $user->id, $before, [
                'roles' => $ownAccount ? $before['roles'] : [$data['role']],
                'is_active' => (bool) $user->is_active,
                'shift_slot' => $user->shift_slot,
            ]);
        });

        return back()->with('success', $ownAccount
            ? 'Your assigned shift was saved.'
            : 'Staff role, assigned shift, and account status saved.');
    }

    public function updateDetails(Request $request, User $user, StationInventory $inventory)
    {
        $email = $request->input('email');
        if (is_string($email) && $email !== $user->email) {
            $request->merge(['email' => Str::lower($email)]);
        }

        $editUrl = route('users.index', ['edit' => $user->id]).'#staff-'.$user->id;

        try {
            $data = $request->validateWithBag('staffDetails', [
                'name' => 'required|string|max:255',
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            ]);
            $inventory->transaction(function () use ($user, $data, $inventory) {
                $user->refresh();
                $before = $user->only(['name', 'email']);
                $user->fill($data);
                if ($user->isDirty(['name', 'email'])) {
                    $user->save();
                    $inventory->audit('details_updated', 'station_user', $user->id, $before, $user->only(['name', 'email']));
                }
            });
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($editUrl);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'The email has already been taken.'])
                ->errorBag('staffDetails')->redirectTo($editUrl);
        }

        return redirect()->to(route('users.index').'#staff-'.$user->id)->with('success', 'Staff details updated.');
    }

    public function destroy(Request $request, User $user, StationInventory $inventory)
    {
        abort_if($user->is($request->user()), 403, 'You cannot deactivate your own staff account.');
        $request->validate(['confirmed' => 'accepted'], ['confirmed.accepted' => 'Confirm that you want to deactivate this staff account.']);
        $inventory->transaction(function () use ($user, $inventory) {
            $user->refresh();
            $this->protectLastSystemAdmin($user);
            if (! $user->is_active) {
                return;
            }

            $user->update(['is_active' => false]);
            $inventory->audit('deactivated', 'station_user', $user->id, ['is_active' => true], ['is_active' => false]);
        });

        return back()->with('success', 'Staff account deactivated.');
    }

    private function protectLastSystemAdmin(User $user): void
    {
        if (! $user->hasRole('System Admin')) {
            return;
        }

        $others = User::role('System Admin', 'web')->whereKeyNot($user->id);
        if ($user->is_active) {
            $others->where('is_active', true);
        }

        abort_unless($others->exists(), 403, 'The last System Admin account is protected.');
    }
}
