@extends('layouts.station')
@section('title', __('Profile'))
@push('styles')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@endpush
@section('content')
    @isset($header)
        <div class="mb-3">{{ $header }}</div>
    @endisset
    {{ $slot }}
@endsection
