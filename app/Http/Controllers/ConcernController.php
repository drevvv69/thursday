<?php

namespace App\Http\Controllers;

use App\Models\Concern;
use App\Models\Ordinance;
use App\Models\User;
use App\Models\Barangay;
use App\Services\AuditLogger;
use App\Services\OrdinanceMatcher;
use App\Services\ViolationStrikeManager;
use App\Support\VictoriaBoundary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Everything a citizen does with concerns: dashboard, submit (2 steps), confirmation, and status tracking. */
class ConcernController extends Controller
{
    private const DRAFT = 'concern_draft';

    /** "My Dashboard": counts and the latest submissions for the signed-in citizen. */
    public function dashboard(Request $request)
    {
        $mine = Concern::with('user.barangay')->where('user_id', $request->user()->id);

        $stats = [
            'total'        => (clone $mine)->count(),
            'under_review' => (clone $mine)->whereNull('reviewed_at')->whereNull('resolved_at')->count(),
            'in_progress'  => (clone $mine)->where('triage_status', 'in_progress')->whereNull('resolved_at')->count(),
            'resolved'     => (clone $mine)->whereNotNull('resolved_at')->count(),
        ];

        // Search and filters from the page address (?q=...&category=...&status=...&barangay=...)
        $filters  = $request->only(['q', 'category', 'status', 'barangay']);
        $filtered = collect($filters)->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty();

        $recent = (clone $mine)->filter($filters)->latest('submitted_at')->paginate(10)->withQueryString();

        return view('concerns.dashboard', compact('stats', 'recent', 'filters', 'filtered'));
    }

    /** Step 1: the form (restored from the draft when coming back from the review page). */
    public function create(Request $request)
    {
        $user = $request->user();
        $violationCount = app(ViolationStrikeManager::class)->activeCount($user);
        $accountSuspended = $user->status === User::STATUS_SUSPENDED || $violationCount >= 3;
        $block = $this->submissionBlock($user);
        $rateLimitBlock = ($block['key'] ?? null) === 'rate_limit' ? $block : null;
        $barangays = Barangay::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        return view('concerns.create', [
            'draft' => session(self::DRAFT, []),
            'barangays' => $barangays,
            'registeredBarangay' => $user->barangay?->name,
            'accountSuspended' => $accountSuspended,
            'violationCount' => $violationCount,
            'permanentlyBlocked' => $accountSuspended && $violationCount >= 3,
            'submissionLocked' => $accountSuspended,
            'submissionsBlocked' => $accountSuspended,
            'rateLimitMessage' => $rateLimitBlock['message'] ?? null,
            'cooldownSeconds' => $rateLimitBlock['retry_after_seconds'] ?? 0,
        ]);
    }

    /** Validate the form and keep it as a draft in the session until the person confirms. */
    public function preview(Request $request)
    {
        if ($block = $this->submissionBlock($request->user())) {
            return back()->withInput()->withErrors([$block['key'] => $block['message']]);
        }

        $request->merge(['title' => trim((string) $request->input('title', ''))]);
        $registeredBarangay = $request->user()->barangay;
        if (! $registeredBarangay) {
            return redirect()->route('concerns.create')->withErrors([
                'registered_barangay' => 'Your account has no registered barangay. Please contact the Municipal Hall before submitting a concern.',
            ]);
        }

        $draft = session(self::DRAFT, []);

        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $request->validate([
                'photo' => ['file', 'mimes:jpg,jpeg,png', 'max:5120'],
            ], [
                'photo.mimes' => 'Please upload a JPG or PNG photo.',
                'photo.max' => 'Photo must be 5 MB or smaller.',
                'photo.uploaded' => 'The photo could not be uploaded. It must be 5 MB or smaller.',
            ]);

            $originalName = $file->getClientOriginalName();
            if (preg_match('/\.[^\/.]+\.[^\/.]+$/i', $originalName)) {
                return back()->withInput()->withErrors(['photo' => 'Blocked: double file extensions are not allowed.']);
            }
            $handle = fopen($file->getRealPath(), 'rb');
            $signature = $handle ? fread($handle, 16) : '';
            if ($handle) fclose($handle);
            $isJpeg = str_starts_with($signature, "\xFF\xD8\xFF");
            $isPng = str_starts_with($signature, "\x89PNG\r\n\x1A\n");
            if (! $isJpeg && ! $isPng) {
                return back()->withInput()->withErrors(['photo' => 'Blocked: the file signature does not match a JPG or PNG image.']);
            }
            if (str_contains(strtolower(file_get_contents($file->getRealPath())), 'eicar')) {
                return back()->withInput()->withErrors(['photo' => 'Blocked: infected test file detected (EICAR).']);
            }

            $photoPath = $file->store('concern-drafts', 'local');
            if (! $photoPath) {
                return back()->withInput()->withErrors(['photo' => 'The photo could not be saved. Please try uploading it again.']);
            }

            if (! empty($draft['photo_path'])) {
                Storage::disk('local')->delete($draft['photo_path']);
            }
            $draft['photo_path'] = $photoPath;
            $draft['photo_name'] = $originalName;
            $draft['photo_size'] = $file->getSize();
            session([self::DRAFT => $draft]);
        }

