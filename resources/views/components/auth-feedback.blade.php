{{--
    Hands the server's messages to js/auth-feedback.js, which shows them as toasts.
    Put it once per layout. Field errors stay inline under the inputs; this adds the toast on top.

    session('success')                      -> green toast
    session('info')                         -> blue toast
    session('error') or validation errors   -> red toast (validation errors only when :show-errors="true")
--}}
@props([
    'showErrors' => true,
])

@php
    // 'status' is already printed inline by <x-auth-session-status>, so only 'success' becomes a toast
    $success = session('success');
    $info = session('info');

    $error = session('error');
    if (! $error && $showErrors && isset($errors) && $errors->any()) {
        $error = $errors->first();
    }
@endphp

@if ($success || $info || $error)
    <div
        id="auth-feedback"
        hidden
        @if ($success) data-success="{{ $success }}" @endif
        @if ($info) data-info="{{ $info }}" @endif
        @if ($error) data-error="{{ $error }}" @endif
    ></div>
@endif
