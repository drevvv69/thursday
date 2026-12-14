<?php

namespace App\Http\Controllers;

use App\Models\Barangay;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CitizenIdRecoveryService;
use App\Services\EmailOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use App\Support\PasswordPolicy;
use Illuminate\Validation\ValidationException;

/** Sign in and sign out for every role. */
class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        return view('auth.login', [
            'showSubmitNotice' => $request->query('action') === 'submit-concern'
                || $this->isSubmitConcernIntended($request),
        ]);
    }

    public function showCitizenIdRecovery()
    {
        return view('auth.citizen-id-recovery', [
            'barangays' => Barangay::query()->orderBy('name')->pluck('name'),
        ]);
    }

    public function recoverCitizenId(Request $request, CitizenIdRecoveryService $recoveryService)
    {
        $data = $request->validateWithBag('citizenIdRecovery', [
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'birthdate' => ['required', 'date_format:Y-m-d', 'before:today'],
            'barangay' => ['required', 'string', 'exists:barangays,name'],
            'email' => ['required', 'email', 'max:190'],
        ], [
            'first_name.required' => 'Enter the first name on the citizen record.',
            'last_name.required' => 'Enter the last name on the citizen record.',
            'birthdate.required' => 'Enter the birthdate on the citizen record.',
            'barangay.required' => 'Select the registered barangay.',
            'email.required' => 'Enter the email address where we can contact you.',
        ]);

        $email = trim($data['email']);
        $normalizedEmail = mb_strtolower($email);
        $firstName = mb_strtolower(trim($data['first_name']));
        $lastName = mb_strtolower(trim($data['last_name']));

        $matchingUsers = User::query()
            ->where('role', 'citizen')
            ->where('is_victoria_masterlist', true)
            ->whereNotNull('id_number')
            ->where('id_number', '!=', '')
            ->whereRaw('LOWER(TRIM(first_name)) = ?', [$firstName])
            ->whereRaw('LOWER(TRIM(last_name)) = ?', [$lastName])
            ->whereDate('birthdate', $data['birthdate'])
            ->whereHas('barangay', fn ($query) => $query->where('name', $data['barangay']))
            ->get();
        $hasSuspendedMatch = $matchingUsers->contains(
            fn (User $candidate) => $candidate->status === User::STATUS_SUSPENDED
        );
        $user = $hasSuspendedMatch ? null : $matchingUsers->first();

        if ($user) {
            try {
                $storedEmail = mb_strtolower(trim((string) $user->email));
                if ($storedEmail !== '' && hash_equals($storedEmail, $normalizedEmail)) {
                    $recoveryService->send($user);
                } elseif ($storedEmail === '' && ! User::withTrashed()
                    ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                    ->exists()) {
                    $recoveryService->sendEmailVerificationLink($user, $email);
                }
            } catch (ValidationException $exception) {
                report($exception);
            }
        }

        return redirect()->route('citizen-id.recovery.form')->with(
            'citizen_id_recovery_status',
            "If the details match a citizen record and the email can be verified, we'll email the Citizen ID to {$email}. Please check your inbox or spam folder."
        );
    }

    public function showCitizenIdRecoveryEmailConfirmation(Request $request, User $user)
    {
        return view('auth.citizen-id-recovery-confirm-email', [
            'email' => $this->signedCitizenIdRecoveryEmail($request, $user),
        ]);
    }

    public function verifyCitizenIdRecoveryEmail(Request $request, User $user, CitizenIdRecoveryService $recoveryService)
    {
        $email = $this->signedCitizenIdRecoveryEmail($request, $user);

        $normalizedEmail = mb_strtolower($email);
        $verifiedUser = DB::transaction(function () use ($user, $email, $normalizedEmail) {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if (
                $lockedUser->role !== 'citizen'
                || ! $lockedUser->is_victoria_masterlist
                || blank($lockedUser->id_number)
                || $lockedUser->status === User::STATUS_SUSPENDED
            ) {
                return null;
            }

            $currentEmail = mb_strtolower(trim((string) $lockedUser->email));
            if ($currentEmail !== '') {
                return null;
            }

            $emailInUse = User::withTrashed()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->where('id', '!=', $lockedUser->id)
                ->exists();
            if ($emailInUse) {
                return null;
            }

            $lockedUser->forceFill(['email' => $email])->save();

            return $lockedUser;
        });

        if (! $verifiedUser) {
            return redirect()->route('citizen-id.recovery.form')->with(
                'citizen_id_recovery_status',
                'We could not complete that email verification. Please check your address or contact the Municipal Hall.'
            );
        }

        try {
            $recoveryService->send($verifiedUser);
        } catch (ValidationException $exception) {
            report($exception);

            return redirect()->route('citizen-id.recovery.form')->with(
                'citizen_id_recovery_status',
                'Your email address is verified, but we could not send your Citizen ID right now. Please try again later or contact the Municipal Hall.'
            );
        }

        return redirect()->route('citizen-id.recovery.form')->with(
            'citizen_id_recovery_status',
            "Your email address is verified. We've emailed your Citizen ID to {$verifiedUser->email}. Please check your inbox or spam folder."
        );
    }

    private function signedCitizenIdRecoveryEmail(Request $request, User $user): string
    {
        $email = trim((string) $request->query('email', ''));
        abort_unless(
            filter_var($email, FILTER_VALIDATE_EMAIL)
                && $user->role === 'citizen'
                && $user->is_victoria_masterlist
                && $user->status !== User::STATUS_SUSPENDED
                && filled($user->id_number),
            404
        );

        return $email;
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'identifier' => ['required', 'string', 'max:190'],
            'password' => ['required'],
        ], [
            'identifier.required' => 'Please enter your email address or username.',
            'password.required' => 'Please enter your password.',
        ]);
        $identifier = mb_strtolower(trim($credentials['identifier']));
        $identifierLimiterKey = 'login:id:'.hash('sha256', $identifier);
        $ipLimiterKey = 'login:ip:'.$request->ip();
        if (
            RateLimiter::tooManyAttempts($identifierLimiterKey, 5)
            || RateLimiter::tooManyAttempts($ipLimiterKey, 20)
        ) {
            $this->logLoginFailure(null, $request, $identifier, 'Locked login attempt');

            return back()->withInput($request->only('identifier', 'remember'))
                ->withErrors(['identifier' => 'Invalid login credentials.']);
        }
        $submitConcernAfterLogin = $request->input('action') === 'submit-concern'
            || $this->isSubmitConcernIntended($request);

        $user = User::query()
            ->where(function ($query) use ($identifier) {
                $query->whereRaw('LOWER(email) = ?', [$identifier])
                    ->orWhereRaw('LOWER(username) = ?', [$identifier])
                    ->orWhere(function ($citizenQuery) use ($identifier) {
                        $citizenQuery->whereRaw('LOWER(id_number) = ?', [$identifier]);
                    });
            })
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $this->hitLoginLimiters($identifierLimiterKey, $ipLimiterKey);
            $this->logLoginFailure($user, $request, $identifier);

            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->withErrors([
                    'identifier' => 'Invalid login credentials.',
                ]);
        }

        if ($user->status === User::STATUS_SUSPENDED) {
            $this->hitLoginLimiters($identifierLimiterKey, $ipLimiterKey);
            $this->logLoginFailure($user, $request, $identifier, 'Blocked sign-in attempt for suspended account');

            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->withErrors([
                    'identifier' => 'This account is suspended. Please contact the Municipal Hall.',
                ]);
        }

        if ($user->status === User::STATUS_INACTIVE) {
            $this->logLoginFailure($user, $request, $identifier);

            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->withErrors(['identifier' => 'Your account has been deactivated. Please contact the System Administrator.']);
        }

        if (! in_array($user->role, ['admin', 'staff', 'sb_member', 'citizen'], true)) {
            $this->logLoginFailure($user, $request, $identifier);

            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->withErrors(['identifier' => 'Invalid login credentials.']);
        }

        if (
            in_array($user->role, ['staff', 'sb_member', 'admin'], true)
            && ($user->must_change_password
                || ($user->status === User::STATUS_PENDING && ! $user->is_activated))
        ) {
            $user->forceFill([
                'must_change_password' => true,
                'last_login_at' => now(),
            ])->save();
            $request->session()->forget([
                'staff_verification_user_id',
                'password_reset',
                'pending_activation_user_id',
                'pending_activation_email',
                'pending_activation_remember',
                'url.intended',
            ]);
            $request->session()->regenerate();
            Auth::login($user);
            $request->session()->regenerate();
            $request->session()->put('role_last_activity_at', now()->timestamp);
            RateLimiter::clear($identifierLimiterKey);
            AuditLogger::security('Signed in', 'Temporary password', $user);

            return redirect()->route('password.force.form');
        }

        if (
            $user->role === 'citizen'
            && ! $user->is_victoria_masterlist
            && $user->verified_at === null
            && $user->status === User::STATUS_PENDING
        ) {
            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->withErrors([
                    'identifier' => 'Your registration is awaiting Staff/Admin review. You will be able to sign in after approval.',
                ]);
        }

        if ($user->role === 'citizen' && ! $user->is_victoria_masterlist && $user->verified_at === null) {
            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->withErrors([
                    'identifier' => 'Invalid login credentials.',
                ]);
        }

        $alreadyActivated = $user->status === User::STATUS_ACTIVE
            || $user->is_activated
            || $user->email_verified_at !== null;
        $requiresActivation = ! $alreadyActivated
            && ($user->status === User::STATUS_PENDING
                || (! $user->is_activated && is_null($user->email_verified_at)));
        $offlineProvisioned = $requiresActivation
            && blank($user->email)
            && $user->must_change_password
            && ($user->role !== 'citizen' || $user->is_victoria_masterlist);

        if ($requiresActivation && ! $offlineProvisioned) {
            try {
                $activationCodeSent = app(EmailOtpService::class)
                    ->sendIfNotRecentlySent($user->email, 'masterlist_activation');
            } catch (ValidationException $exception) {
                return back()
                    ->withInput($request->only('identifier', 'remember'))
                    ->withErrors([
                        'identifier' => $exception->errors()['otp'][0] ?? 'The activation email could not be sent.',
                    ]);
            }

            $request->session()->forget([
                'staff_verification_user_id',
                'password_reset',
                'pending_activation_user_id',
                'pending_activation_email',
                'pending_activation_remember',
                'url.intended',
            ]);
            if ($submitConcernAfterLogin && $user->role === 'citizen') {
                $request->session()->put('guest_action_after_login', 'submit-concern');
            }
            $request->session()->regenerate();
            $request->session()->put([
                'pending_activation_user_id' => $user->id,
                'pending_activation_remember' => $request->boolean('remember'),
            ]);

            return redirect()->route('activation.show')
                ->with('status', $activationCodeSent
                    ? 'A 6-digit activation code has been sent to your registered email address.'
                    : 'An activation code was sent recently. Check your email, then enter the code below.');
        }

        if ($alreadyActivated) {
            $user->forceFill([
                'is_active' => true,
                'is_activated' => true,
                'email_verified_at' => $user->email_verified_at ?: now(),
                'status' => User::STATUS_ACTIVE,
            ])->save();
        } elseif ($offlineProvisioned) {
            $user->forceFill([
                'is_active' => true,
                'is_activated' => true,
                'verified_at' => $user->role === 'citizen' ? now() : $user->verified_at,
                'status' => User::STATUS_ACTIVE,
            ])->save();
            AuditLogger::security('Account activated', 'Temporary credentials without registered email', $user);
        }

        if ($user->status !== User::STATUS_ACTIVE || ! $user->is_active) {
            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->withErrors([
                    'identifier' => 'Your account is not active. Please contact the Municipal Hall.',
                ]);
        }

        $request->session()->forget([
            'staff_verification_user_id',
            'password_reset',
            'pending_activation_user_id',
            'pending_activation_email',
            'pending_activation_remember',
            'url.intended',
        ]);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->put('role_last_activity_at', now()->timestamp);
        RateLimiter::clear($identifierLimiterKey);

        AuditLogger::security('Signed in', 'Password', $user);

        if ($user->must_change_password) {
            if ($submitConcernAfterLogin && $user->role === 'citizen') {
                $request->session()->put('guest_action_after_login', 'submit-concern');
            }

            return redirect()->route('password.force');
        }

        if ($submitConcernAfterLogin && $user->role === 'citizen') {
            return redirect()->route('concerns.create');
        }

        return redirect()->intended(route($user->homeRoute()));
    }

    public function showActivation(Request $request)
    {
        $email = trim((string) (
            $request->query('email')
            ?: old('email')
            ?: $request->session()->get('pending_activation_email', '')
        ));
        $user = $this->pendingActivationUser($request, $email);
        if (! $user) {
            return $this->forgetPendingActivation($request);
        }

        return view('auth.activate-otp', [
            'user' => $user,
            'email' => $email ?: $user->email,
            'maskedEmail' => $this->maskEmail($user->email),
        ]);
    }

    public function verifyActivation(Request $request, EmailOtpService $emailOtpService)
    {
        $request->merge([
            'otp' => preg_replace('/\D+/', '', (string) $request->input('otp', '')),
        ]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ], [
            'email.required' => 'Please enter your registered email address.',
            'otp.required' => 'Please enter the 6-digit activation code.',
            'otp.digits' => 'The activation code must be 6 digits.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);

        $user = $this->pendingActivationUser($request, $data['email']);
        if (! $user) {
            return $this->forgetPendingActivation($request);
        }

        if (Hash::check($data['password'], $user->password)) {
            return back()->withErrors([
                'password' => 'Choose a new password different from your current one.',
            ])->withInput($request->only('email'));
        }

        if (! $emailOtpService->verify($user->email, 'masterlist_activation', $data['otp'])) {
            return back()->withErrors([
                'otp' => 'The activation code is incorrect or expired. Please request a new code.',
            ])->withInput($request->only('email'));
        }

        $activatedUser = DB::transaction(function () use ($user, $data) {
            $lockedUser = User::query()->lockForUpdate()->find($user->id);
            if (
                ! $lockedUser
                || $lockedUser->status !== User::STATUS_PENDING
                || $lockedUser->role !== 'citizen'
                || ! $lockedUser->is_victoria_masterlist
            ) {
                return null;
            }

            $lockedUser->forceFill([
                'password' => Hash::make($data['password']),
                'status' => User::STATUS_ACTIVE,
                'is_active' => true,
                'is_activated' => true,
                'must_change_password' => false,
                'email_verified_at' => now(),
                'verified_at' => now(),
                'password_changed_at' => now(),
                'last_login_at' => now(),
            ])->save();

            return $lockedUser;
        });
        if (! $activatedUser) {
            return $this->forgetPendingActivation($request);
        }
        $user = $activatedUser;

        $remember = (bool) $request->session()->pull('pending_activation_remember', false);
        $openConcernForm = $request->session()->pull('guest_action_after_login') === 'submit-concern'
            && $user->role === 'citizen';
        $request->session()->forget(['pending_activation_user_id', 'pending_activation_email', 'url.intended']);
        $request->session()->regenerate();
        Auth::login($user, $remember);
        $request->session()->regenerate();

        AuditLogger::security('Account activated', 'Email OTP verification', $user);
        AuditLogger::security('Signed in', 'Email OTP account activation', $user);

        $request->session()->put('role_last_activity_at', now()->timestamp);

        return redirect()->route($user->must_change_password
            ? 'password.force'
            : ($openConcernForm ? 'concerns.create' : $user->homeRoute()));
    }

    public function resendActivation(Request $request, EmailOtpService $emailOtpService)
    {
        $user = $this->pendingActivationUser($request, (string) $request->input('email', ''));
        if (! $user) {
            return $this->forgetPendingActivation($request);
        }

        try {
            $emailOtpService->send($user->email, 'masterlist_activation');
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput($request->only('email'));
        }

        return back()->with('status', 'A new 6-digit activation code has been sent.');
    }

    private function pendingActivationUser(Request $request, ?string $email = null): ?User
    {
        if (trim((string) $email) !== '') {
            $user = User::query()
                ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])
                ->first();
        } else {
            $userId = $request->session()->get('pending_activation_user_id');
            $user = $userId ? User::find($userId) : null;
        }

        if (! $user || $user->role !== 'citizen' || ! $user->is_victoria_masterlist
            || $user->status !== User::STATUS_PENDING) {
            return null;
        }

        $request->session()->put([
            'pending_activation_user_id' => $user->id,
            'pending_activation_email' => $user->email,
        ]);

        return $user;
    }

    private function forgetPendingActivation(Request $request)
    {
        $request->session()->forget([
            'pending_activation_user_id',
            'pending_activation_email',
            'pending_activation_remember',
        ]);

        return redirect()->route('login')->withErrors([
            'identifier' => 'Your activation session expired. Please sign in again.',
        ]);
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'••••@'.$domain;
    }

    /** Show the required first-sign-in password change screen. */
    public function showForcePasswordChange(Request $request)
    {
        $user = $request->user();
        if (! $user->must_change_password) {
            return redirect()->route($user->homeRoute());
        }

        return view('auth.force-password-change', ['user' => $user]);
    }

    /** Save the permanent password for a provisioned account. */
    public function updateForcePasswordChange(Request $request)
    {
        $user = $request->user();
        if (! $user->must_change_password) {
            return redirect()->route($user->homeRoute());
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', 'min:8', PasswordPolicy::rule()],
        ], [
            'password.min' => 'Use at least 8 characters.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);

        if (Hash::check($data['password'], $user->password)) {
            return back()->withErrors([
                'password' => 'Choose a new password different from your current one.',
            ]);
        }

        $officialRole = in_array($user->role, ['staff', 'sb_member', 'admin'], true);
        $changes = [
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ];
        if ($officialRole) {
            $changes += [
                'status' => User::STATUS_ACTIVE,
                'is_active' => true,
                'is_activated' => true,
                'email_verified_at' => now(),
                'verified_at' => now(),
            ];
        }
        $user->forceFill($changes)->save();

        AuditLogger::security(
            'Password changed',
            $officialRole ? 'First-sign-in provisioning password change' : 'Required first-sign-in password setup',
            $user,
        );

        $openConcernForm = $request->session()->pull('guest_action_after_login') === 'submit-concern'
            && $user->role === 'citizen';

        return redirect()
            ->route($openConcernForm ? 'concerns.create' : $user->homeRoute())
            ->with('status', 'Your new password has been saved.');
    }

    private function isSubmitConcernIntended(Request $request): bool
    {
        $intended = $request->session()->get('url.intended');
        if (! is_string($intended)) {
            return false;
        }

        return parse_url($intended, PHP_URL_PATH) === route('concerns.create', [], false);
    }

    private function logLoginFailure(?User $user, Request $request, string $identifier, string $event = 'Failed sign-in attempt'): void
    {
        AuditLog::create([
            'actor_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Unknown account',
            'actor_role' => $user?->role,
            'type' => 'audit',
            'event' => $event,
            'detail' => 'Failed authentication; identifier hash '.hash('sha256', $identifier),
            'ip_address' => $request->ip(),
        ]);
    }

    private function hitLoginLimiters(string $identifierLimiterKey, string $ipLimiterKey): void
    {
        RateLimiter::hit($identifierLimiterKey, 60);
        RateLimiter::hit($ipLimiterKey, 60);
    }

    public function logout(Request $request)
    {
        if (Auth::check()) {
            AuditLogger::security('Signed out', 'Account security');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('logged_out', true);
    }

}