        // RA 11032/QC iReport-inspired intake: validate all required evidence before starting the service clock.
        $data = $request->validate([
            'title'        => ['required', 'string', 'max:120'],
            'incident_barangay_id' => ['required', 'integer', Rule::exists('barangays', 'id')->where('is_active', true)],
            'concern'      => ['required', 'string', 'min:20', 'max:2000'],
            'location'     => ['nullable', 'string', 'max:150'],
            'latitude'     => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude'    => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'categories'   => ['nullable', 'array', 'max:6'],
            'categories.*' => ['distinct', Rule::in(collect(config('concerns.categories'))
                ->filter(fn ($category) => $category['selectable'] ?? true)
                ->keys()->all())],
            'photo'        => [empty($draft['photo_path']) ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'title.required' => 'Please enter a short title for your concern.',
            'title.max'      => 'The concern title cannot be longer than 120 characters.',
            'incident_barangay_id.required' => 'Please select the barangay where the incident happened.',
            'incident_barangay_id.exists' => 'Select an active barangay in Victoria.',
            'latitude.required_with' => 'Please provide both coordinates for the map pin.',
            'longitude.required_with' => 'Please provide both coordinates for the map pin.',
            'concern.required'  => 'Please describe your concern (at least 20 characters).',
            'concern.min'       => 'Please describe your concern (at least 20 characters).',
            'photo.required'    => 'Please upload a JPG or PNG photo.',
            'photo.mimes'       => 'Please upload a JPG or PNG photo.',
            'photo.max'         => 'Photo must be 5 MB or smaller.',
            'photo.uploaded'    => 'The photo could not be uploaded. It must be 5 MB or smaller.',
        ]);

        if ($block = $this->submissionBlock($request->user())) {
            return back()->withInput()->withErrors([$block['key'] => $block['message']]);
        }

        if (
            isset($data['latitude'], $data['longitude'])
            && ! VictoriaBoundary::contains((float) $data['latitude'], (float) $data['longitude'])
        ) {
            // RA 7160: geofence optional coordinates to Victoria while allowing reports without GPS.
            return back()->withInput()->withErrors([
                'latitude' => 'The map pin must be inside Victoria. Please choose a location within the municipality boundary.',
            ]);
        }
        $incidentBarangay = Barangay::whereKey($data['incident_barangay_id'])
            ->where('is_active', true)
            ->firstOrFail();

        $photoPath = $draft['photo_path'] ?? null;
        $photoName = $draft['photo_name'] ?? null;
        $photoSize = $draft['photo_size'] ?? 0;

        session([self::DRAFT => [
            'title'      => $data['title'],
            'incident_barangay_id' => $incidentBarangay->id,
            'barangay'   => $incidentBarangay->name,
            'registered_barangay_id' => $registeredBarangay->id,
            'registered_barangay' => $registeredBarangay->name,
            'concern'    => $data['concern'],
            'location'   => $data['location'] ?? '',
            'latitude'   => isset($data['latitude']) ? round((float) $data['latitude'], 4) : null,
            'longitude'  => isset($data['longitude']) ? round((float) $data['longitude'], 4) : null,
            'categories' => array_values($data['categories'] ?? []),
            'photo_path' => $photoPath,
            'photo_name' => $photoName,
            'photo_size' => $photoSize ?? ($draft['photo_size'] ?? 0),
        ]]);

        return redirect()->route('concerns.review');
    }

    /** Step 2: review before sending. */
    public function review(Request $request)
    {
        $draft = session(self::DRAFT);

        if (! $draft) return redirect()->route('concerns.create');

        $block = $this->submissionBlock($request->user());
        if ($block && $block['key'] !== 'rate_limit') {
            return redirect()->route('concerns.create')->withErrors([$block['key'] => $block['message']]);
        }
        $rateLimitBlock = ($block['key'] ?? null) === 'rate_limit' ? $block : null;

        return view('concerns.review', [
            'draft' => $draft,
            'rateLimitMessage' => $rateLimitBlock['message'] ?? null,
            'cooldownSeconds' => $rateLimitBlock['retry_after_seconds'] ?? 0,
        ]);
    }

