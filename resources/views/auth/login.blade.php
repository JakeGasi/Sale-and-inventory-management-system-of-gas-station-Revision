@extends('layouts.station', ['inlineErrorKeys' => ['email', 'password', 'auth']])
@section('title', 'Station sign-in')
@section('content')
<section class="card station-login">
    <div class="station-login-brand">@include('layouts.station-brand')</div>
    <form class="card-body station-login-form" action="{{ route('login.store') }}" method="post">
        @csrf
        <h1 class="h3 mb-1">Station sign-in</h1>
        <p class="text-secondary">{{ config('app.station_address') }}</p>
        <p class="text-secondary mb-4">{{ config('app.station_name') }}</p>
        <label for="email" class="form-label">Email address</label>
        <input id="email" @class(['form-control', 'mb-3', 'is-invalid' => $errors->has('email')]) type="email" name="email"
               value="{{ old('email') }}" autocomplete="username" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email')<p class="text-danger" id="email-error">{{ $message }}</p>@enderror
        <label for="password" class="form-label">Password</label>
        <div class="mb-4">
            <input id="password" @class(['form-control', 'is-invalid' => $errors->has('password')])
                   type="password" name="password" autocomplete="current-password" required
                   @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error"
                   @elseif ($errors->has('auth')) aria-describedby="auth-error" @endif>
            @error('password')<p class="text-danger mt-1 mb-0" id="password-error">{{ $message }}</p>@enderror
            @error('auth')<p class="text-danger mt-1 mb-0" id="auth-error">{{ $message }}</p>@enderror
        </div>
        <button class="btn btn-warning w-100">Sign in</button>
    </form>
    <section class="station-login-install" data-install-seaoil hidden>
        <button class="btn btn-outline-primary w-100" type="button" aria-controls="seaoil-install-help" aria-expanded="false">Install SeaOil</button>
        <div id="seaoil-install-help" class="small mt-3" hidden>
            <p class="mb-2"><strong>iPhone or iPad</strong> Open SeaOil in Safari, tap <strong>Share</strong>, then <strong>Add to Home Screen</strong>. Enable <strong>Open as Web App</strong> if shown, then tap <strong>Add</strong>.</p>
            <p class="mb-0"><strong>Other browsers</strong> Look for <strong>Install</strong> or <strong>Add to Home Screen</strong> in the address bar or browser menu. In Safari on Mac, choose <strong>File → Add to Dock</strong>.</p>
        </div>
    </section>
</section>
@endsection
