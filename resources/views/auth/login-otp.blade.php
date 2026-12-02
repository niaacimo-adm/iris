<x-layouts::auth :title="__('Verify your email')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Check your email')"
            :description="__('We sent a 6-digit code to :email. Enter it to finish logging in.', ['email' => $maskedEmail])"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('login.otp.verify') }}" class="flex flex-col gap-6" data-auth-form data-loading-text="{{ __('Verifying…') }}">
            @csrf

            <div class="flex justify-center">
                <flux:otp name="code" length="6" label="Verification code" label:sr-only autofocus />
            </div>

            {{-- client-side validation only (empty / not 6 digits); server errors are shown by the Flux OTP field above --}}
            <div data-error-for="code" data-digits="6" class="auth-field-error text-center" role="alert"></div>

            <flux:button variant="primary" type="submit" class="w-full" data-test="login-otp-button" data-auth-submit>
                {{ __('Verify and continue') }}
            </flux:button>
        </form>

        <div class="flex items-center justify-between text-sm">
            <form method="POST" action="{{ route('login.otp.resend') }}" data-auth-form data-loading-text="{{ __('Sending…') }}">
                @csrf
                <flux:button variant="ghost" size="sm" type="submit" data-auth-submit :data-cooldown="$resendIn ?? 0">{{ __('Resend code') }}</flux:button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button variant="ghost" size="sm" type="submit">{{ __('Cancel and log out') }}</flux:button>
            </form>
        </div>
    </div>
</x-layouts::auth>
