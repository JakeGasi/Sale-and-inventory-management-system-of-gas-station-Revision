@extends('layouts.station')
@section('title', 'Manage Staff')
@section('content')
<div class="station-reference-metrics">
    @foreach($staffSummary as $label => $count)
        <div class="card card-body"><span>{{ $label }}</span><strong class="station-metric">{{ number_format($count) }}</strong></div>
    @endforeach
</div>
<details class="card card-body mb-3" @if($errors->has('employee_id') || $errors->has('password') || old('employee_id')) open @endif>
<summary class="station-section-heading">
    <span class="h5 mb-0">Staff registration</span><span class="btn btn-sm btn-warning">Add staff</span>
</summary>
<form class="mt-3" method="post" action="{{ route('users.store') }}">
    @csrf
    <div class="row g-3 align-items-end">
        <label class="col-sm-6 col-xl-4">Name <input class="form-control" name="name" value="{{ $errors->staffDetails->any() ? '' : old('name') }}" required></label>
        <label class="col-sm-6 col-xl-4">Employee ID <input class="form-control" name="employee_id" value="{{ old('employee_id') }}" maxlength="30" required></label>
        <label class="col-sm-6 col-xl-4">Email <input class="form-control" name="email" type="email" value="{{ $errors->staffDetails->any() ? '' : old('email') }}" required></label>
        <label class="col-sm-6 col-xl-4">Temporary password <input class="form-control" name="password" type="password" minlength="10" autocomplete="new-password" required></label>
        <label class="col-sm-6 col-xl-4">Role <select class="form-select" name="role">@foreach($roles as $role)<option @selected(old('role') === $role->name)>{{ $role->name }}</option>@endforeach</select></label>
        <label class="col-sm-6 col-xl-4">Assigned shift <input class="form-control" name="shift_slot" list="shift-options" maxlength="50" value="{{ old('shift_slot') }}" placeholder="Unassigned"></label>
        <div class="col-12"><button class="btn btn-warning">Create account</button></div>
    </div>
</form>
</details>
<datalist id="shift-options"><option value="morning"><option value="evening"></datalist>
@php($listOptions = request()->only(['q', 'page']))
<section class="card station-reference-table">
<div class="card-header station-section-heading station-table-section-heading station-page-controls">
    <h2 id="staff-accounts-heading" class="h5 mb-0">Staff accounts</h2>
    <form method="get" action="{{ route('users.index') }}" class="station-form-buttons">
        <input class="form-control form-control-sm" type="search" name="q" value="{{ $search }}" maxlength="100" aria-label="Search staff" placeholder="Search staff">
        <button class="btn btn-sm btn-outline-primary">Search</button>
        @if($search !== '')<a class="btn btn-sm btn-outline-primary" href="{{ route('users.index') }}">Clear</a>@endif
    </form>
