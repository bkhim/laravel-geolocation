@component('mail::message')
# New sign-in to your account

We noticed a sign-in to your account that we want to confirm.

- **When:** {{ $loginAttempt->created_at?->toDayDateTimeString() }}
- **IP address:** {{ $loginAttempt->ip ?? 'unknown' }}
- **Location:** {{ collect([$loginAttempt->city, $loginAttempt->country_code])->filter()->implode(', ') ?: 'unknown' }}
- **Device:** {{ \Illuminate\Support\Str::limit($loginAttempt->user_agent ?? 'unknown', 80) }}
- **Risk:** {{ ucfirst($loginAttempt->risk_level ?? 'unknown') }} ({{ $loginAttempt->risk_score ?? 0 }}/100)

@if (! empty($loginAttempt->reasonMessages()))
@component('mail::panel')
@foreach ($loginAttempt->reasonMessages() as $reason)
- {{ $reason }}
@endforeach
@endcomponent
@endif

If this was you, you can ignore this email. If not, change your password and sign out of all sessions immediately.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
