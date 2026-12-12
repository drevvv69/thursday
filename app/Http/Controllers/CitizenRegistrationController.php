<?php

namespace App\Http\Controllers;

use App\Models\Barangay;
use App\Models\BarangayMasterlist;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EmailOtpService;
use App\Support\PasswordPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CitizenRegistrationController extends Controller
{
    private const PENDING_REGISTRATION = 'pending_citizen_registration';

    public function show()
    {
        return view('auth.register', [
            'barangays' => Barangay::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function register(Request $request, EmailOtpService $otpService)
    {
        $mode = $request->input('mode');
        $rules = [
            'mode' => ['required', Rule::in(['activate', 'new'])],
            'first_name' => ['required', 'string', 'max:80', 'regex:/^[\pL\s\'-]+$/u'],
            'middle_name' => ['nullable', 'string', 'max:80', 'regex:/^[\pL\s\'-]+$/u'],
            'last_name' => ['required', 'string', 'max:80', 'regex:/^[\pL\s\'-]+$/u'],
            'suffix' => ['nullable', Rule::in(['', 'Jr.', 'Sr.', 'II', 'III', 'IV'])],
            'barangay_id' => ['required', 'integer', Rule::exists('barangays', 'id')->where('is_active', true)],
            'birthdate' => ['required', 'date_format:Y-m-d', 'before:today'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ];
        if ($mode === 'new') {
            $rules['residency_proof'] = ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'];
        }
        $data = $request->validate($rules);
        $data['first_name'] = Str::squish($data['first_name']);
        $data['middle_name'] = filled($data['middle_name'] ?? null) ? Str::squish($data['middle_name']) : null;
        $data['last_name'] = Str::squish($data['last_name']);
        $data['suffix'] = filled($data['suffix'] ?? null) ? $data['suffix'] : null;
        $data['email'] = mb_strtolower(trim($data['email']));
        $data['password_hash'] = Hash::make($data['password']);
        unset($data['password'], $data['password_confirmation']);

        if (User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$data['email']])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'This email address is already associated with an account.',
            ]);
        }

        if ($mode === 'activate') {
            $match = $this->masterlistMatch($data, false);
            if (! $match) {
                $alreadyClaimed = $this->masterlistMatch($data, true);

                return back()->withInput()->with([
                    'activation_not_found' => ! $alreadyClaimed,
                    'activation_already_claimed' => (bool) $alreadyClaimed,
                ]);
            }
            $data['masterlist_id'] = $match->id;
            $purpose = 'citizen_activation';
        } else {
            try {
                $data['residency_proof_path'] = $this->storeResidencyProof($request);
            } catch (ValidationException $exception) {
                return back()->withInput()->withErrors($exception->errors());
            }
            $purpose = 'citizen_registration';
        }

        unset($data['residency_proof']);
        $request->session()->put(self::PENDING_REGISTRATION, $data);
        try {
            $otpService->send($data['email'], $purpose);
        } catch (ValidationException $exception) {
            $this->deletePendingProof($request);
            $request->session()->forget(self::PENDING_REGISTRATION);

            return back()->withInput()->withErrors($exception->errors());
        }

        return redirect()->route('register.verify.show')->with('status', 'A 6-digit verification code was sent to your email address.');
    }

    public function showVerification(Request $request)
    {
        $pending = $request->session()->get(self::PENDING_REGISTRATION);
        if (! is_array($pending) || empty($pending['email'])) {
            return redirect()->route('register');
        }

        return view('auth.registration-otp', [
            'email' => $this->maskEmail($pending['email']),
            'mode' => $pending['mode'],
        ]);
    }

    public function verify(Request $request, EmailOtpService $otpService)
    {
        $pending = $request->session()->get(self::PENDING_REGISTRATION);
        if (! is_array($pending) || empty($pending['email'])) {
            return redirect()->route('register');
        }
        $data = $request->validate(['otp' => ['required', 'digits:6']]);
        $purpose = $pending['mode'] === 'activate' ? 'citizen_activation' : 'citizen_registration';
        if (! $otpService->verify($pending['email'], $purpose, $data['otp'])) {
            return back()->withErrors(['otp' => 'The code is incorrect, expired, or has reached its attempt limit.']);
        }

        $user = DB::transaction(function () use ($pending) {
            if (User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$pending['email']])->exists()) {
                throw ValidationException::withMessages(['email' => 'This email address is already associated with an account.']);
            }

            $isMasterlist = $pending['mode'] === 'activate';
            $masterlistRow = null;
            if ($isMasterlist) {
                // RA 7160/DILG MC 2008-144: claim a single matching, unclaimed Barangay RBI record atomically.
                $masterlistRow = BarangayMasterlist::query()->whereKey($pending['masterlist_id'])
                    ->where('is_claimed', false)->lockForUpdate()->first();
                if (! $masterlistRow) {
                    throw ValidationException::withMessages([
                        'otp' => 'This resident record has already been claimed. Sign in or use Forgot password.',
                    ]);
                }
            }

            $name = trim(implode(' ', array_filter([
                $pending['first_name'],
                $pending['middle_name'] ?? null,
                $pending['last_name'],
                $pending['suffix'] ?? null,
            ])));
            $username = $this->uniqueUsername($pending['email']);
            $user = User::create([
                'name' => $name,
                'first_name' => $pending['first_name'],
                'middle_name' => $pending['middle_name'] ?? null,
                'last_name' => $pending['last_name'],
                'suffix' => $pending['suffix'] ?? null,
                'username' => $username,
                'email' => $pending['email'],
                'birthdate' => $pending['birthdate'],
                'barangay_id' => $pending['barangay_id'],
                'password' => $pending['password_hash'],
                'role' => 'citizen',
                'is_victoria_masterlist' => $isMasterlist,
                'is_active' => $isMasterlist,
                'is_activated' => true,
                'email_verified_at' => now(),
                'verified_at' => $isMasterlist ? now() : null,
                'status' => $isMasterlist ? User::STATUS_ACTIVE : User::STATUS_PENDING,
                'must_change_password' => false,
                'residency_proof_path' => $pending['residency_proof_path'] ?? null,
            ]);

            if ($masterlistRow) {
                $masterlistRow->forceFill([
                    'is_claimed' => true,
                    'claimed_user_id' => $user->id,
                ])->save();
            }

            // RA 10173: keep uploaded residency evidence private and available only for staff review.
            AuditLogger::security(
                $isMasterlist ? 'Resident account activated' : 'Citizen registration email verified',
                $isMasterlist ? 'Barangay RBI record claimed' : 'Pending residency review',
                $user,
            );

            return $user;
        });

        $request->session()->forget(self::PENDING_REGISTRATION);
        if ($user->is_victoria_masterlist) {
            $request->session()->regenerate();
            Auth::login($user);
            $request->session()->regenerate();

            return redirect()->route('citizen.dashboard')->with('status', 'Your resident account is active.');
        }

        return redirect()->route('login')->with(
            'status',
            'Your email is verified. Registration is pending residency verification by Municipal Staff/Admin; you can sign in after approval.'
        );
    }

    public function resend(Request $request, EmailOtpService $otpService)
    {
        $pending = $request->session()->get(self::PENDING_REGISTRATION);
        if (! is_array($pending) || empty($pending['email'])) {
            return redirect()->route('register');
        }

        try {
            $otpService->send($pending['email'], $pending['mode'] === 'activate' ? 'citizen_activation' : 'citizen_registration');
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', 'A new verification code was sent to your email address.');
    }

    private function masterlistMatch(array $data, bool $claimed): ?BarangayMasterlist
    {
        $normalizedFirstName = $this->normalizeNameForLookup($data['first_name']);
        $normalizedMiddleName = $this->normalizeNameForLookup($data['middle_name'] ?? null);
        $normalizedLastName = $this->normalizeNameForLookup($data['last_name']);
        $normalizedSuffix = $this->normalizeSuffixForLookup($data['suffix'] ?? null);

        return BarangayMasterlist::query()
            ->where('is_claimed', $claimed)
            ->where('barangay_id', $data['barangay_id'])
            ->whereDate('birthdate', $data['birthdate'])
            ->get()
            ->first(function (BarangayMasterlist $resident) use (
                $normalizedFirstName,
                $normalizedMiddleName,
                $normalizedLastName,
                $normalizedSuffix,
            ) {
                return $this->normalizeNameForLookup($resident->first_name) === $normalizedFirstName
                    && $this->normalizeNameForLookup($resident->middle_name) === $normalizedMiddleName
                    && $this->normalizeNameForLookup($resident->last_name) === $normalizedLastName
                    && $this->normalizeSuffixForLookup($resident->suffix) === $normalizedSuffix;
            });
    }

    private function normalizeNameForLookup(?string $value): string
    {
        $value = Str::ascii(Str::squish((string) $value));

        return mb_strtolower($value, 'UTF-8');
    }

    private function normalizeSuffixForLookup(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value), 'UTF-8');

        return in_array($value, ['', 'none'], true) ? '' : $value;
    }

    private function storeResidencyProof(Request $request): ?string
    {
        if (! $request->hasFile('residency_proof')) {
            return null;
        }

        $file = $request->file('residency_proof');
        if (preg_match('/\.[^\/.]+\.[^\/.]+$/i', $file->getClientOriginalName())) {
            throw ValidationException::withMessages(['residency_proof' => 'Double file extensions are not allowed.']);
        }
        $handle = fopen($file->getRealPath(), 'rb');
        $signature = $handle ? fread($handle, 16) : '';
        if ($handle) {
            fclose($handle);
        }
        if (
            ! str_starts_with($signature, "\xFF\xD8\xFF")
            && ! str_starts_with($signature, "\x89PNG\r\n\x1A\n")
        ) {
            throw ValidationException::withMessages(['residency_proof' => 'Upload a valid JPG or PNG image.']);
        }

        $storedPath = $file->store('residency-proofs', 'local');
        if (! $storedPath) {
            throw ValidationException::withMessages(['residency_proof' => 'The residency proof could not be stored. Please try again.']);
        }

        return $storedPath;
    }

    private function deletePendingProof(Request $request): void
    {
        $path = $request->session()->get(self::PENDING_REGISTRATION.'.residency_proof_path');
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    private function uniqueUsername(string $email): string
    {
        $base = Str::slug(Str::before($email, '@'), '.') ?: 'citizen';
        $username = $base;
        $suffix = 1;
        while (User::withTrashed()->whereRaw('LOWER(username) = ?', [mb_strtolower($username)])->exists()) {
            $username = $base.'.'.$suffix++;
        }

        return $username;
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'••••@'.$domain;
    }
}
