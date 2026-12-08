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
use Illuminate\Validation\Rule;

/** Everything a citizen does with concerns: dashboard, submit (2 steps), confirmation, and status tracking. */
class ConcernController extends Controller
{
    private const DRAFT = 'concern_draft';
    private const DAILY_SUBMISSION_LIMIT = 3;

    /** "My Dashboard": counts and the latest submissions for the signed-in citizen. */
    public function dashboard(Request $request)
    {
        $mine = Concern::with('user.barangay')->where('user_id', $request->user()->id);

        $stats = [
            'total'        => (clone $mine)->count(),
            'under_review' => (clone $mine)->whereNull('reviewed_at')->whereNull('resolved_at')->count(),
            'resolved'     => (clone $mine)->whereNotNull('resolved_at')->count(),
        ];
        $ordinanceCount = Ordinance::published()->count();

        // Search and filters from the page address (?q=...&category=...&status=...&barangay=...)
        $filters  = $request->only(['q', 'category', 'status', 'barangay']);
        $filtered = collect($filters)->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty();

        $recent = (clone $mine)->filter($filters)->latest('submitted_at')->paginate(10)->withQueryString();

        return view('concerns.dashboard', compact('stats', 'ordinanceCount', 'recent', 'filters', 'filtered'));
    }

    /** Step 1: the form (restored from the draft when coming back from the review page). */
    public function create(Request $request)
    {
        $user = $request->user();
        $latestConcern = Concern::where('user_id', $user->id)->latest('created_at')->first();
        $cooldownEndsAt = $latestConcern?->created_at?->copy()->addMinutes(5);
        $cooldownActive = $cooldownEndsAt?->isFuture() ?? false;
        $remainingToday = max(0, self::DAILY_SUBMISSION_LIMIT - Concern::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDay())
            ->count());
        $submissionSuspendedUntil = $user->submission_suspended_until;
        $violationCount = app(ViolationStrikeManager::class)->activeCount($user);
        $accountSuspended = $user->status === User::STATUS_SUSPENDED || $violationCount >= 3;
        $suspensionActive = $submissionSuspendedUntil?->isFuture() ?? false;
        $pendingConcernActive = $violationCount < 2 && Concern::where('user_id', $user->id)
            ->whereNull('reviewed_at')
            ->exists();