    /** Serve the uploaded photo from the current draft only to the signed-in citizen. */
    public function draftPhoto()
    {
        $draft = session(self::DRAFT);

        if (! $draft || empty($draft['photo_path']) || ! Storage::disk('local')->exists($draft['photo_path'])) {
            abort(404);
        }

        $path = Storage::disk('local')->path($draft['photo_path']);

        return response()->file($path, [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Serve a submitted photo only to someone authorized to view that concern. */
    public function photo(Request $request, Concern $concern)
    {
        $user = $request->user();
        $canView = (int) $concern->user_id === (int) $user->id
            || DB::table('concern_reports')
                ->where('concern_id', $concern->id)
                ->where('user_id', $user->id)
                ->exists();

        abort_unless($canView, 404);

        if (! $concern->photo_path || ! Storage::disk('local')->exists($concern->photo_path)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($concern->photo_path), [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Save the concern and give back a reference number. */
    public function store(Request $request)
    {
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Please confirm the details before submitting.']);

        $draft = session(self::DRAFT);
        $registeredBarangay = $request->user()->barangay;
        if (! $registeredBarangay) {
            return redirect()->route('concerns.create')->withErrors([
                'registered_barangay' => 'Your account has no registered barangay. Please contact the Municipal Hall before submitting a concern.',
            ]);
        }

        if (! is_array($draft) || empty($draft['photo_path']) || ! Storage::disk('local')->exists($draft['photo_path'])) {
            session()->forget(self::DRAFT);

            return redirect()->route('concerns.create')->withErrors(['photo' => 'Please upload your photo again.']);
        }
        // RA 11032 Sec. 9: accept the processing ticket only after the complete intake is rechecked.
        $validatedDraft = Validator::make($draft, [
            'title' => ['required', 'string', 'max:120'],
            'incident_barangay_id' => ['required', 'integer', Rule::exists('barangays', 'id')->where('is_active', true)],
            'concern' => ['required', 'string', 'min:20', 'max:2000'],
            'location' => ['nullable', 'string', 'max:150'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'categories' => ['nullable', 'array', 'max:6'],
            'categories.*' => ['distinct', Rule::in(collect(config('concerns.categories'))
                ->filter(fn ($category) => $category['selectable'] ?? true)
                ->keys()->all())],
        ])->validate();
        $draft = array_merge($draft, $validatedDraft);
        $incidentBarangay = Barangay::whereKey($draft['incident_barangay_id'])
            ->where('is_active', true)
            ->first();
        if (! $incidentBarangay) {
            return redirect()->route('concerns.create')->withErrors([
                'incident_barangay_id' => 'This incident barangay is no longer active. Please select an active barangay.',
            ]);
        }
        if (
            isset($draft['latitude'], $draft['longitude'])
            && ! VictoriaBoundary::contains((float) $draft['latitude'], (float) $draft['longitude'])
        ) {
            return redirect()->route('concerns.create')->withErrors([
                'latitude' => 'The map pin must be inside Victoria. Please choose a location within the municipality boundary.',
            ]);
        }
        $draft['barangay'] = $incidentBarangay->name;
        if ($block = $this->submissionBlock($request->user())) {
            return redirect()->route('concerns.create')->withErrors([$block['key'] => $block['message']]);
        }

        $duplicates = $this->findLikelyDuplicates($draft, $request->user());
        $selfDuplicate = $duplicates->first(fn (Concern $candidate) => $this->isExactSelfDuplicate($candidate, $draft, $request->user()));
        if ($selfDuplicate) {
            return redirect()->route('concerns.create')->withErrors([
                'duplicate' => 'You already submitted this concern as '.$selfDuplicate->reference.'. Track that ticket instead of submitting it again.',
            ]);
        }
        $duplicate = $duplicates->first();
        if ($duplicate && ! $request->boolean('duplicate_confirmed') && ! $request->boolean('duplicate_different')) {
            session(['duplicate_concern_id' => $duplicate->id]);
            $draftPhotoAvailable = ! empty($draft['photo_path'])
                && Storage::disk('local')->exists($draft['photo_path']);
            $recentActivity = $duplicate->logs()->latest()->first();

            return view('concerns.duplicate', [
                'concern' => $duplicate,
                'draft' => $draft,
                'draftPhotoAvailable' => $draftPhotoAvailable,
                'recentActivity' => $recentActivity,
            ]);
        }
        if (
            $request->boolean('duplicate_confirmed')
            && ($request->filled('duplicate_concern_id') || $request->filled('duplicate_concern_reference'))
        ) {
            $duplicateReference = $request->input('duplicate_concern_reference');
            $canonical = is_string($duplicateReference) && $duplicateReference !== ''
                ? $duplicates->firstWhere('reference', $duplicateReference)
                : $duplicates->firstWhere('id', (int) $request->input('duplicate_concern_id'));
            if (! $canonical) {
                return redirect()->route('concerns.create')->withErrors([
                    'duplicate' => 'That report is no longer an active matching ticket. Review your details and submit only if this is a different concern.',
                ]);
            }
            $linked = DB::table('concern_reports')->insertOrIgnore([
                'user_id' => $request->user()->id,
                'concern_id' => $canonical->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($linked) {
                $canonical->increment('reports_count');
            }
            session()->forget(self::DRAFT);
            if (! empty($draft['photo_path'])) Storage::disk('local')->delete($draft['photo_path']);
            AuditLogger::activity('Duplicate concern linked', $canonical->reference);
            return redirect()->route('concerns.status', ['ref' => $canonical->reference])
                ->with('status', 'Your report was linked to the existing concern.');
        }

        $reviewers = Concern::primaryReviewersFor($draft['categories'] ?? []);
        $assignedTo = $reviewers ? implode('; ', $reviewers) : null;

        $concern = DB::transaction(function () use ($draft, $request, $assignedTo, $registeredBarangay) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if ($block = $this->submissionBlock($user)) {
                return $block;
            }
            if ($this->findLikelyDuplicates($draft, $user)
                ->contains(fn (Concern $candidate) => $this->isExactSelfDuplicate($candidate, $draft, $user))) {
                return ['key' => 'duplicate', 'message' => 'You already submitted this concern. Track the existing ticket instead.'];
            }

            $year = now()->year;
            DB::table('concern_reference_sequences')->insertOrIgnore([
                'reference_year' => $year,
                'last_number' => 0,
            ]);
            $sequence = DB::table('concern_reference_sequences')
                ->where('reference_year', $year)
                ->lockForUpdate()
                ->first();
            $nextNumber = (int) $sequence->last_number + 1;
            $ref = sprintf('VIC-%d-%06d', $year, $nextNumber);
            while (Concern::where('reference', $ref)->exists()) {
                $nextNumber++;
                $ref = sprintf('VIC-%d-%06d', $year, $nextNumber);
            }

            DB::table('concern_reference_sequences')
                ->where('reference_year', $year)
                ->update(['last_number' => $nextNumber]);

            $ext   = pathinfo($draft['photo_path'], PATHINFO_EXTENSION) ?: 'jpg';
            $final = "concerns/{$ref}.{$ext}";
            Storage::disk('local')->move($draft['photo_path'], $final);

            return Concern::create([
                'reference'    => $ref,
                'title'        => $draft['title'],
                'user_id'      => $request->user()->id,
                'barangay'     => $draft['barangay'],
                'registered_barangay_id' => $registeredBarangay->id,
                'incident_barangay_id' => $draft['incident_barangay_id'],
                'registered_barangay' => $registeredBarangay->name,
                'strikes_count' => app(ViolationStrikeManager::class)->activeCount($user),
                'description'  => $draft['concern'],
                'location'     => $draft['location'] ?: null,
                'latitude'     => $draft['latitude'] ?? null,
                'longitude'    => $draft['longitude'] ?? null,
                'categories'   => $draft['categories'],
                'photo_path'   => $final,
                'photo_name'   => $draft['photo_name'],
                'photo_size'   => $draft['photo_size'] ?? 0,
                'submitted_at' => now(),
                'assigned_to'  => $assignedTo,
                'triage_status' => 'pending_review',
                'eo6_deadline_at' => now()->addHours(72),
            ]);
        });

        if (is_array($concern)) {
            return redirect()->route('concerns.create')
                ->withErrors([$concern['key'] => $concern['message']]);
        }

        session()->forget(self::DRAFT);

        AuditLogger::activity('Concern submitted', $concern->reference);

        // Analyze the concern and look for ordinances right away. If this fails, the concern is still saved.
        try {
            app(OrdinanceMatcher::class)->matchAndSave($concern);
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('concerns.confirmation', $concern);
    }

    /** Throw away the draft ("Clear form"). */
    public function clear()
    {
        $draft = session(self::DRAFT);

        if (! empty($draft['photo_path'])) Storage::disk('local')->delete($draft['photo_path']);

        session()->forget(self::DRAFT);

        return redirect()->route('concerns.create');
    }

    public function duplicateCheck(Request $request)
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'concern' => ['nullable', 'string', 'max:2000'],
            'incident_barangay_id' => ['required', 'integer', Rule::exists('barangays', 'id')->where('is_active', true)],
            'categories' => ['nullable', 'array', 'max:6'],
            'categories.*' => ['distinct', Rule::in(collect(config('concerns.categories'))
                ->filter(fn ($category) => $category['selectable'] ?? true)
                ->keys()->all())],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);
        $draft = [
            'title' => trim((string) ($data['title'] ?? '')),
            'concern' => trim((string) ($data['concern'] ?? '')),
            'incident_barangay_id' => (int) $data['incident_barangay_id'],
            'categories' => $data['categories'] ?? [],
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
        ];
        $matches = $this->findLikelyDuplicates($draft, $request->user());
        $selfDuplicate = $matches->first(fn (Concern $candidate) => $this->isExactSelfDuplicate($candidate, $draft, $request->user()));

        return response()->json([
            'exact_self_duplicate' => $selfDuplicate ? [
                'reference' => $selfDuplicate->reference,
                'url' => route('concerns.status', ['ref' => $selfDuplicate->reference]),
            ] : null,
            'matches' => $matches
                ->reject(fn (Concern $candidate) => $selfDuplicate?->is($candidate))
                ->take(3)
                ->map(function (Concern $candidate) {
                    $reportedAt = $candidate->submitted_at ?? $candidate->created_at;
                    $primaryCategoryKey = $candidate->categoryKeys()[0] ?? 'other';
                    $primaryCategory = config('concerns.categories.'.$primaryCategoryKey.'.label', 'Concern report');

                    return [
                        'reference' => $candidate->reference,
                        'primary_category' => $primaryCategory,
                        'status' => $candidate->statusLabel(),
                        'reported_date' => $reportedAt?->timezone('Asia/Manila')->format('M j, Y'),
                        'location' => $candidate->location ?: 'Not specified',
                        // The stored counter includes the master report itself.
                        'linked_report_count' => max(0, (int) $candidate->reports_count - 1),
                    ];
                })
                ->values(),
        ]);
    }

    /** Show the "concern received" page with the reference number. Only the owner can open it. */
    public function confirmation(Request $request, Concern $concern)
    {
        abort_unless($concern->user_id === $request->user()->id, 404);

        return view('concerns.confirmation', compact('concern'));
    }

    public function ordinances(Request $request)
    {
        $query = Ordinance::visibleToCitizens();
        $q = trim((string) $request->query('q', ''));
        $category = $request->query('category');
        $status = $request->query('status');
        $status = is_scalar($status) && in_array((string) $status, Ordinance::CITIZEN_STATUSES, true)
            ? (string) $status
            : '';
        $fiscalYear = $request->query('fiscal_year');
        $fiscalYear = is_scalar($fiscalYear) ? (string) $fiscalYear : '';
        $memberId = $request->query('member_id');
        $memberId = is_scalar($memberId) ? (string) $memberId : '';
        $yearExpression = match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%Y', enacted_on) AS INTEGER)",
            'pgsql' => 'EXTRACT(YEAR FROM enacted_on)',
            default => 'YEAR(enacted_on)',
        };
        $fiscalYears = (clone $query)->whereNotNull('enacted_on')
            ->selectRaw($yearExpression.' as year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn ($year) => (int) $year)
            ->values();
        $members = User::withTrashed()
            ->where('role', 'sb_member')
            ->orderBy('name')
            ->get(['id', 'name']);
        $categories = (clone $query)->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('number', 'like', $like)->orWhere('title', 'like', $like)->orWhere('summary', 'like', $like);
            });
        }
        if (in_array($fiscalYear, $fiscalYears->map(fn ($year) => (string) $year)->all(), true)) {
            $query->whereYear('enacted_on', $fiscalYear);
        }
        if ($memberId !== '' && $members->contains(fn ($member) => (string) $member->id === $memberId)) {
            $query->whereHas('authors', fn ($authors) => $authors->withTrashed()->where('users.id', (int) $memberId));
        }
        if ($category && $categories->contains($category)) {
            $query->where('category', $category);
        }
        if ($status !== '') {
            $query->where('status', $status);
        }
        $ordinances = $query->with('categoryRecord')->orderBy('number')->paginate(10)->withQueryString();

        return view('concerns.ordinances', [
            'ordinances' => $ordinances,
            'fiscalYears' => $fiscalYears,
            'members' => $members,
            'categories' => $categories,
            'filters' => ['q' => $q, 'fiscal_year' => $fiscalYear, 'member_id' => $memberId, 'category' => $category, 'status' => $status],
        ]);
    }

    public function ordinance(Ordinance $ordinance)
    {
        abort_unless($ordinance->isVisibleToCitizens(), 404);

        $fileAvailable = $ordinance->file_path && Storage::disk('local')->exists($ordinance->file_path);

        return view('concerns.ordinance', compact('ordinance', 'fileAvailable'));
    }

    public function previewOrdinance(Ordinance $ordinance)
    {
        if (! auth()->check() || auth()->user()?->role === 'citizen') {
            abort_unless($ordinance->isVisibleToCitizens(), 404);
        }

        $fileAvailable = $ordinance->file_path && Storage::disk('local')->exists($ordinance->file_path);
        $name = $fileAvailable
            ? basename($ordinance->file_name ?: $ordinance->file_path)
            : ($ordinance->number ?: 'ordinance');
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! in_array($extension, ['pdf', 'doc', 'docx'], true)) {
            $name .= '.pdf';
            $extension = 'pdf';
        }

        $contentType = match ($extension) {
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            default => 'application/pdf',
        };
        $headers = [
            'Content-Type' => $contentType,
            'Content-Disposition' => ($extension === 'pdf' ? 'inline' : 'attachment').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($fileAvailable) {
            return response()->file(Storage::disk('local')->path($ordinance->file_path), $headers);
        }

        return response($this->buildOrdinancePdf($ordinance), 200, $headers);
    }

    public function downloadOrdinance(Ordinance $ordinance)
    {
        abort_unless($ordinance->isVisibleToCitizens(), 404);

        if ($ordinance->file_path && Storage::disk('local')->exists($ordinance->file_path)) {
            $name = $ordinance->file_name ?: basename($ordinance->file_path);
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (! in_array($extension, ['pdf', 'doc', 'docx'], true)) {
                $name .= '.pdf';
            }
            return Storage::disk('local')->download($ordinance->file_path, $name);
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $ordinance->number ?: 'ordinance').'.pdf';
        $pdf = $this->buildOrdinancePdf($ordinance);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
        ]);
    }

    protected function buildOrdinancePdf(Ordinance $ordinance): string
    {
        $lines = [];
        $lines[] = ['text' => $ordinance->number ?: 'Ordinance', 'size' => 18, 'bold' => true];
        $lines[] = ['text' => $ordinance->title, 'size' => 14, 'bold' => true];
        $lines[] = ['text' => '', 'size' => 12, 'bold' => false];

        foreach ($ordinance->sections ?: [] as $section) {
            $lines[] = [
                'text' => $section['title'] ?? 'Section '.$section['n'],
                'size' => 12,
                'bold' => true,
            ];
            $lines[] = [
                'text' => $section['text'] ?? '',
                'size' => 11,
                'bold' => false,
            ];
            $lines[] = ['text' => '', 'size' => 11, 'bold' => false];
        }

        $content = "BT\n";
        $y = 760;
        foreach ($lines as $line) {
            $font = $line['bold'] ? 'F2' : 'F1';
            $size = $line['size'];
            foreach ($this->wrapPdfLine($line['text'], $line['bold'] ? 78 : 82) as $wrapped) {
                $content .= "/{$font} {$size} Tf\n";
                $content .= "1 0 0 1 72 {$y} Tm\n";
                $content .= '('.$this->escapePdfText($wrapped).") Tj\n";
                $y -= $size + 7;
                if ($y < 60) break 2;
            }
            $y -= 5;
        }
        $content .= "ET";

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>\nendobj",
            "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>\nendobj",
            "6 0 obj\n<< /Length ".strlen($content)." >>\nstream\n".$content."\nendstream\nendobj",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object."\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 7\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= 6; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size 7 /Root 1 0 R >>\n";
        $pdf .= "startxref\n".$xref."\n%%EOF";

        return $pdf;
    }

    protected function wrapPdfLine(string $text, int $characters): array
    {
        $text = preg_replace('/\s+/', ' ', trim($text)) ?: '';
        if ($text === '') return [''];

        $wrapped = wordwrap($text, $characters, "\n", false);
        return explode("\n", $wrapped);
    }

    protected function escapePdfText(string $text): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        return preg_replace('/[^\x20-\x7E]/', '', $text) ?: '';
    }

    /** Track a concern by reference number. People only see their own concerns. */
    public function status(Request $request)
    {
        $user = $request->user();
        $ref  = strtoupper(trim((string) $request->query('ref', '')));

        $concern = $ref === ''
            ? null
            : Concern::where('reference', $ref)
                ->where(function ($query) use ($user) {
                    $query->where('user_id', $user->id)
                        ->orWhereExists(function ($exists) use ($user) {
                            $exists->select(DB::raw(1))->from('concern_reports')
                                ->whereColumn('concern_reports.concern_id', 'concerns.id')
                                ->where('concern_reports.user_id', $user->id);
                        });
                })
                ->with(['reviewedBy.committeeAssignments', 'masterTicket'])
                ->first();

        $mine = Concern::where('user_id', $user->id)
            ->orWhereIn('id', DB::table('concern_reports')->where('user_id', $user->id)->pluck('concern_id'))
            ->latest('submitted_at')->limit(10)->get();
        $photoAvailable = $concern?->photo_path
            && Storage::disk('local')->exists($concern->photo_path);

        return view('concerns.status', compact('ref', 'concern', 'mine', 'photoAvailable'));
    }

    protected function findLikelyDuplicate(array $draft): ?Concern
    {
        $candidates = Concern::query()
            ->whereNull('canonical_concern_id')
            ->where('barangay', $draft['barangay'])
            ->where('submitted_at', '>=', now()->subDays(14))
            ->where(function ($query) use ($draft) {
                $query->whereNull('decision')->orWhere('decision', '!=', 'rejected');
            })->get();

        $categories = collect($draft['categories'] ?? []);
        $draftText = trim(($draft['title'] ?? '').' '.($draft['concern'] ?? ''));
        foreach ($candidates as $candidate) {
            $categorySimilar = $categories->intersect($candidate->categories ?: [])->isNotEmpty();
            $candidateText = trim(($candidate->title ?? '').' '.$candidate->description);
            similar_text(mb_strtolower($draftText), mb_strtolower($candidateText), $percent);
            if (! $categorySimilar && $percent < 55) continue;

            if (! empty($draft['latitude']) && $candidate->latitude) {
                $distance = $this->distanceMeters(
                    (float) $draft['latitude'], (float) $draft['longitude'],
                    (float) $candidate->latitude, (float) $candidate->longitude
                );
                if ($distance <= 150) return $candidate;
            } elseif ($categorySimilar) {
                return $candidate;
            }
        }

        return null;
    }

    /** Return a user-facing block when eligibility rules prevent this report. */
    private function submissionBlock(User $user): ?array
    {
        $activeStrikeCount = app(ViolationStrikeManager::class)->activeCount($user);

        // RA 7160 jurisdictional access and the portal's verification policy require an active,
        // verified citizen account whose first-login password setup is complete.
        if ($user->status === User::STATUS_SUSPENDED || $activeStrikeCount >= 3) {
            return ['key' => 'account_status', 'message' => 'Your account is suspended and cannot submit concerns.'];
        }

        if (! $user->isVerifiedCitizen()) {
            return ['key' => 'eligibility', 'message' => 'Only verified, active citizen accounts with a completed password setup can submit concerns.'];
        }

        return $this->rateLimitStatus($user);
    }

    /** Return a database-backed burst or rolling-hour submission limit. */
    private function rateLimitStatus(User $user): ?array
    {
        $now = now();
        $latestConcern = Concern::where('user_id', $user->id)
            ->orderByDesc('submitted_at')
            ->first(['submitted_at', 'created_at']);
        $latestSubmittedAt = $latestConcern?->submitted_at ?? $latestConcern?->created_at;

        if ($latestSubmittedAt && $latestSubmittedAt->gt($now->copy()->subMinutes(5))) {
            $retryAt = $latestSubmittedAt->copy()->addMinutes(5);
            $remainingSeconds = max(0, (int) $now->diffInSeconds($retryAt, false));

            return [
                'key' => 'rate_limit',
                'message' => 'Please wait '.$this->formatWait($remainingSeconds).' before submitting another concern (5-minute cooldown between reports).',
                'retry_after_seconds' => $remainingSeconds,
            ];
        }

        $hourAgo = $now->copy()->subHour();
        $hourWindow = Concern::where('user_id', $user->id)
            ->where(function ($query) use ($hourAgo) {
                $query->where('submitted_at', '>=', $hourAgo)
                    ->orWhere(function ($query) use ($hourAgo) {
                        $query->whereNull('submitted_at')
                            ->where('created_at', '>=', $hourAgo);
                    });
            });

        if ((clone $hourWindow)->count() >= 5) {
            $oldestInWindow = (clone $hourWindow)
                ->orderByRaw('COALESCE(submitted_at, created_at) ASC')
                ->firstOrFail(['submitted_at', 'created_at']);
            $oldestSubmittedAt = $oldestInWindow->submitted_at ?? $oldestInWindow->created_at;
            $retryAt = $oldestSubmittedAt->copy()->addHour();
            $remainingSeconds = max(0, (int) $now->diffInSeconds($retryAt, false));

            return [
                'key' => 'rate_limit',
                'message' => 'You have reached the limit of 5 concern submissions per hour. Please wait '.$this->formatWait($remainingSeconds).' before submitting again.',
                'retry_after_seconds' => $remainingSeconds,
            ];
        }

        return null;
    }

    private function formatWait(int $seconds): string
    {
        return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /**
     * Similar active tickets are suggested only within the incident barangay and 24-hour window.
     * RA 11032/QC iReport-inspired duplicate triage avoids throttling legitimate, distinct reports.
     */
    private function findLikelyDuplicates(array $draft, User $user): \Illuminate\Support\Collection
    {
        $incidentBarangayId = (int) ($draft['incident_barangay_id'] ?? 0);
        $barangayName = $incidentBarangayId
            ? Barangay::whereKey($incidentBarangayId)->value('name')
            : (string) ($draft['barangay'] ?? '');
        if (! $incidentBarangayId && $barangayName === '') {
            return collect();
        }

        $query = Concern::query()
            ->whereIn('triage_status', ['pending_review', 'in_progress'])
            ->whereNull('master_ticket_id')
            ->where('submitted_at', '>=', now()->subHours(24))
            ->where(function ($query) use ($incidentBarangayId, $barangayName) {
                if ($incidentBarangayId) {
                    $query->where('incident_barangay_id', $incidentBarangayId);
                }
                if ($barangayName !== '') {
                    $query->orWhere(function ($legacy) use ($barangayName) {
                        $legacy->whereNull('incident_barangay_id')->where('barangay', $barangayName);
                    });
                }
            });

        $candidates = $query->with('matchedOrdinance')->latest('submitted_at')->limit(100)->get();
        $categories = collect($draft['categories'] ?? []);
        $draftText = mb_strtolower(trim(($draft['title'] ?? '').' '.($draft['concern'] ?? '')));

        return $candidates->filter(function (Concern $candidate) use ($categories, $draftText, $draft, $user) {
            if ($this->isExactSelfDuplicate($candidate, $draft, $user)) {
                return true;
            }

            $categoryMatch = $categories->intersect($candidate->categories ?: [])->isNotEmpty();
            if (! $categoryMatch) {
                return false;
            }

            $candidateText = mb_strtolower(trim(($candidate->title ?? '').' '.$candidate->description));
            similar_text($draftText, $candidateText, $similarity);
            if ($similarity >= 55) {
                return true;
            }

            if (
                isset($draft['latitude'], $draft['longitude'])
                && $candidate->latitude !== null
                && $candidate->longitude !== null
            ) {
                return $this->distanceMeters(
                    (float) $draft['latitude'],
                    (float) $draft['longitude'],
                    (float) $candidate->latitude,
                    (float) $candidate->longitude
                ) <= 150;
            }

            return false;
        })->values();
    }

    private function isExactSelfDuplicate(Concern $candidate, array $draft, User $user): bool
    {
        if ((int) $candidate->user_id !== (int) $user->id) {
            return false;
        }

        $sameBarangay = isset($draft['incident_barangay_id'])
            ? (int) $candidate->incident_barangay_id === (int) $draft['incident_barangay_id']
            : $candidate->barangay === ($draft['barangay'] ?? null);

        return $sameBarangay
            && $this->normalizeDuplicateText((string) $candidate->title) === $this->normalizeDuplicateText((string) ($draft['title'] ?? ''))
            && $this->normalizeDuplicateText((string) $candidate->description) === $this->normalizeDuplicateText((string) ($draft['concern'] ?? ''));
    }

    private function normalizeDuplicateText(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($text)) ?: '');
    }

    protected function distanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
