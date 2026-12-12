<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\BarangayMasterlist;
use App\Models\Committee;
use App\Models\User;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\EmailOtpService;
use App\Services\ViolationStrikeManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use App\Support\PasswordPolicy;
use App\Support\PsnFormatter;
use App\Support\TemporaryPasswordGenerator;
use App\Support\SimpleReportPdf;
use App\Support\SimpleSpreadsheetXlsx;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Admin account management and master list provisioning. */
class MemberController extends Controller
{
    public function residentRegistryTemplate()
    {
        return response()->streamDownload(function () {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['first_name', 'middle_name', 'last_name', 'birthdate', 'barangay'], ',', '"', '');
            fputcsv($output, ['Juan', 'Santos', 'Dela Cruz', '1998-04-12', 'Poblacion I'], ',', '"', '');
            fputcsv($output, ['Ana', '', 'Reyes', '2001-11-23', 'Babangonan'], ',', '"', '');
            fclose($output);
        }, 'barangay-rbi-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importResidentRegistry(Request $request)
    {
        $request->validate([
            'resident_registry_file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ]);
        $file = $request->file('resident_registry_file');
        $isExcel = strtolower($file->getClientOriginalExtension()) === 'xlsx';
        if ($isExcel) {
            try {
                $rows = SimpleSpreadsheetXlsx::readFirstWorksheet($file->getRealPath());
            } catch (\RuntimeException|\UnexpectedValueException $exception) {
                return back()->withErrors(['resident_registry_file' => 'The uploaded Excel workbook could not be read.']);
            }
            if ($rows === []) {
                return back()->withErrors(['resident_registry_file' => 'The workbook is empty or has no header row.']);
            }
            $headers = array_shift($rows);
        } else {
            $handle = fopen($file->getRealPath(), 'rb');
            if ($handle === false) {
                return back()->withErrors(['resident_registry_file' => 'The uploaded CSV could not be read.']);
            }
            try {
                $headers = fgetcsv($handle, null, ',', '"', '');
                $rows = [];
                while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                    $rows[] = $row;
                }
            } finally {
                fclose($handle);
            }
        }

        if (! is_array($headers) || $headers === []) {
            return back()->withErrors(['resident_registry_file' => 'The file is empty or has no header row.']);
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($header) => strtolower(trim((string) $header)), $headers);
        $expected = ['first_name', 'middle_name', 'last_name', 'birthdate', 'barangay'];
        if ($headers !== $expected) {
            AuditLogger::security(
                'Barangay RBI bulk import rejected',
                'Invalid headers; import_type=rbi'
            );
            return back()->withErrors([
                'resident_registry_file' => 'Invalid CSV headers. Expected: first_name, middle_name, last_name, birthdate, barangay.',
            ]);
        }
        if (count($rows) > 1000) {
            return back()->withErrors(['resident_registry_file' => 'Import no more than 1,000 resident records at a time.']);
        }

        $seen = [];
        $inserted = 0;
        $skipped = 0;
        $failed = [];
        foreach ($rows as $offset => $rowValues) {
            $line = $offset + 2;
            if (count($rowValues) === 1 && trim((string) $rowValues[0]) === '') {
                continue;
            }
            if (count($rowValues) > count($headers)) {
                $failed[] = "Row {$line}: has more values than the header.";
                continue;
            }
            $row = array_combine($headers, array_pad($rowValues, count($headers), ''));
            if (! is_array($row)) {
                $failed[] = "Row {$line}: could not read the row.";
                continue;
            }
            $birthdate = trim((string) ($row['birthdate'] ?? ''));
            if ($isExcel && is_numeric($birthdate) && (int) $birthdate > 0) {
                $birthdate = (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) $birthdate.' days')->format('Y-m-d');
            }
            $record = [
                'first_name' => $this->normalizePhilippineName((string) ($row['first_name'] ?? '')),
                'middle_name' => filled($row['middle_name'] ?? null) ? $this->normalizePhilippineName((string) $row['middle_name']) : null,
                'last_name' => $this->normalizePhilippineName((string) ($row['last_name'] ?? '')),
                'birthdate' => $birthdate,
                'barangay' => Str::squish((string) ($row['barangay'] ?? '')),
            ];

            $rowErrors = [];
            if (! $this->isValidPhilippineName($record['first_name'], 2, 60)) {
                $rowErrors[] = "Invalid first_name '{$row['first_name']}': use 2–60 alphabetic characters, spaces, hyphens, or Ñ/ñ.";
            }
            if ($record['middle_name'] !== null && ! $this->isValidPhilippineName($record['middle_name'], 2, 60)) {
                $rowErrors[] = "Invalid middle_name '{$row['middle_name']}': use a full name of 2–60 alphabetic characters, spaces, hyphens, or Ñ/ñ.";
            }
            if (! $this->isValidPhilippineLastName($record['last_name'])) {
                $rowErrors[] = "Invalid last_name '{$row['last_name']}': use 2–60 alphabetic characters, spaces, hyphens, Ñ/ñ, or suffixes.";
            }
            if (! $this->isStrictIsoBirthdate($birthdate, 15)) {
                $rowErrors[] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)
                    ? "Invalid birthdate '{$birthdate}': resident must be at least 15 years old and the date must be past."
                    : "Invalid birthdate format '{$birthdate}' — expected YYYY-MM-DD.";
            }
            $barangay = Barangay::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $record['barangay']))])
                ->where('is_active', true)
                ->first(['id', 'name']);
            if (! $barangay) {
                $rowErrors[] = "Invalid barangay '{$row['barangay']}': unrecognized or misspelled official Victoria barangay name.";
            }
            if ($rowErrors !== []) {
                $failed[] = "Row {$line}: ".implode(' ', $rowErrors);
                continue;
            }

            $key = implode('|', [
                mb_strtolower($record['first_name']),
                mb_strtolower((string) $record['middle_name']),
                mb_strtolower($record['last_name']),
                $record['birthdate'],
                mb_strtolower($barangay->name),
            ]);
            if (isset($seen[$key])) {
                $skipped++;
                continue;
            }
            $seen[$key] = true;
            $record['barangay_id'] = (int) $barangay->id;

            DB::transaction(function () use ($record, &$inserted, &$skipped) {
                $exists = BarangayMasterlist::query()
                    ->where('barangay_id', $record['barangay_id'])
                    ->whereDate('birthdate', $record['birthdate'])
                    ->whereRaw('LOWER(TRIM(first_name)) = ?', [mb_strtolower($record['first_name'])])
                    ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower($record['last_name'])])
                    ->whereRaw("LOWER(TRIM(COALESCE(middle_name, ''))) = ?", [mb_strtolower((string) $record['middle_name'])])
                    ->lockForUpdate()
                    ->exists();
                if ($exists) {
                    $skipped++;
                    return;
                }
                BarangayMasterlist::create([
                    'first_name' => $record['first_name'],
                    'middle_name' => $record['middle_name'],
                    'last_name' => $record['last_name'],
                    'birthdate' => $record['birthdate'],
                    'barangay_id' => $record['barangay_id'],
                    'is_claimed' => false,
                    'claimed_user_id' => null,
                ]);
                $inserted++;
            });
        }

        AuditLogger::security(
            'Barangay RBI bulk import',
            "Inserted: {$inserted}; Skipped duplicates: {$skipped}; Failed rows: ".count($failed).'; import_type=rbi'
        );

        session()->flash('import_summary', [
            'type' => 'RBI Masterlist',
            'inserted' => $inserted,
            'skipped' => $skipped,
            'failed' => $failed,
        ]);
        return back()->with(
            'status',
            "Inserted: {$inserted} | Skipped Duplicates: {$skipped} | Failed Rows: ".count($failed)
        );
    }

    public function citizenCsvTemplate()
    {
        return response()->streamDownload(function () {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['employee_id', 'first_name', 'middle_name', 'last_name', 'email', 'office_or_committee'], ',', '"', '');
            fputcsv($output, ['VIC-2026-0014', 'Juan', 'Santos', 'Dela Cruz', 'j.delacruz@victoria-ormindoro.gov.ph', 'MENRO'], ',', '"', '');
            fputcsv($output, ['VIC-2026-0015', 'Ana', '', 'Reyes', 'a.reyes@victoria-ormindoro.gov.ph', 'Committee on Environmental Protection'], ',', '"', '');
            fclose($output);
        }, 'staff-sb-member-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importPersonnel(Request $request, EmailOtpService $otpService)
    {
        $request->validate([
            'personnel_import_file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ]);
        $file = $request->file('personnel_import_file');
        $isExcel = strtolower($file->getClientOriginalExtension()) === 'xlsx';

        if ($isExcel) {
            try {
                $rows = SimpleSpreadsheetXlsx::readFirstWorksheet($file->getRealPath());
            } catch (\RuntimeException|\UnexpectedValueException $exception) {
                return back()->withErrors(['personnel_import_file' => 'The uploaded Excel workbook could not be read.']);
            }
            if ($rows === []) {
                return back()->withErrors(['personnel_import_file' => 'The workbook is empty or has no header row.']);
            }
            $headers = array_shift($rows);
        } else {
            $handle = fopen($file->getRealPath(), 'rb');
            if ($handle === false) {
                return back()->withErrors(['personnel_import_file' => 'The uploaded CSV could not be read.']);
            }
            try {
                $headers = fgetcsv($handle, null, ',', '"', '');
                $rows = [];
                while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                    $rows[] = $row;
                }
            } finally {
                fclose($handle);
            }
        }

        if (! is_array($headers) || $headers === []) {
            return back()->withErrors(['personnel_import_file' => 'The file is empty or has no header row.']);
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($header) => strtolower(trim((string) $header)), $headers);
        $expected = ['employee_id', 'first_name', 'middle_name', 'last_name', 'email', 'office_or_committee'];
        if ($headers !== $expected) {
            AuditLogger::security(
                'Staff/SB personnel bulk import rejected',
                'Invalid headers; import_type=personnel'
            );
            return back()->withErrors([
                'personnel_import_file' => 'Invalid CSV headers. Expected: employee_id, first_name, middle_name, last_name, email, office_or_committee.',
            ]);
        }
        if (count($rows) > 1000) {
            return back()->withErrors(['personnel_import_file' => 'Import no more than 1,000 personnel records at a time.']);
        }

        $validOffices = [
            'menro',
            'committee on environmental protection',
            'municipal engineering',
            'sanitation inspectorate',
        ];
        $seenIds = [];
        $seenEmails = [];
        $inserted = 0;
        $skipped = 0;
        $failed = [];
        $credentials = [];

        foreach ($rows as $offset => $rowValues) {
            $line = $offset + 2;
            if (count($rowValues) === 1 && trim((string) $rowValues[0]) === '') {
                continue;
            }
            if (count($rowValues) > count($headers)) {
                $failed[] = "Row {$line}: has more values than the header.";
                continue;
            }
            $row = array_combine($headers, array_pad($rowValues, count($headers), ''));
            if (! is_array($row)) {
                $failed[] = "Row {$line}: could not read the row.";
                continue;
            }

            $employeeId = strtoupper(trim((string) $row['employee_id']));
            $firstName = $this->normalizePhilippineName((string) $row['first_name']);
            $middleName = filled($row['middle_name']) ? $this->normalizePhilippineName((string) $row['middle_name']) : null;
            $lastName = $this->normalizePhilippineName((string) $row['last_name']);
            $email = strtolower(trim((string) $row['email']));
            $office = Str::squish((string) $row['office_or_committee']);
            $officeKey = mb_strtolower($office);
            $rowErrors = [];

            if (! preg_match('/^(?:VIC-\d{4}-\d{4}|[A-Z0-9][A-Z0-9._-]{2,59})$/i', $employeeId)) {
                $rowErrors[] = "Invalid employee_id '{$row['employee_id']}': use VIC-YYYY-NNNN or an alphanumeric LGU ID.";
            }
            if (! $this->isValidPhilippineName($firstName, 2, 60)) {
                $rowErrors[] = "Invalid first_name '{$row['first_name']}': use 2–60 alphabetic characters, spaces, hyphens, or Ñ/ñ.";
            }
            if ($middleName !== null && ! $this->isValidPhilippineName($middleName, 2, 60)) {
                $rowErrors[] = "Invalid middle_name '{$row['middle_name']}': use a full name of 2–60 alphabetic characters, spaces, hyphens, or Ñ/ñ.";
            }
            if (! $this->isValidPhilippineLastName($lastName)) {
                $rowErrors[] = "Invalid last_name '{$row['last_name']}': use 2–60 alphabetic characters, spaces, hyphens, Ñ/ñ, or suffixes.";
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                $rowErrors[] = "Invalid email '{$row['email']}': use a valid RFC-style email address.";
            }
            if (! in_array($officeKey, $validOffices, true)) {
                $rowErrors[] = "Invalid office_or_committee '{$row['office_or_committee']}': use MENRO, Committee on Environmental Protection, Municipal Engineering, or Sanitation Inspectorate.";
            }

            $idKey = mb_strtolower($employeeId);
            $emailKey = mb_strtolower($email);
            if (! $rowErrors && (isset($seenIds[$idKey]) || User::withTrashed()->whereRaw('LOWER(TRIM(employee_id)) = ?', [$idKey])->exists())) {
                $skipped++;
                continue;
            }
            if (! $rowErrors && (isset($seenEmails[$emailKey]) || User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$emailKey])->exists())) {
                $skipped++;
                continue;
            }
            if ($rowErrors !== []) {
                $failed[] = "Row {$line}: ".implode(' ', $rowErrors);
                continue;
            }

            $seenIds[$idKey] = true;
            $seenEmails[$emailKey] = true;
            $temporaryPassword = TemporaryPasswordGenerator::generate();
            $role = str_contains($officeKey, 'committee') ? 'sb_member' : 'staff';
            $name = trim($firstName.' '.($middleName ? $middleName.' ' : '').$lastName);
            $username = $this->usernameFor($email);

            try {
                DB::transaction(function () use ($employeeId, $name, $firstName, $middleName, $lastName, $email, $office, $role, $temporaryPassword, $username, &$inserted, &$skipped, &$credentials) {
                    $employeeExists = User::withTrashed()->whereRaw('LOWER(TRIM(employee_id)) = ?', [mb_strtolower($employeeId)])->lockForUpdate()->exists();
                    $emailExists = User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower($email)])->lockForUpdate()->exists();
                    if ($employeeExists || $emailExists) {
                        $skipped++;
                        return;
                    }
                    $user = new User([
                        'name' => $name,
                        'first_name' => $firstName,
                        'middle_name' => $middleName,
                        'last_name' => $lastName,
                        'username' => $username,
                        'employee_id' => $employeeId,
                        'office_or_committee' => $office,
                        'email' => $email,
                        'password' => Hash::make($temporaryPassword),
                        'must_change_password' => true,
                        'committees' => str_contains(mb_strtolower($office), 'committee') ? [$office] : [],
                        'is_active' => false,
                        'is_activated' => false,
                        'email_verified_at' => null,
                        'verified_at' => null,
                        'status' => User::STATUS_PENDING,
                        'password_changed_at' => null,
                        'role' => $role,
                    ]);
                    $user->save();
                    $inserted++;
                    $credentials[] = [
                        'name' => $name,
                        'username' => $username,
                        'email' => $email,
                        'role' => $role,
                        'temporary_password' => $temporaryPassword,
                    ];
                });
            } catch (Throwable $exception) {
                $failed[] = "Row {$line}: database import failed.";
                report($exception);
            }
        }

        $emailFailures = 0;
        foreach ($credentials as $credential) {
            try {
                $otpService->send($credential['email'], 'masterlist_activation');
                $otpService->sendTemporaryPassword(
                    $credential['email'],
                    $credential['name'],
                    $credential['temporary_password'],
                );
            } catch (Throwable $exception) {
                report($exception);
                $emailFailures++;
            }
        }
        if ($credentials !== []) {
            session()->put('account_import_credentials', [
                'created_at' => now()->timestamp,
                'expires_at' => now()->addMinutes(15)->timestamp,
                'accounts' => $credentials,
            ]);
        }

        AuditLogger::security(
            'Staff/SB personnel bulk import',
            "Inserted: {$inserted}; Skipped duplicates: {$skipped}; Failed rows: ".count($failed).'; import_type=personnel'
        );
        session()->flash('import_summary', [
            'type' => 'Staff / SB Personnel',
            'inserted' => $inserted,
            'skipped' => $skipped,
            'failed' => $failed,
        ]);

        $status = "Inserted: {$inserted} | Skipped Duplicates: {$skipped} | Failed Rows: ".count($failed);
        if ($emailFailures > 0) {
            $status .= " | Welcome email failures: {$emailFailures}";
        }
        if ($credentials !== []) {
            $status .= ' | Temporary credentials are available for 15 minutes.';
        }
        return back()->with('status', $status);
    }

    public function importCitizens(Request $request, EmailOtpService $otpService)
    {
        session()->forget('account_import_credentials');
        $request->validate([
            'account_role' => ['required', Rule::in(['citizen', 'staff', 'sb_member', 'admin'])],
            'accounts_csv' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:2048'],
        ]);
        $importRole = $request->input('account_role');

        $file = $request->file('accounts_csv');
        $isExcel = strtolower($file->getClientOriginalExtension()) === 'xlsx';
        if ($isExcel) {
            try {
                $data = SimpleSpreadsheetXlsx::readFirstWorksheet($file->getRealPath());
            } catch (\RuntimeException|\UnexpectedValueException $exception) {
                return back()->withErrors(['account_import' => 'The uploaded Excel workbook could not be read.']);
            }
            if ($data === []) {
                return back()->withErrors(['account_import' => 'The Excel file is empty or has no header row.']);
            }
            $headers = array_shift($data);
            $sourceRows = array_map(
                fn (array $values, int $index) => ['line' => $index + 2, 'values' => $values],
                $data,
                array_keys($data),
            );
        } else {
            $handle = fopen($file->getRealPath(), 'rb');
            if ($handle === false) {
                return back()->withErrors(['account_import' => 'The uploaded CSV could not be read.']);
            }

            try {
                $headers = fgetcsv($handle, null, ',', '"', '');
                if (! is_array($headers) || $headers === []) {
                    return back()->withErrors(['account_import' => 'The CSV file is empty or has no header row.']);
                }
                $sourceRows = [];
                $line = 1;
                while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                    $sourceRows[] = ['line' => ++$line, 'values' => $values];
                }
            } finally {
                fclose($handle);
            }
        }

        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($header) => strtolower(trim((string) $header)), $headers);
        if (count(array_unique($headers)) !== count($headers)) {
            return back()->withErrors(['account_import' => 'The import contains duplicate column names.']);
        }

        $requiredHeaders = ['id_number', 'full_name'];
        if ($importRole === 'citizen') {
            $requiredHeaders = [...$requiredHeaders, 'birthdate', 'barangay'];
        }
        if (array_diff($requiredHeaders, $headers) !== []) {
            return back()->withErrors(['account_import' => 'The import must include these columns: '.implode(', ', $requiredHeaders).'.']);
        }

        $rows = [];
        foreach ($sourceRows as $sourceRow) {
            $line = $sourceRow['line'];
            $values = $sourceRow['values'];
            if (count($values) === 1 && trim((string) $values[0]) === '') {
                continue;
            }
            if (count($values) > count($headers)) {
                return back()->withErrors(['account_import' => "Import row {$line} has more values than the header."]);
            }
            $values = array_pad($values, count($headers), '');
            $row = array_combine($headers, $values);
            if (! is_array($row) || collect($row)->every(fn ($value) => trim((string) $value) === '')) {
                continue;
            }
            if ($isExcel && isset($row['birthdate']) && is_numeric($row['birthdate'])) {
                $serial = (int) $row['birthdate'];
                if ($serial > 0) {
                    $row['birthdate'] = (new \DateTimeImmutable('1899-12-30'))->modify("+{$serial} days")->format('Y-m-d');
                }
            }
            $rows[] = ['line' => $line, 'data' => $row];
            if (count($rows) > 20) {
                return back()->withErrors(['account_import' => 'An import can contain at most 20 account rows.']);
            }
        }

        if ($rows === []) {
            return back()->withErrors(['account_import' => 'The CSV contains no account rows to import.']);
        }

        $prepared = [];
        $preparedPasswords = [];
        $seenEmails = [];
        $seenIds = [];
        $seenCitizenIdentities = [];
        foreach ($rows as $item) {
            $row = $item['data'];
            $line = $item['line'];
            $idNumber = trim((string) ($row['id_number'] ?? ''));
            $name = trim((string) ($row['full_name'] ?? ''));
            $email = strtolower(trim((string) ($row['email'] ?? ''))) ?: null;
            $birthdate = trim((string) ($row['birthdate'] ?? '')) ?: null;
            $barangay = trim((string) ($row['barangay'] ?? ''));
            $barangay = $barangay !== '' ? $barangay : null;

            $validator = Validator::make(compact('idNumber', 'name', 'email', 'birthdate', 'barangay'), [
                'idNumber' => ['required', 'string', 'max:60'],
                'name' => ['required', 'string', 'max:120'],
                'email' => ['nullable', 'email', 'max:190'],
                'birthdate' => [$importRole === 'citizen' ? 'required' : 'nullable', 'date', 'before:today'],
                'barangay' => ['nullable', 'string', 'max:60', Rule::exists('barangays', 'name')],
            ]);
            if ($validator->fails()) {
                return back()->withErrors(['account_import' => "CSV row {$line}: ".implode(' ', $validator->errors()->all())]);
            }
            if ($importRole === 'citizen' && $barangay === null) {
                return back()->withErrors(['account_import' => "CSV row {$line}: barangay is required for citizen accounts."]);
            }
            if ($importRole !== 'citizen' && $email === null) {
                return back()->withErrors(['account_import' => "CSV row {$line}: an email address is required for {$importRole} accounts so activation codes and credentials can be delivered."]);
            }

            $idKey = strtolower($idNumber);
            if ($email !== null && isset($seenEmails[$email])) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the email is duplicated in this file."]);
            }
            if (isset($seenIds[$idKey])) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the ID number is duplicated in this file."]);
            }
            if ($email !== null) {
                $seenEmails[$email] = true;
            }
            $seenIds[$idKey] = true;

            $mappedRole = $importRole;
            $existingUser = $email !== null
                ? User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->first()
                : null;
            if ($existingUser && $existingUser->status === User::STATUS_SUSPENDED) {
                return back()->withErrors(['account_import' => "CSV row {$line}: ".$this->suspendedCitizenWarning($existingUser)]);
            }
            if ($existingUser && $existingUser->trashed()) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the email belongs to a deleted account."]);
            }
            $existingIdUser = User::withTrashed()->whereRaw('LOWER(TRIM(id_number)) = ?', [$idKey])->first();
            if (! $existingUser && $email === null && $existingIdUser) {
                $existingUser = $existingIdUser;
            }
            if ($existingUser && $existingUser->role !== $mappedRole) {
                return back()->withErrors(['account_import' => "CSV row {$line}: the account is already assigned to a different role."]);
            }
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
            $temporaryPassword = TemporaryPasswordGenerator::generate();
            if (isset($preparedPasswords[$temporaryPassword])) {
                return back()->withErrors(['account_import' => "CSV row {$line}: a duplicate temporary password was generated. Please retry the import."]);
            }
            $preparedPasswords[$temporaryPassword] = true;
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
                'initial_password' => $temporaryPassword,
            ];
        }

        $result = DB::transaction(function () use ($prepared) {
            $added = 0;
            $updated = 0;
            $credentials = [];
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
                                'password' => Hash::make($account['initial_password']),
                                'verified_at' => null,
                                'must_change_password' => true,
                                'is_active' => false,
                                'is_activated' => false,
                                'email_verified_at' => null,
                                'status' => User::STATUS_PENDING,
                                'password_changed_at' => null,
                            ];
                            $credentials[] = [
                                'name' => $account['name'],
                                'username' => $user->username,
                                'email' => $account['email'],
                                'role' => $account['role'],
                                'temporary_password' => $account['initial_password'],
                            ];
                        }
                    }
                    if ($user->role === 'citizen') {
                        $profile['is_victoria_masterlist'] = true;
                    }
                    $user->forceFill($profile)->save();
                    AuditLogger::security('System account updated from import', $user->username);
                    $updated++;
                    continue;
                }

                $emailMatch = $account['email'] !== null
                    ? User::withTrashed()
                        ->whereRaw('LOWER(TRIM(email)) = ?', [$account['email']])
                        ->lockForUpdate()
                        ->first()
                    : null;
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

                $username = $this->usernameFor($account['email'], 'account_'.$account['id_number']);
                $user = new User([
                    'name' => $account['name'],
                    'first_name' => $account['first_name'],
                    'last_name' => $account['last_name'],
                    'username' => $username,
                    'email' => $account['email'],
                    'id_number' => $account['id_number'],
                    'birthdate' => $account['birthdate'],
                    'password' => Hash::make($account['initial_password']),
                    'must_change_password' => true,
                    'is_victoria_masterlist' => $account['role'] === 'citizen',
                    'is_active' => false,
                    'is_activated' => false,
                    'email_verified_at' => null,
                    'verified_at' => null,
                    'status' => User::STATUS_PENDING,
                    'password_changed_at' => null,
                    'role' => $account['role'],
                ]);
                $user->save();
                AuditLogger::security('System account imported', $username.' · '.$account['role']);
                $credentials[] = [
                    'name' => $account['name'],
                    'username' => $username,
                    'email' => $account['email'],
                    'role' => $account['role'],
                    'temporary_password' => $account['initial_password'],
                ];
                $added++;
            }

            return compact('added', 'updated', 'credentials');
        });

        $emailFailures = 0;
        foreach ($result['credentials'] as $credential) {
            if (! filled($credential['email'])) {
                continue;
            }
            try {
                $otpService->send($credential['email'], 'masterlist_activation');
                $otpService->sendTemporaryPassword(
                    $credential['email'],
                    $credential['name'],
                    $credential['temporary_password'],
                );
            } catch (Throwable $exception) {
                report($exception);
                $emailFailures++;
            }
        }
        if ($result['credentials'] !== []) {
            session()->put('account_import_credentials', [
                'created_at' => now()->timestamp,
                'expires_at' => now()->addMinutes(15)->timestamp,
                'accounts' => $result['credentials'],
            ]);
        }

        $status = $result['added'].' account(s) added and '.$result['updated'].' matching account(s) updated. Sign in with the temporary password, verify the email code, then set a new password.';
        if ($result['credentials'] !== []) {
            $status .= ' Download the credential slips within 15 minutes.';
        }
        if ($emailFailures > 0) {
            $status .= " Welcome email failed for {$emailFailures} account(s); download and distribute those credentials manually.";
        }

        return back()->with('status', $status);
    }

    public function exportCredentialSlipsExcel(Request $request)
    {
        $accounts = $this->credentialSlipAccounts();
        if ($accounts === null) {
            return redirect()->route('admin.members.index')->withErrors([
                'account_import' => 'The credential slips have expired. Import the accounts again to generate new slips.',
            ]);
        }

        $rows = array_map(fn (array $account) => [
            $account['name'],
            $account['username'],
            $account['email'],
            config("admin.roles.{$account['role']}.label", $account['role']),
            $account['temporary_password'],
            'Verify email code, then change password at first sign-in',
        ], $accounts);
        $xlsx = SimpleSpreadsheetXlsx::render('Credential Slips', [
            'Full Name', 'Username', 'Email', 'Role', 'Temporary Password', 'Next Step',
        ], $rows);

        AuditLogger::security('Account credential slips exported', count($accounts).' accounts');

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="account-credential-slips-'.now()->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportCredentialSlipsPdf(Request $request)
    {
        $accounts = $this->credentialSlipAccounts();
        if ($accounts === null) {
            return redirect()->route('admin.members.index')->withErrors([
                'account_import' => 'The credential slips have expired. Import the accounts again to generate new slips.',
            ]);
        }

        $rows = array_map(fn (array $account) => [
            $account['name'],
            $account['username'],
            $account['email'],
            config("admin.roles.{$account['role']}.label", $account['role']),
            $account['temporary_password'],
        ], $accounts);
        $pdf = SimpleReportPdf::render('Account Credential Slips', [
            ['label' => 'Full Name', 'width' => 28],
            ['label' => 'Username', 'width' => 18],
            ['label' => 'Email', 'width' => 24],
            ['label' => 'Role', 'width' => 12],
            ['label' => 'Temporary Password', 'width' => 18],
        ], $rows, [
            'Confidential: distribute directly to the account holder.',
            'Verify the emailed code, then replace the temporary password immediately.',
        ]);

        AuditLogger::security('Account credential slips exported', count($accounts).' accounts');

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="account-credential-slips-'.now()->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function credentialSlipAccounts(): ?array
    {
        $data = session('account_import_credentials');
        if (
            ! is_array($data)
            || ! isset($data['expires_at'], $data['accounts'])
            || (int) $data['expires_at'] < now()->timestamp
            || ! is_array($data['accounts'])
        ) {
            session()->forget('account_import_credentials');

            return null;
        }

        return $data['accounts'];
    }

    public function store(Request $request, EmailOtpService $otpService)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);
        $data = $request->validate([
            'id_number' => ['required', 'string', 'max:60'],
            'full_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'birthdate' => ['required', 'date', 'before:today'],
            'barangay' => [
                'required',
                'string',
                'max:60',
                Rule::exists('barangays', 'name'),
            ],
        ]);

        $emailMatch = User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$data['email']])->first();
        $idMatch = User::withTrashed()->whereRaw('LOWER(TRIM(id_number)) = ?', [mb_strtolower(trim($data['id_number']))])->first();
        $identityMatch = $this->findCitizenIdentity($data['full_name'], $data['birthdate']);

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
        $role = 'citizen';
        $email = mb_strtolower(trim($data['email']));
        $idNumber = trim($data['id_number']);
        $temporaryPassword = TemporaryPasswordGenerator::generate();
        $user = DB::transaction(function () use ($data, $name, $firstName, $lastName, $role, $barangayId, $email, $idNumber, $temporaryPassword) {
            $emailMatch = User::withTrashed()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                ->lockForUpdate()
                ->first();
            $idMatch = User::withTrashed()
                ->whereRaw('LOWER(TRIM(id_number)) = ?', [mb_strtolower($idNumber)])
                ->lockForUpdate()
                ->first();
            $identityMatch = $this->findCitizenIdentity($data['full_name'], $data['birthdate']);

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
                'password' => Hash::make($temporaryPassword),
                'must_change_password' => true,
                'is_victoria_masterlist' => $role === 'citizen',
                'is_active' => false,
                'is_activated' => false,
                'email_verified_at' => null,
                'verified_at' => null,
                'status' => User::STATUS_PENDING,
                'role' => $role,
            ]);
            $user->save();

            return $user;
        });
        $username = $user->username;

        AuditLogger::security('Master list account created', $username.' · '.$role);

        try {
            $otpService->send($user->email, 'masterlist_activation');
            $otpService->sendTemporaryPassword($user->email, $user->name, $temporaryPassword);
        } catch (ValidationException $exception) {
            report($exception);

            return back()->with('status', 'Account created, but its activation email could not be delivered. Verify mail settings and use Change password to issue a new credential.');
        }

        return back()->with('status', 'Account created. A random temporary password and email activation code were sent; the user must verify the code and change the password.');
    }

    private function normalizePhilippineName(string $value): string
    {
        $value = Str::squish(trim($value));
        if ($value === '') {
            return '';
        }

        $normalized = mb_convert_case($value, MB_CASE_TITLE, 'UTF-8');
        $normalized = preg_replace_callback('/\b(Jr|Sr)\.?$/iu', fn ($match) => ucfirst(mb_strtolower($match[1], 'UTF-8')).'.', $normalized) ?? $normalized;
        $normalized = preg_replace_callback('/\b(Iii|Iv)$/iu', fn ($match) => mb_strtoupper($match[1], 'UTF-8'), $normalized) ?? $normalized;

        return $normalized;
    }

    private function isValidPhilippineName(string $value, int $minimum, int $maximum): bool
    {
        $length = mb_strlen($value, 'UTF-8');
        if ($length < $minimum || $length > $maximum) {
            return false;
        }

        return preg_match('/^[\pL][\pL\s-]*$/u', $value) === 1;
    }

    private function isValidPhilippineLastName(string $value): bool
    {
        $length = mb_strlen($value, 'UTF-8');
        if ($length < 2 || $length > 60) {
            return false;
        }

        return preg_match('/^[\pL][\pL\s.-]*$/u', $value) === 1;
    }

    private function isStrictIsoBirthdate(string $value, int $minimumAge): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        if (! checkdate($month, $day, $year)) {
            return false;
        }

        $birthdate = Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        $today = now()->startOfDay();

        return $birthdate->lt($today) && $birthdate->lte($today->copy()->subYears($minimumAge));
    }

    private function usernameFor(?string $email, ?string $fallback = null): string
    {
        $localPart = $email !== null ? Str::before($email, '@') : (string) $fallback;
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

    public function update(Request $request, User $member, EmailOtpService $otpService)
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
        if (! ($member->isAdmin() && $member->id === auth()->id())) {
            $rules['role'] = ['required', Rule::in(['citizen', 'staff', 'sb_member', 'admin'])];
        }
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
        $targetRole = $data['role'] ?? $member->role;
        $roleChanged = $targetRole !== $member->role;
        $credentialsReset = $emailChanged || $roleChanged;
        if ($credentialsReset && $member->status === User::STATUS_SUSPENDED) {
            return redirect()
                ->route('admin.members.index', ['edit_member' => $member->id])
                ->withErrors([
                    'role' => 'A suspended account cannot be re-provisioned. Review the suspension before changing its credentials or role.',
                ], 'editMember')
                ->withInput();
        }
        $temporaryPassword = $credentialsReset ? TemporaryPasswordGenerator::generate() : null;

        $changes = [
            'role' => $data['role'] ?? $member->role,
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'mobile' => $data['mobile'] ?? null,
            'id_number' => $data['id_number'] ?? null,
            'birthdate' => $data['birthdate'] ?? null,
            ...($member->role === 'citizen' ? ['psn' => $data['psn']] : []),
            'is_victoria_masterlist' => $member->role === 'citizen' && $member->is_victoria_masterlist
                && ($data['role'] ?? $member->role) === 'citizen',
        ];
        if (! $member->isAdmin() && array_key_exists('barangay', $data)) {
            $changes['barangay_id'] = ! empty($data['barangay'])
                ? Barangay::query()->where('name', $data['barangay'])->value('id')
                : null;
        }
        if ($credentialsReset) {
            $changes += [
                'password' => Hash::make($temporaryPassword),
                'is_active' => false,
                'is_activated' => false,
                'email_verified_at' => null,
                'verified_at' => null,
                'password_changed_at' => null,
                'must_change_password' => true,
                'status' => User::STATUS_PENDING,
            ];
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
        if ($credentialsReset && $temporaryPassword !== null) {
            try {
                $otpService->send($member->email, 'masterlist_activation');
                $otpService->sendTemporaryPassword($member->email, $member->name, $temporaryPassword);
            } catch (ValidationException $exception) {
                report($exception);

                return back()->with('status', 'Account updated, but its activation email could not be delivered. Verify mail settings and issue new credentials before the user signs in.');
            }
        }
        AuditLogger::security('Account edited',$member->username.' · '.$member->roleLabel());

        return back()->with('status', $credentialsReset
            ? 'Account updated and placed into email activation with a random temporary password.'
            : 'Account updated.');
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
        if ($member->status === User::STATUS_PENDING && $member->must_change_password && $member->email_verified_at === null) {
            return back()->withErrors(['members' => 'This provisioned account must verify its emailed activation code. Ask the account holder to sign in with the temporary password.']);
        }
        if ($member->role === 'citizen' && $strikeManager->activeCount($member) >= 3) {
            $strikeManager->reconcile($member);
            return back()->withErrors(['members' => 'This citizen is suspended at strike 3 and cannot be reactivated. Dismiss a violation to review the account state.']);
        }
        if ($member->status === User::STATUS_SUSPENDED) {
            return back()->withErrors(['members' => 'A strike suspension can only be lifted by dismissing a violation record.']);
        }
        if ($member->status === User::STATUS_PENDING) {
            $this->deleteResidencyProof($member);
            $member->forceFill([
                'is_active' => true,
                'is_activated' => true,
                'verified_at' => now(),
                'status' => User::STATUS_ACTIVE,
                'residency_proof_path' => null,
            ])->save();
            AuditLogger::security('Pending citizen registration approved', $member->username);

            return back()->with('status', 'Registration approved. The citizen can now sign in.');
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
        $members = $this->filteredMembers($request)->paginate(15)->withQueryString();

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

    public function residencyProof(User $member)
    {
        abort_unless(
            $member->role === 'citizen'
                && $member->status === User::STATUS_PENDING
                && $member->residency_proof_path
                && Storage::disk('local')->exists($member->residency_proof_path),
            404
        );

        return response()->file(Storage::disk('local')->path($member->residency_proof_path), [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function rejectRegistration(User $member)
    {
        abort_unless(
            $member->role === 'citizen'
                && ! $member->is_victoria_masterlist
                && $member->status === User::STATUS_PENDING
                && ! $member->must_change_password,
            404
        );

        $this->deleteResidencyProof($member);
        $member->forceFill([
            'is_active' => false,
            'status' => User::STATUS_INACTIVE,
            'residency_proof_path' => null,
        ])->save();
        AuditLogger::security('Citizen registration rejected', $member->username);

        return back()->with('status', 'Registration rejected and uploaded residency evidence deleted.');
    }

    private function deleteResidencyProof(User $member): void
    {
        if (! $member->residency_proof_path) {
            return;
        }

        $disk = Storage::disk('local');
        if ($disk->exists($member->residency_proof_path) && ! $disk->delete($member->residency_proof_path)) {
            throw new \RuntimeException('The residency proof could not be deleted.');
        }
    }

    public function exportCsv(Request $request)
    {
        $members = $this->filteredMembers($request)->get();
        AuditLogger::security('Accounts CSV exported', $members->count().' accounts');

        return response()->streamDownload(function () use ($members) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Name', 'Username', 'Email', 'Role', 'Status', 'Barangay'], ',', '"', '');
            foreach ($members as $member) {
                $values = [
                    $member->name,
                    $member->username,
                    $member->email,
                    $member->roleLabel(),
                    $member->status,
                    $member->barangay?->name,
                ];
                fputcsv($output, array_map(fn ($value) => $this->csvSafe((string) $value), $values), ',', '"', '');
            }
            fclose($output);
        }, 'accounts-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportExcel(Request $request)
    {
        $members = $this->filteredMembers($request)->get();
        AuditLogger::security('Accounts Excel exported', $members->count().' accounts');
        $rows = $members->map(fn (User $member) => [
            $member->name,
            $member->username,
            $member->email,
            $member->roleLabel(),
            $member->status,
            $member->barangay?->name,
        ])->all();

        return response(SimpleSpreadsheetXlsx::render(
            'Accounts',
            ['Name', 'Username', 'Email', 'Role', 'Status', 'Barangay'],
            $rows,
        ), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="accounts-'.now()->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportPdf(Request $request)
    {
        $members = $this->filteredMembers($request)->get();
        AuditLogger::security('Accounts PDF exported', $members->count().' accounts');
        $rows = $members->map(fn (User $member) => [
            $member->name,
            $member->username,
            $member->email ?: '—',
            $member->roleLabel(),
            ucfirst($member->status),
            $member->barangay?->name ?: '—',
        ])->all();
        $pdf = SimpleReportPdf::render('Accounts', [
            ['label' => 'Name', 'width' => 180],
            ['label' => 'Username', 'width' => 120],
            ['label' => 'Email', 'width' => 220],
            ['label' => 'Role', 'width' => 110],
            ['label' => 'Status', 'width' => 100],
            ['label' => 'Barangay', 'width' => 140],
        ], $rows, ['Generated: '.now()->format('Y-m-d H:i:s')]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="accounts-'.now()->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function filteredMembers(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $role = $request->query('role');
        $status = $request->query('status');

        return User::query()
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
            ->when($role && in_array($role,['citizen','staff','sb_member','admin'],true), fn ($query) => $query->where('role',$role))
            ->when($status && in_array($status,[User::STATUS_ACTIVE, User::STATUS_PENDING, User::STATUS_INACTIVE, User::STATUS_SUSPENDED],true), fn ($query) => $query->where('status',$status))
            ->orderByDesc('is_active')->orderBy('name');
    }

    private function csvSafe(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/', $value) ? "'".$value : $value;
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
        $this->deleteResidencyProof($member);
        $member->delete();

        AuditLogger::security('Account removed', $label);

        return back()->with('status', 'The account was removed. Its history was kept.');
    }
}