        $barangays = Barangay::where('is_active',true)->orderBy('name')->pluck('name');
        return view('concerns.create', [
            'draft' => session(self::DRAFT, []),
            'barangays' => $barangays,
            'registeredBarangay' => $user->barangay?->name,
            'cooldownEndsAt' => $cooldownActive ? $cooldownEndsAt : null,
            'remainingToday' => $remainingToday,
            'accountSuspended' => $accountSuspended,
            'submissionSuspendedUntil' => $suspensionActive ? $submissionSuspendedUntil : null,
            'violationCount' => $violationCount,
            'permanentlyBlocked' => $accountSuspended && $violationCount >= 3,
            'pendingConcernActive' => $pendingConcernActive,
            'submissionLocked' => $accountSuspended || $suspensionActive || $pendingConcernActive,
            'submissionsBlocked' => $accountSuspended || $suspensionActive || $cooldownActive || $remainingToday === 0 || $pendingConcernActive,
        ]);
    }

    /** Validate the form and keep it as a draft in the session until the person confirms. */
    public function preview(Request $request)
    {
        if ($block = $this->submissionBlock($request->user())) {
            return back()->withInput()->withErrors([$block['key'] => $block['message']]);
        }

        $request->merge(['title' => trim((string) $request->input('title', ''))]);
        $registeredBarangay = $request->user()->barangay?->name;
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

        $data = $request->validate([
            'title'        => ['required', 'string', 'max:120'],
            'barangay'     => ['required', Rule::in(Barangay::where('is_active',true)->pluck('name')->all())],
            'concern'      => ['required', 'string', 'min:20', 'max:2000'],
            'location'     => ['nullable', 'string', 'max:150'],
            'latitude'     => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude'    => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'categories'   => ['nullable', 'array'],
            'categories.*' => [Rule::in(collect(config('concerns.categories'))
                ->filter(fn ($category) => $category['selectable'] ?? true)
                ->keys()->all())],
            'photo'        => [empty($draft['photo_path']) ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'title.required' => 'Please enter a short title for your concern.',
            'title.max'      => 'The concern title cannot be longer than 120 characters.',
            'barangay.required' => 'Please select a barangay.',
            'barangay.in'       => 'Please select a barangay from the list.',
            'latitude.required_with' => 'Please provide both coordinates for the map pin.',
            'longitude.required_with' => 'Please provide both coordinates for the map pin.',
            'concern.required'  => 'Please describe your concern (at least 20 characters).',
            'concern.min'       => 'Please describe your concern (at least 20 characters).',
            'photo.required'    => 'Please upload a JPG or PNG photo.',
            'photo.mimes'       => 'Please upload a JPG or PNG photo.',
            'photo.max'         => 'Photo must be 5 MB or smaller.',
            'photo.uploaded'    => 'The photo could not be uploaded. It must be 5 MB or smaller.',
        ]);

        if ($block = $this->submissionBlock($request->user(), $data['concern'])) {
            return back()->withInput()->withErrors([$block['key'] => $block['message']]);
        }

        if (
            isset($data['latitude'], $data['longitude'])
            && ! VictoriaBoundary::contains((float) $data['latitude'], (float) $data['longitude'])
        ) {
            return back()->withInput()->withErrors([
                'latitude' => 'The map pin must be inside Victoria. Please choose a location within the municipality boundary.',
            ]);
        }

        $photoPath = $draft['photo_path'] ?? null;
        $photoName = $draft['photo_name'] ?? null;
        $photoSize = $draft['photo_size'] ?? 0;

        session([self::DRAFT => [
            'title'      => $data['title'],
            'barangay'   => $data['barangay'],
            'registered_barangay' => $registeredBarangay,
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
    public function review()
    {
        $draft = session(self::DRAFT);

        if (! $draft) return redirect()->route('concerns.create');

        return view('concerns.review', ['draft' => $draft]);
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
        $registeredBarangay = $request->user()->barangay?->name;
        if (! $registeredBarangay) {
            return redirect()->route('concerns.create')->withErrors([
                'registered_barangay' => 'Your account has no registered barangay. Please contact the Municipal Hall before submitting a concern.',
            ]);
        }

        if (! is_array($draft) || empty($draft['photo_path']) || ! Storage::disk('local')->exists($draft['photo_path'])) {
            session()->forget(self::DRAFT);

            return redirect()->route('concerns.create')->withErrors(['photo' => 'Please upload your photo again.']);
        }
        if (empty($draft['title'])) {
            return redirect()->route('concerns.create')->withErrors(['title' => 'Please enter a title for your concern before submitting.']);
        }

        if (mb_strlen(trim((string) ($draft['concern'] ?? ''))) < 20) {
            return redirect()->route('concerns.create')->withErrors([
                'concern' => 'Please describe your concern (at least 20 characters).',
            ]);
        }
        if ($block = $this->submissionBlock($request->user(), $draft['concern'])) {
            return redirect()->route('concerns.create')->withErrors([$block['key'] => $block['message']]);
        }

        $duplicate = $this->findLikelyDuplicate($draft);
        if ($duplicate && ! $request->boolean('duplicate_confirmed') && ! $request->boolean('duplicate_different')) {
            session(['duplicate_concern_id' => $duplicate->id]);
            return view('concerns.duplicate', ['concern' => $duplicate, 'draft' => $draft]);
        }
        if ($request->boolean('duplicate_confirmed') && $request->filled('duplicate_concern_id')) {
            $canonical = Concern::find($request->input('duplicate_concern_id'));
            if ($canonical) {
                $canonical->increment('reports_count');
                DB::table('concern_reports')->insertOrIgnore([
                    'user_id' => $request->user()->id,
                    'concern_id' => $canonical->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                session()->forget(self::DRAFT);
                if (! empty($draft['photo_path'])) Storage::disk('local')->delete($draft['photo_path']);
                AuditLogger::activity('Duplicate concern linked', $canonical->reference);
                return redirect()->route('concerns.status', ['ref' => $canonical->reference])
                    ->with('status', 'Your report was linked to the existing concern.');
            }
        }

        $reviewers = Concern::primaryReviewersFor($draft['categories'] ?? []);
        $assignedTo = $reviewers ? implode('; ', $reviewers) : null;

        $concern = DB::transaction(function () use ($draft, $request, $assignedTo, $registeredBarangay) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if ($block = $this->submissionBlock($user, $draft['concern'])) {
                return $block;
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
                'registered_barangay' => $registeredBarangay,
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
        $publisher = $request->query('published_by');
        $publisher = is_scalar($publisher) ? (string) $publisher : '';
        $fiscalYears = (clone $query)->whereNotNull('enacted_on')->orderByDesc('enacted_on')->pluck('enacted_on')
            ->map(fn ($date) => (int) substr((string) $date, 0, 4))->unique()->values();
        $sbMembers = User::withTrashed()->where('role', 'sb_member')->orderBy('name')->pluck('name');
        $publishers = $sbMembers->merge((clone $query)->whereNotNull('published_by')->whereDoesntHave('authors')->distinct()->pluck('published_by'))
            ->filter()->unique()->sort()->values();

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('number', 'like', $like)->orWhere('title', 'like', $like)->orWhere('summary', 'like', $like);
            });
        }
        if (in_array($fiscalYear, $fiscalYears->map(fn ($year) => (string) $year)->all(), true)) {
            $query->whereYear('enacted_on', $fiscalYear);
        }
        if ($publisher !== '' && $publishers->contains($publisher)) {
            $query->where(function ($query) use ($publisher) {
                $query->whereHas('authors', fn ($authors) => $authors->withTrashed()->where('users.name', $publisher))
                    ->orWhere('published_by', $publisher);
            });
        }
        if ($category && array_key_exists($category, config('concerns.categories'))) {
            $query->where('category', $category);
        }
        if ($status !== '') {
            $query->where('status', $status);
        }
        $ordinances = $query->orderBy('number')->paginate(10)->withQueryString();

        return view('concerns.ordinances', [
            'ordinances' => $ordinances,
            'fiscalYears' => $fiscalYears,
            'publishers' => $publishers,
            'filters' => ['q' => $q, 'fiscal_year' => $fiscalYear, 'published_by' => $publisher, 'category' => $category, 'status' => $status],
        ]);
    }

    public function ordinance(Ordinance $ordinance)
    {
        abort_unless(in_array($ordinance->status, Ordinance::CITIZEN_STATUSES, true), 404);

        $fileAvailable = $ordinance->file_path && Storage::disk('local')->exists($ordinance->file_path);

        return view('concerns.ordinance', compact('ordinance', 'fileAvailable'));
    }

    public function previewOrdinance(Ordinance $ordinance)
    {
        if (! auth()->check() || auth()->user()?->role === 'citizen') {
            abort_unless(in_array($ordinance->status, Ordinance::CITIZEN_STATUSES, true), 404);
        }

        $fileAvailable = $ordinance->file_path && Storage::disk('local')->exists($ordinance->file_path);
        $name = $fileAvailable
            ? basename($ordinance->file_name ?: $ordinance->file_path)
            : ($ordinance->number ?: 'ordinance');
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name);
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') {
            $name .= '.pdf';
        }

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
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
        abort_unless(in_array($ordinance->status, Ordinance::CITIZEN_STATUSES, true), 404);

        if ($ordinance->file_path && Storage::disk('local')->exists($ordinance->file_path)) {
            $name = $ordinance->file_name ?: basename($ordinance->file_path);
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($extension !== 'pdf') {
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
                ->with(['reviewedBy.committeeAssignments'])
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

    /** Return a user-facing block when their account or recent submissions prevent another report. */
    private function submissionBlock(User $user, ?string $description = null): ?array
    {
        $activeStrikeCount = app(ViolationStrikeManager::class)->activeCount($user);

        if ($user->status === User::STATUS_SUSPENDED) {
            return ['key' => 'rate_limit', 'message' => 'Your account is suspended and cannot submit concerns.'];
        }
        if ($activeStrikeCount >= 3) {
            return ['key' => 'rate_limit', 'message' => 'Your account is suspended and cannot submit concerns.'];
        }

        if ($user->submission_suspended_until?->isFuture()) {
            return [
                'key' => 'rate_limit',
                'message' => 'Concern submissions are suspended until '.$user->submission_suspended_until->format('M j, Y h:i A').'.',
            ];
        }

        if ($activeStrikeCount < 2 && Concern::where('user_id', $user->id)->whereNull('reviewed_at')->exists()) {
            return [
                'key' => 'rate_limit',
                'message' => 'You can submit another concern after your current concern has been reviewed.',
            ];
        }

        $latestConcern = Concern::where('user_id', $user->id)->latest('created_at')->first();
        $cooldownEndsAt = $latestConcern?->created_at?->copy()->addMinutes(5);
        if ($cooldownEndsAt?->isFuture()) {
            return [
                'key' => 'rate_limit',
                'message' => 'Please wait until '.$cooldownEndsAt->format('h:i A').' before submitting another concern.',
            ];
        }

        $recent = Concern::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDay());
        if ($recent->count() >= self::DAILY_SUBMISSION_LIMIT) {
            return [
                'key' => 'rate_limit',
                'message' => 'You have reached the maximum of 3 concern submissions within the last 24 hours.',
            ];
        }

        $description = trim((string) $description);
        if ($description !== '' && Concern::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDay())
            ->whereRaw('LOWER(TRIM(description)) = ?', [mb_strtolower($description)])
            ->exists()) {
            return [
                'key' => 'concern',
                'message' => 'You have already submitted this exact concern within the last 24 hours.',
            ];
        }

        return null;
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