</div>
<div class="table-responsive station-scroll-table" tabindex="0" role="region" aria-labelledby="staff-accounts-heading">
<table class="table align-middle station-staff-table">
    <thead><tr><th scope="col">Employee ID</th><th scope="col">Name and email</th><th scope="col">Role</th><th scope="col">Assigned shift</th><th scope="col">Account status</th><th scope="col">Actions</th></tr></thead>
    @php($shiftOptions = ['morning' => 'Morning', 'evening' => 'Evening', '' => 'Unassigned'])
    <tbody>@forelse($users as $user)
        @php($form = 'staff-access-'.$user->id)
        @php($editing = request()->query('edit') === (string) $user->id)
        @php($ownAccount = $user->is(auth()->user()))
        @php($lastActiveAdmin = $user->is_active && $activeSystemAdmins === 1 && $user->hasRole('System Admin', 'web'))
        @php($assignedShift = (string) $user->shift_slot)
        <tr id="staff-{{ $user->id }}">
            <td>{{ $user->employee_id ?: '—' }}</td>
            <th scope="row">
                {{ $user->name }}
                @if($ownAccount)<span class="badge text-bg-light">Your account</span>@endif
                <small class="d-block fw-normal">{{ $user->email }}</small>
                @if($editing)
                    <form method="post" action="{{ route('users.details.update', ['user' => $user] + $listOptions) }}" class="d-grid gap-2 mt-2 fw-normal">
                        @csrf
                        @method('PATCH')
                        <label>Name <input class="form-control form-control-sm" name="name" value="{{ $errors->staffDetails->any() ? old('name') : $user->name }}" maxlength="255" required></label>
                        @error('name', 'staffDetails')<span class="small text-danger">{{ $message }}</span>@enderror
                        <label>Email <input class="form-control form-control-sm" name="email" type="email" value="{{ $errors->staffDetails->any() ? old('email') : $user->email }}" maxlength="255" required></label>
                        @error('email', 'staffDetails')<span class="small text-danger">{{ $message }}</span>@enderror
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-sm btn-primary">Update</button>
                            <a class="btn btn-sm btn-outline-danger" href="{{ route('users.index', $listOptions) }}#staff-{{ $user->id }}">Cancel</a>
                        </div>
                    </form>
                @endif
            </th>
            <td>
                @if($ownAccount)
                    {{ $user->getRoleNames()->join(', ') }}
                @else
                    <select class="form-select form-select-sm" name="role" form="{{ $form }}" aria-label="Role for {{ $user->name }}">
                        @foreach($roles as $role)<option @selected($user->hasRole($role))>{{ $role->name }}</option>@endforeach
                    </select>
                @endif
            </td>
            <td>
                <select class="form-select form-select-sm" name="shift_slot" form="{{ $form }}" aria-label="Assigned shift for {{ $user->name }}">
                    @foreach($shiftOptions as $value => $label)
                        <option value="{{ $value }}" @selected($assignedShift === $value)>{{ $label }}</option>
                    @endforeach
                    @unless(array_key_exists($assignedShift, $shiftOptions))
                        <option value="{{ $assignedShift }}" selected>{{ $assignedShift }}</option>
                    @endunless
                </select>
            </td>
            <td>
                @if($ownAccount)
                    {{ $user->is_active ? 'Active' : 'Inactive' }}
                @else
                    <select class="form-select form-select-sm" name="is_active" form="{{ $form }}" aria-label="Account status for {{ $user->name }}">
                        <option value="1">Active</option>
                        <option value="0" @selected(!$user->is_active)>Inactive</option>
                    </select>
                @endif
            </td>
            <td>
                <div class="station-staff-actions">
                    <form id="{{ $form }}" method="post" action="{{ route('users.update', $user) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-sm btn-outline-primary">Save access</button>
                    </form>
                    @unless($editing)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('users.index', ['edit' => $user->id] + $listOptions) }}#staff-{{ $user->id }}">Edit</a>
                    @endunless
                    @if($user->is_active && ! $ownAccount && ! $lastActiveAdmin)
                        <button class="btn btn-sm btn-outline-danger" type="button" aria-haspopup="dialog"
                                aria-controls="staff-delete-{{ $user->id }}" data-staff-delete-open hidden>Delete</button>
                        <details data-staff-delete-fallback>
                            <summary class="btn btn-sm btn-outline-danger">Delete</summary>
                            <form method="post" action="{{ route('users.destroy', $user) }}" class="d-grid gap-2 mt-2">
                                @csrf
                                @method('DELETE')
                                <label class="small"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Confirm deactivating {{ $user->name }}. Their history will be preserved.</label>
                                <button type="submit" class="btn btn-sm btn-danger">Confirm delete</button>
                            </form>
                        </details>
                        <dialog id="staff-delete-{{ $user->id }}" class="station-staff-dialog"
                                aria-labelledby="staff-delete-title-{{ $user->id }}" data-staff-delete>
                            <div class="p-3">
                                <h2 class="h5" id="staff-delete-title-{{ $user->id }}">Deactivate {{ $user->name }}?</h2>
                                <div data-staff-delete-form></div>
                            </div>
                        </dialog>
                    @endif
                </div>
                @if($lastActiveAdmin && ! $ownAccount)
                    <small class="d-block text-secondary mt-1">Last active System Admin</small>
                @endif
            </td>
        </tr>
    @empty <tr><td class="station-empty" colspan="6">{{ $search === '' ? 'No staff accounts have been created.' : 'No staff accounts match your search.' }}</td></tr> @endforelse</tbody>
</table>
</div>
{{ $users->onEachSide(1)->links('station.partials.pagination', ['label' => 'Staff accounts']) }}
</section>
<section class="card station-reference-table mt-4">
    <div class="card-header"><h2 id="role-permissions-heading" class="h5 mb-0">Role permissions</h2></div>
    <div class="table-responsive" tabindex="0" role="region" aria-labelledby="role-permissions-heading">
        <table class="table align-middle">
            <thead><tr><th scope="col">Role</th><th scope="col">Permissions</th></tr></thead>
            <tbody>
                @forelse($roles as $role)
                    <tr>
                        <th scope="row">{{ $role->name }}</th>
                        <td class="small">{{ $role->permissions->pluck('name')->sort()->map(fn ($permission) => str_replace('.', ' ', $permission))->join(' · ') ?: 'No permissions assigned' }}</td>
                    </tr>
                @empty
                    <tr><td class="station-empty" colspan="2">No roles configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
