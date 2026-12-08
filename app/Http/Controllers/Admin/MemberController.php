<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\Committee;
use App\Models\User;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\ViolationStrikeManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use App\Support\PasswordPolicy;
use App\Support\PsnFormatter;
use App\Support\TemporaryPasswordGenerator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin account management and master list provisioning. */
class MemberController extends Controller
{
    public function citizenCsvTemplate()
    {
        return response()->streamDownload(function () {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['id_number', 'full_name', 'email', 'birthdate', 'role', 'barangay'], ',', '"', '');
            fclose($output);
        }, 'account-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importCitizens(Request $request)
    {
        $request->validate([
            'accounts_csv' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $handle = fopen($request->file('accounts_csv')->getRealPath(), 'rb');
        if ($handle === false) {
            return back()->withErrors(['account_import' => 'The uploaded CSV could not be read.']);
        }

        $rows = [];
        try {
            $headers = fgetcsv($handle, null, ',', '"', '');
            if (! is_array($headers) || $headers === []) {
                return back()->withErrors(['account_import' => 'The CSV file is empty or has no header row.']);
            }

            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
            $headers = array_map(fn ($header) => strtolower(trim((string) $header)), $headers);
            if (count(array_unique($headers)) !== count($headers)) {
                return back()->withErrors(['account_import' => 'The CSV contains duplicate column names.']);
            }

            $requiredHeaders = ['id_number', 'full_name', 'email', 'birthdate', 'role', 'barangay'];
            if (array_diff($requiredHeaders, $headers) !== []) {
                return back()->withErrors(['account_import' => 'The CSV must include these columns: '.implode(', ', $requiredHeaders).'.']);
            }

            $line = 1;
            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $line++;
                if (count($values) === 1 && trim((string) $values[0]) === '') {
                    continue;
                }
                if (count($values) > count($headers)) {
                    return back()->withErrors(['account_import' => "CSV row {$line} has more values than the header."]);
                }

                $values = array_pad($values, count($headers), '');
                $row = array_combine($headers, $values);
                if (! is_array($row) || collect($row)->every(fn ($value) => trim((string) $value) === '')) {
                    continue;
                }

                $rows[] = ['line' => $line, 'data' => $row];
                if (count($rows) > 20) {
                    return back()->withErrors(['account_import' => 'A CSV import can contain at most 20 account rows.']);
                }
            }
        } finally {
            fclose($handle);
        }

        if ($rows === []) {
            return back()->withErrors(['account_import' => 'The CSV contains no account rows to import.']);
        }

        $prepared = [];
        $seenEmails = [];
        $seenIds = [];
        $seenCitizenIdentities = [];
        foreach ($rows as $item) {
            $row = $item['data'];
            $line = $item['line'];
            $idNumber = trim((string) ($row['id_number'] ?? ''));
            $name = trim((string) ($row['full_name'] ?? ''));
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            $birthdate = trim((string) ($row['birthdate'] ?? ''));
            $role = strtolower(trim((string) ($row['role'] ?? '')));
            $barangay = trim((string) ($row['barangay'] ?? ''));
            $barangay = $barangay !== '' ? $barangay : null;

            $validator = Validator::make(compact('idNumber', 'name', 'email', 'birthdate', 'role', 'barangay'), [
                'idNumber' => ['required', 'string', 'max:60'],
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:190'],
                'birthdate' => ['required', 'date', 'before:today'],
                'role' => ['required', Rule::in(['citizen', 'sb'])],
                'barangay' => ['nullable', 'string', 'max:60', Rule::exists('barangays', 'name')],
            ]);
            if ($validator->fails()) {
                return back()->withErrors(['account_import' => "CSV row {$line}: ".implode(' ', $validator->errors()->all())]);
            }
            if ($role === 'citizen' && $barangay === null) {
                return back()->withErrors(['account_import' => "CSV row {$line}: barangay is required for citizen accounts."]);
            }

            $idKey = strtolower($idNumber);
            if (isset($seenEmails[$email])) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the email is duplicated in this file."]);
            }
            if (isset($seenIds[$idKey])) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the ID number is duplicated in this file."]);
            }
            $seenEmails[$email] = true;
            $seenIds[$idKey] = true;

            $mappedRole = $role === 'sb' ? 'sb_member' : 'citizen';
            $existingUser = User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->first();
            if ($existingUser && $existingUser->status === User::STATUS_SUSPENDED) {
                return back()->withErrors(['account_import' => "CSV row {$line}: ".$this->suspendedCitizenWarning($existingUser)]);
            }
            if ($existingUser && $existingUser->trashed()) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the email belongs to a deleted account."]);
            }
            if ($existingUser && $existingUser->role !== $mappedRole) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the email is already assigned to a different role."]);
            }

            $existingIdUser = User::withTrashed()->whereRaw('LOWER(TRIM(id_number)) = ?', [$idKey])->first();
            if ($existingIdUser && $existingIdUser->status === User::STATUS_SUSPENDED) {
                return back()->withErrors(['account_import' => "CSV row {$line}: ".$this->suspendedCitizenWarning($existingIdUser)]);
            }
            if ($existingIdUser && (! $existingUser || $existingIdUser->id !== $existingUser->id)) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the ID number is already assigned to another account."]);
            }

            if ($mappedRole === 'citizen') {
                $identityKey = $this->citizenIdentityKey($name, $birthdate);
                if (isset($seenCitizenIdentities[$identityKey])) {
                    return back()->withErrors(['account_import' => "CSV row {$line}: this citizen's first name, last name, and birthdate are duplicated in this file."]);
                }
                $seenCitizenIdentities[$identityKey] = true;

                $identityMatch = $this->findCitizenIdentity($name, $birthdate, $existingUser?->id);
                if ($identityMatch?->status === User::STATUS_SUSPENDED) {
                    return back()->withErrors(['account_import' => "CSV row {$line}: ".$this->suspendedCitizenWarning($identityMatch)]);
                }
                if ($identityMatch) {
                    return back()->withErrors(['account_import' => "CSV row {$line}: another citizen account already uses this first name, last name, and birthdate."]);
                }
            }

            $barangayId = $barangay !== null ? (int) Barangay::query()->where('name', $barangay)->value('id') : null;
            [$firstName, $lastName] = $this->nameParts($name);
            $prepared[] = [
                'line' => $line,
                'id_number' => $idNumber,
                'name' => $name,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'birthdate' => $birthdate,
                'barangay_id' => $barangayId,
                'role' => $mappedRole,
                'existing_user_id' => $existingUser?->id,
            ];
        }

        $result = DB::transaction(function () use ($prepared) {
            $added = 0;
            $updated = 0;
            foreach ($prepared as $account) {
                $idMatch = User::withTrashed()
                    ->whereRaw('LOWER(TRIM(id_number)) = ?', [mb_strtolower(trim($account['id_number']))])
                    ->lockForUpdate()
                    ->first();
                if ($idMatch && (int) $idMatch->id !== (int) $account['existing_user_id']) {
                    if ($idMatch->status === User::STATUS_SUSPENDED) {
                        throw ValidationException::withMessages([
                            'account_import' => "CSV row {$account['line']}: ".$this->suspendedCitizenWarning($idMatch),
                        ]);
                    }
                    throw ValidationException::withMessages([
                        'account_import' => "CSV row {$account['line']}: the Citizen ID or account ID is already assigned to another account.",
                    ]);
                }

                if ($account['existing_user_id'] !== null) {
                    $user = User::query()->whereKey($account['existing_user_id'])->lockForUpdate()->first();
                    if (! $user || $user->role !== $account['role']) {
                        throw ValidationException::withMessages([
                            'account_import' => "CSV row {$account['line']}: the existing account changed during import. Please upload the CSV again.",
                        ]);
                    }
                    if ($user->status === User::STATUS_SUSPENDED) {
                        throw ValidationException::withMessages([
                            'account_import' => "CSV row {$account['line']}: ".$this->suspendedCitizenWarning($user),
                        ]);
                    }
                    $identityMatch = $account['role'] === 'citizen' ? $this->findCitizenIdentity(
                        $account['name'],
                        $account['birthdate'],
                        $user->id,
                    ) : null;
                    if ($identityMatch?->status === User::STATUS_SUSPENDED) {
                        throw ValidationException::withMessages([
                            'account_import' => "CSV row {$account['line']}: ".$this->suspendedCitizenWarning($identityMatch),
                        ]);
                    }
                    if ($identityMatch) {
                        throw ValidationException::withMessages([
                            'account_import' => "CSV row {$account['line']}: another citizen account already uses this first name, last name, and birthdate.",
                        ]);
                    }

                    $profile = [
                        'name' => $account['name'],
                        'first_name' => $account['first_name'],
                        'last_name' => $account['last_name'],
                        'barangay_id' => $account['barangay_id'],
                    ];
                    $alreadyActivated = $user->status === User::STATUS_ACTIVE
                        || $user->is_activated
                        || $user->email_verified_at !== null;
                    if (! in_array($user->status, [User::STATUS_INACTIVE, User::STATUS_SUSPENDED], true)) {
                        if ($alreadyActivated) {
                            $profile += [
                                'is_active' => true,
                                'is_activated' => true,
                                'email_verified_at' => $user->email_verified_at ?: now(),
                                'status' => User::STATUS_ACTIVE,
                            ];
                        } else {
                            $profile += [
                                'id_number' => $account['id_number'],
                                'birthdate' => $account['birthdate'],
                                'barangay_id' => $account['barangay_id'],
                                'password' => Hash::make(TemporaryPasswordGenerator::generate($account['id_number'], $account['birthdate'])),
                                'is_active' => false,
                                'is_activated' => false,
                                'email_verified_at' => null,
                                'verified_at' => null,
                                'must_change_password' => true,
                                'status' => User::STATUS_PENDING,
                            ];
                        }
                    }
                    if ($user->role === 'citizen') {
                        $profile['is_victoria_masterlist'] = true;
                    }
                    $user->forceFill($profile)->save();
                    AuditLogger::security('Master list account updated', $user->username);
                    $updated++;
                    continue;
                }

                $emailMatch = User::withTrashed()
                    ->whereRaw('LOWER(TRIM(email)) = ?', [$account['email']])
                    ->lockForUpdate()
                    ->first();
                if ($emailMatch?->status === User::STATUS_SUSPENDED) {
                    throw ValidationException::withMessages([
                        'account_import' => "CSV row {$account['line']}: ".$this->suspendedCitizenWarning($emailMatch),
                    ]);
                }
                if ($emailMatch) {
                    throw ValidationException::withMessages([
                        'account_import' => "CSV row {$account['line']}: the email is already assigned to another account.",
                    ]);
                }

                $identityMatch = $account['role'] === 'citizen' ? $this->findCitizenIdentity(
                    $account['name'],
                    $account['birthdate'],
                ) : null;
                if ($identityMatch?->status === User::STATUS_SUSPENDED) {
                    throw ValidationException::withMessages([
                        'account_import' => "CSV row {$account['line']}: ".$this->suspendedCitizenWarning($identityMatch),
                    ]);
                }
                if ($identityMatch) {
                    throw ValidationException::withMessages([
                        'account_import' => "CSV row {$account['line']}: another citizen account already uses this first name, last name, and birthdate.",
                    ]);
                }

                $username = $this->usernameFor($account['email']);
                $user = new User([
                    'name' => $account['name'],
                    'first_name' => $account['first_name'],
                    'last_name' => $account['last_name'],
                    'username' => $username,
                    'email' => $account['email'],
                    'id_number' => $account['id_number'],
                    'birthdate' => $account['birthdate'],
                    'password' => Hash::make(TemporaryPasswordGenerator::generate($account['id_number'], $account['birthdate'])),
                    'must_change_password' => true,
                    'is_victoria_masterlist' => $account['role'] === 'citizen',
                    'is_active' => false,
                    'is_activated' => false,
                    'email_verified_at' => null,
                    'status' => User::STATUS_PENDING,
                    'password_changed_at' => null,
                    'role' => $account['role'],
                ]);
                $user->save();
                AuditLogger::security('Master list account imported', $username.' · '.$account['role']);
                $added++;
            }

            return compact('added', 'updated');
        });

        return back()->with('status', $result['added'].' account(s) added and '.$result['updated'].' matching account(s) updated. New accounts use the ID number followed by the birthdate in YYMMDD format, then activate by email.');
    }

    public function store(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);
        $data = $request->validate([
            'role' => ['required', Rule::in(['citizen', 'sb'])],
            'id_number' => ['required', 'string', 'max:60'],
            'full_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'birthdate' => ['required', 'date', 'before:today'],
            'barangay' => [
                $request->input('role') === 'citizen' ? 'required' : 'nullable',
                'string',
                'max:60',
                Rule::exists('barangays', 'name'),
            ],
        ]);

        $emailMatch = User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$data['email']])->first();
        $idMatch = User::withTrashed()->whereRaw('LOWER(TRIM(id_number)) = ?', [mb_strtolower(trim($data['id_number']))])->first();
        $identityMatch = $data['role'] === 'citizen'
            ? $this->findCitizenIdentity($data['full_name'], $data['birthdate'])
            : null;

        foreach ([$emailMatch, $idMatch, $identityMatch] as $matchedUser) {
            if ($matchedUser?->status === User::STATUS_SUSPENDED) {
                return back()->withErrors([
                    'full_name' => $this->suspendedCitizenWarning($matchedUser),
                ])->withInput();
            }
        }

        if ($emailMatch) {
            return back()->withErrors([
                'email' => 'An account already exists with this email address.',
            ])->withInput();
        }
        if ($idMatch) {
            return back()->withErrors([
                'id_number' => 'This Citizen ID or account ID is already assigned to an existing account.',
            ])->withInput();
        }
        if ($identityMatch) {
            return back()->withErrors([
                'full_name' => 'A citizen account already exists with this first name, last name, and birthdate.',
            ])->withInput();
        }

        $barangayId = ! empty($data['barangay'])
            ? (int) Barangay::query()->where('name', $data['barangay'])->value('id')
            : null;

        $name = trim($data['full_name']);
        [$firstName, $lastName] = $this->nameParts($name);
        $role = $data['role'] === 'sb' ? 'sb_member' : 'citizen';
        $email = mb_strtolower(trim($data['email']));
        $idNumber = trim($data['id_number']);
        $user = DB::transaction(function () use ($data, $name, $firstName, $lastName, $role, $barangayId, $email, $idNumber) {
            $emailMatch = User::withTrashed()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                ->lockForUpdate()
                ->first();
            $idMatch = User::withTrashed()
                ->whereRaw('LOWER(TRIM(id_number)) = ?', [mb_strtolower($idNumber)])
                ->lockForUpdate()
                ->first();
            $identityMatch = $data['role'] === 'citizen'
                ? $this->findCitizenIdentity($data['full_name'], $data['birthdate'])
                : null;

            foreach ([$emailMatch, $idMatch, $identityMatch] as $matchedUser) {
                if ($matchedUser?->status === User::STATUS_SUSPENDED) {
                    throw ValidationException::withMessages([
                        'full_name' => $this->suspendedCitizenWarning($matchedUser),
                    ]);
                }
            }

            if ($emailMatch) {
                throw ValidationException::withMessages([
                    'email' => 'An account already exists with this email address.',
                ]);
            }
            if ($idMatch) {
                throw ValidationException::withMessages([
                    'id_number' => 'This Citizen ID or account ID is already assigned to an existing account.',
                ]);
            }
            if ($identityMatch) {
                throw ValidationException::withMessages([
                    'full_name' => 'A citizen account already exists with this first name, last name, and birthdate.',
                ]);
            }

            $user = new User([
                'name' => $name,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'username' => $this->usernameFor($email),
                'email' => $email,
                'id_number' => $idNumber,
                'birthdate' => $data['birthdate'],
                'barangay_id' => $barangayId,
                'password' => Hash::make(TemporaryPasswordGenerator::generate($idNumber, $data['birthdate'])),
                'must_change_password' => true,
                'is_victoria_masterlist' => $role === 'citizen',
                'is_active' => false,
                'is_activated' => false,
                'email_verified_at' => null,
                'status' => User::STATUS_PENDING,
                'role' => $role,
            ]);
            $user->save();

            return $user;
        });
        $username = $user->username;

        AuditLogger::security('Master list account created', $username.' · '.$role);

        return back()->with('status', 'Account created. The initial password is the ID number followed by the birthdate in YYMMDD format; the user must verify their email and choose a new password.');
    }

    private function usernameFor(string $email): string
    {
        $localPart = Str::before($email, '@');
        $base = Str::of($localPart)->lower()->replaceMatches('/[^a-z0-9_-]+/', '_')->trim('_')->substr(0, 60)->toString();
        $base = $base !== '' ? $base : 'account';
        $username = $base;
        $suffix = 1;

        while (User::withTrashed()->whereRaw('LOWER(username) = ?', [strtolower($username)])->exists()) {
            $suffixText = '_'.$suffix++;
            $username = substr($base, 0, 60 - strlen($suffixText)).$suffixText;
        }

        return $username;
    }

    private function findCitizenIdentity(string $name, string $birthdate, ?int $exceptUserId = null): ?User
    {
        [$firstName, $lastName] = $this->nameParts($name);
        $normalizedName = $this->normalizedFullName($firstName, $lastName);
        $normalizedBirthdate = Carbon::parse($birthdate)->toDateString();

        return User::withTrashed()
            ->where('role', 'citizen')
            ->whereDate('birthdate', $normalizedBirthdate)
            ->when($exceptUserId !== null, fn ($query) => $query->where('id', '!=', $exceptUserId))
            ->lockForUpdate()
            ->get(['id', 'name', 'first_name', 'last_name', 'birthdate', 'email', 'id_number', 'status'])
            ->first(function (User $user) use ($normalizedName) {
                $firstName = trim((string) $user->first_name);
                $lastName = trim((string) $user->last_name);
                if ($firstName === '' || $lastName === '') {
                    [$firstName, $lastName] = $this->nameParts($user->name);
                }

                return $this->normalizedFullName($firstName, $lastName) === $normalizedName;
            });
    }

    private function citizenIdentityKey(string $name, string $birthdate): string
    {
        [$firstName, $lastName] = $this->nameParts($name);

        return implode('|', [
            $this->normalizedFullName($firstName, $lastName),
            Carbon::parse($birthdate)->toDateString(),
        ]);
    }

    private function nameParts(string $name): array
    {
        $name = Str::squish($name);
        $firstName = Str::before($name, ' ');

        return [$firstName, trim(substr($name, strlen($firstName)))];
    }

    private function normalizedFullName(string $firstName, string $lastName): string
    {
        return mb_strtolower(Str::squish($firstName.' '.$lastName));
    }

    private function suspendedCitizenWarning(User $user): string
    {
        $citizenId = filled($user->id_number) ? $user->id_number : 'Unavailable';

        return "A matching citizen account is currently suspended. Citizen ID: {$citizenId}. Status: Suspended (active suspension).";
    }

    public function update(Request $request, User $member)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);
        if ($member->role === 'citizen') {
            $rawPsn = (string) $request->input('psn', '');
            $request->merge(['psn' => PsnFormatter::normalize($rawPsn) ?? $rawPsn]);
        }

        $rules = [
            'name' => ['required','string','max:120'],
            'username' => ['required','string','alpha_dash','max:60','unique:users,username,'.$member->id],
            'email' => ['required','email','max:190','unique:users,email,'.$member->id],
            'mobile' => ['nullable','string','max:32','unique:users,mobile,'.$member->id],
            'id_number' => ['nullable', 'string', 'max:60', Rule::unique('users', 'id_number')->ignore($member->id)],
            'birthdate' => ['nullable', 'date', 'before:today'],
        ];
        if (! $member->isAdmin()) {
            $rules['barangay'] = [
                $member->role === 'citizen' ? 'required' : 'nullable',
                'string',
                'max:60',
                Rule::exists('barangays', 'name'),
            ];
        }
        if ($member->role === 'citizen') {
            $rules['psn'] = [
                $member->psn ? 'required' : 'nullable',
                'string',
                'regex:/^\d{4}-\d{4}-\d{4}$/',
                Rule::unique('users', 'psn')->ignore($member->id),
            ];
        }
        if ($member->isSbMember()) {
            $request->merge(['committees' => $request->input('committees', [])]);
            $rules['committees'] = ['array'];
            $rules['committees.*'] = ['required', 'string', 'distinct', Rule::exists('committees', 'key')];
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return redirect()
                ->route('admin.members.index', ['edit_member' => $member->id])
                ->withErrors($validator, 'editMember')
                ->withInput();
        }
        $data = $validator->validated();
        $emailChanged = strtolower((string) $member->email) !== strtolower($data['email']);
        if ($emailChanged && ! $member->isAdmin() && (empty($data['id_number']) || empty($data['birthdate']))) {
            return redirect()
                ->route('admin.members.index', ['edit_member' => $member->id])
                ->withErrors([
                    'id_number' => 'An ID number and birthdate are required to regenerate the temporary password after changing email.',
                ], 'editMember')
                ->withInput();
        }

        $changes = [
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'mobile' => $data['mobile'] ?? null,
            'id_number' => $data['id_number'] ?? null,
            'birthdate' => $data['birthdate'] ?? null,
            ...($member->role === 'citizen' ? ['psn' => $data['psn']] : []),
        ];
        if (! $member->isAdmin() && array_key_exists('barangay', $data)) {
            $changes['barangay_id'] = ! empty($data['barangay'])
                ? Barangay::query()->where('name', $data['barangay'])->value('id')
                : null;
        }
        if ($emailChanged && ! $member->isAdmin()) {
            $changes += [
                'password' => Hash::make(TemporaryPasswordGenerator::generate($data['id_number'], $data['birthdate'])),
                'is_activated' => false,
                'email_verified_at' => null,
                'verified_at' => null,
                'password_changed_at' => null,
                'must_change_password' => true,
            ];
            if ($member->status !== User::STATUS_INACTIVE) {
                $changes['is_active'] = false;
                $changes['status'] = User::STATUS_PENDING;
            }
        }
        $committeeConflict = null;
        DB::transaction(function () use ($member, $changes, $data, &$committeeConflict) {
            if ($member->isSbMember()) {
                $committeeConflict = $this->syncCommittees($member, $data['committees']);
                if ($committeeConflict !== null) {
                    return;
                }
            }

            $member->forceFill($changes)->save();
        });

        if ($committeeConflict !== null) {
            return redirect()
                ->route('admin.members.index', ['edit_member' => $member->id])
                ->withErrors(['committees' => $committeeConflict], 'editMember')
                ->withInput();
        }
        AuditLogger::security('Account edited',$member->username.' · '.$member->roleLabel());

        return back()->with('status','Account updated.');
    }

    private function syncCommittees(User $member, array $keys): ?string
    {
        $keys = array_values(array_unique($keys));
        sort($keys);

        Committee::query()
            ->whereIn('key', $keys)
            ->orderBy('key')
            ->lockForUpdate()
            ->get(['key']);

        $occupiedKeys = DB::table('committee_assignments')
            ->whereIn('committee_key', $keys)
            ->where('user_id', '<>', $member->id)
            ->lockForUpdate()
            ->pluck('committee_key')
            ->all();

        if ($occupiedKeys !== []) {
            $occupiedNames = Committee::query()
                ->whereIn('key', $occupiedKeys)
                ->orderBy('name')
                ->pluck('name')
                ->all();

            return implode(', ', $occupiedNames).' '.(count($occupiedNames) === 1 ? 'is' : 'are').' already assigned to another SB member.';
        }

        $previousKeys = $member->committeeAssignments()
            ->orderBy('committees.key')
            ->pluck('committees.key')
            ->all();
        sort($previousKeys);

        $member->committeeAssignments()->sync($keys);
        $member->forceFill(['committees' => $keys === [] ? null : $keys])->save();

        if ($previousKeys !== $keys) {
            $labels = Committee::query()
                ->whereIn('key', array_unique(array_merge($previousKeys, $keys)))
                ->pluck('name', 'key');
            $format = fn (array $assignedKeys) => $assignedKeys === []
                ? 'Unassigned'
                : collect($assignedKeys)->map(fn ($key) => $labels[$key] ?? $key)->implode(', ');

            AuditLogger::security(
                'SB committee assignment updated',
                $member->username.' · '.$format($previousKeys).' → '.$format($keys)
            );
        }

        return null;
    }

    public function toggle(Request $request, User $member, ViolationStrikeManager $strikeManager)
    {
        if ($member->isAdmin() && $member->id === $request->user()->id) {
            return back()->withErrors(['members'=>'You cannot deactivate or reactivate your own administrator account.']);
        }
        if ($member->role === 'citizen' && $strikeManager->activeCount($member) >= 3) {
            $strikeManager->reconcile($member, (int) $member->violation_count);
            return back()->withErrors(['members' => 'This citizen is suspended at strike 3 and cannot be reactivated. Dismiss a violation to review the account state.']);
        }
        if ($member->status === User::STATUS_SUSPENDED) {
            return back()->withErrors(['members' => 'A strike suspension can only be lifted by dismissing a violation record.']);
        }
        $deactivate = $member->status !== User::STATUS_INACTIVE;
        $alreadyActivated = $member->is_activated || $member->email_verified_at !== null;
        $status = $deactivate ? User::STATUS_INACTIVE
            : ($alreadyActivated ? User::STATUS_ACTIVE : User::STATUS_PENDING);
        $member->forceFill([
            'is_active' => $status === User::STATUS_ACTIVE,
            'is_activated' => $status === User::STATUS_ACTIVE ? true : $member->is_activated,
            'email_verified_at' => $status === User::STATUS_ACTIVE
                ? ($member->email_verified_at ?: now())
                : $member->email_verified_at,
            'status' => $status,
        ])->save();
        AuditLogger::security($deactivate ? 'Account deactivated' : 'Account reactivated', $member->username);

        return back()->with('status', $deactivate ? 'Account deactivated.' : ($status === User::STATUS_PENDING
            ? 'Account returned to pending email activation.'
            : 'Account reactivated.'));
    }

    public function changePassword(Request $request, User $member)
    {
        $data = $request->validateWithBag('changePassword', [
            'change_password_member_id' => ['required', 'in:'.$member->id],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ], [
            'change_password_member_id.in' => 'The account selection is invalid. Please try again.',
            'password.confirmed' => 'The two passwords do not match.',
            'password.min' => 'Use at least 8 characters.',
        ]);

        $member->forceFill([
            'password' => Hash::make($data['password']),
            'password_changed_at' => now(),
            'must_change_password' => false,
        ])->save();
        AuditLogger::security('Account password changed', $member->username);

        return back()->with('status', 'Password changed for '.$member->username.'.');
    }

    /** List and filter system accounts for administration. */
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $role = $request->query('role');
        $status = $request->query('status');
        $members = User::query()
            ->with(['committeeAssignments', 'barangay'])
            ->when($q !== '', fn ($query) => $query->where(function ($where) use ($q) {
                $like = '%'.$q.'%';
                $where->where('name','like',$like)
                    ->orWhere('username','like',$like)
                    ->orWhere('email','like',$like)
                    ->orWhere('id_number','like',$like)
                    ->orWhere('psn','like',$like);

                $psnDigits = PsnFormatter::digits($q);
                if ($psnDigits !== '') {
                    $where->orWhereRaw("REPLACE(psn, '-', '') LIKE ?", ['%'.$psnDigits.'%']);
                }
            }))
            ->when($role && in_array($role,['citizen','sb_member','admin'],true), fn ($query) => $query->where('role',$role))
            ->when($status && in_array($status,[User::STATUS_ACTIVE, User::STATUS_PENDING, User::STATUS_INACTIVE, User::STATUS_SUSPENDED],true), fn ($query) => $query->where('status',$status))
            ->orderByDesc('is_active')->orderBy('name')->get();
        return view('admin.members', [
            'members' => $members,
            'committees' => Committee::query()
                ->leftJoin('committee_assignments as assignments', 'committees.key', '=', 'assignments.committee_key')
                ->leftJoin('users as assigned_sb', 'assigned_sb.id', '=', 'assignments.user_id')
                ->select('committees.*', 'assignments.user_id as assigned_user_id', 'assigned_sb.name as assigned_user_name')
                ->orderBy('committees.name')
                ->get(),
            'barangays' => Barangay::query()->orderBy('name')->get(),
            'filters' => ['q'=>$q,'role'=>$role,'status'=>$status],
            'activity' => AuditLog::latest()->limit(10)->get(),
        ]);
    }

    /** Remove an account. Administrator accounts (including your own) cannot be removed here. */
    public function destroy(Request $request, User $member)
    {
        if ($member->isAdmin()) {
            return back()->withErrors(['members' => 'Administrator accounts cannot be deleted.']);
        }
        if ($member->status !== User::STATUS_INACTIVE) {
            return back()->withErrors(['members'=>'Deactivate this account before it can be permanently deleted.']);
        }
        $request->validateWithBag('remove', [
            'username_confirm' => ['required','in:'.$member->username],
        ], ['username_confirm.in'=>'The username you typed does not match.']);

        $label = $member->name.' · '.$member->email.' · '.$member->roleLabel();
        $member->delete();

        AuditLogger::security('Account removed', $label);

        return back()->with('status', 'The account was removed. Its history was kept.');
    }
}
