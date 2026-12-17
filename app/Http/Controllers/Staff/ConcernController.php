<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Concern;
use App\Models\ConcernMatch;
use App\Models\Ordinance;
use App\Models\Violation;
use App\Models\UserViolation;
use App\Services\AuditLogger;
use App\Services\OrdinanceMatcher;
use App\Services\ViolationStrikeManager;
use App\Support\ExportSecurity;
use App\Support\SimpleReportPdf;
use App\Support\WorkingDayCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Staff and SB members reviewing concerns, ordinance matches, and their decisions. */
class ConcernController extends Controller
{
    /** All concerns, with search, status, barangay and category filters. 15 per page. */
    public function index(Request $request)
    {
        $filters = $request->only(['q', 'category', 'barangay']);
        $status  = $request->query('status');
        $staffStatus = $this->staffStatusFilter($status);
        $openQueue = in_array($status, [
            'needs_review',
            'no_ordinance',
            'Needs review',
            'No ordinance found',
        ], true);
        $dateFilters = $this->validatedConcernDateFilters($request);
        $sort = $this->concernSortOrder($request, $openQueue);
        $myOfficeQueue = $this->myOfficeQueueRequested($request);
        $groupBy = $request->boolean('group_by');
        $canTriage = $this->canManageConcerns($request->user());

        $query = Concern::with([
            'user.barangay',
            'matchedOrdinance',
            'matches.ordinance.keywordEntries',
            'masterTicket',
        ])->withCount('duplicateTickets')->filter($filters)->staffStatus($staffStatus);
        $this->applyConcernDateFilters($query, $dateFilters);
        $this->applyMyOfficeQueue($query, $request);
        if ($groupBy) {
            $driver = DB::connection()->getDriverName();
            $isMatchedSql = "(concerns.matched_at IS NOT NULL AND (concerns.decision IS NULL OR concerns.decision <> 'unmatched'))";
            $bestOrdinanceNumberSql = "(SELECT candidate_ordinance.number FROM concern_matches INNER JOIN ordinances AS candidate_ordinance ON candidate_ordinance.id = concern_matches.ordinance_id WHERE concern_matches.concern_id = concerns.id AND candidate_ordinance.status = 'Active' AND candidate_ordinance.jurisdiction = 'Municipality of Victoria' AND candidate_ordinance.ordinance_type = 'Regulatory' ORDER BY concern_matches.score DESC, concern_matches.id ASC LIMIT 1)";
            $bestOrdinanceIdSql = "(SELECT candidate_ordinance.id FROM concern_matches INNER JOIN ordinances AS candidate_ordinance ON candidate_ordinance.id = concern_matches.ordinance_id WHERE concern_matches.concern_id = concerns.id AND candidate_ordinance.status = 'Active' AND candidate_ordinance.jurisdiction = 'Municipality of Victoria' AND candidate_ordinance.ordinance_type = 'Regulatory' ORDER BY concern_matches.score DESC, concern_matches.id ASC LIMIT 1)";
            $selectedOrdinanceNumberSql = "(SELECT selected_ordinance.number FROM ordinances AS selected_ordinance WHERE selected_ordinance.id = concerns.matched_ordinance_id AND selected_ordinance.status = 'Active' AND selected_ordinance.jurisdiction = 'Municipality of Victoria' AND selected_ordinance.ordinance_type = 'Regulatory' LIMIT 1)";
            $selectedOrdinanceIdSql = "(SELECT selected_ordinance.id FROM ordinances AS selected_ordinance WHERE selected_ordinance.id = concerns.matched_ordinance_id AND selected_ordinance.status = 'Active' AND selected_ordinance.jurisdiction = 'Municipality of Victoria' AND selected_ordinance.ordinance_type = 'Regulatory' LIMIT 1)";
            $primaryCategorySql = $driver === 'sqlite'
                ? "COALESCE(json_extract(concerns.categories, '$[0]'), 'other')"
                : "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(concerns.categories, '$[0]')), 'other')";
            $bestOrdinanceIdLabelSql = $driver === 'sqlite'
                ? "('Ordinance ID ' || {$bestOrdinanceIdSql})"
                : "CONCAT('Ordinance ID ', {$bestOrdinanceIdSql})";
            $selectedOrdinanceIdLabelSql = $driver === 'sqlite'
                ? "('Ordinance ID ' || COALESCE({$selectedOrdinanceIdSql}, concerns.id))"
                : "CONCAT('Ordinance ID ', COALESCE({$selectedOrdinanceIdSql}, concerns.id))";
            $matchedGroupValueSql = "CASE WHEN {$bestOrdinanceIdSql} IS NOT NULL THEN COALESCE(NULLIF(TRIM({$bestOrdinanceNumberSql}), ''), {$bestOrdinanceIdLabelSql}) ELSE COALESCE(NULLIF(TRIM({$selectedOrdinanceNumberSql}), ''), {$selectedOrdinanceIdLabelSql}) END";
            $outerCategorySql = $driver === 'sqlite'
                ? "COALESCE(json_extract(concerns.categories, '$[0]'), 'other')"
                : "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(concerns.categories, '$[0]')), 'other')";
            $bulkCategorySql = $driver === 'sqlite'
                ? "COALESCE(json_extract(bulk_concern.categories, '$[0]'), 'other')"
                : "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(bulk_concern.categories, '$[0]')), 'other')";
            $bulkMatchedOrdinanceIdSql = "(SELECT candidate_ordinance.id FROM concern_matches INNER JOIN ordinances AS candidate_ordinance ON candidate_ordinance.id = concern_matches.ordinance_id WHERE concern_matches.concern_id = bulk_concern.id AND candidate_ordinance.status = 'Active' AND candidate_ordinance.jurisdiction = 'Municipality of Victoria' AND candidate_ordinance.ordinance_type = 'Regulatory' ORDER BY concern_matches.score DESC, concern_matches.id ASC LIMIT 1)";
            $bulkMatchedCountSql = "(SELECT COUNT(*) FROM concerns AS bulk_concern WHERE bulk_concern.barangay = concerns.barangay AND bulk_concern.triage_status IN ('pending_review', 'in_progress') AND bulk_concern.reviewed_at IS NULL AND (bulk_concern.decision IS NULL OR bulk_concern.decision NOT IN ('confirmed', 'rejected', 'unmatched')) AND {$bulkMatchedOrdinanceIdSql} = {$bestOrdinanceIdSql})";
            $bulkCategoryCountSql = "(SELECT COUNT(*) FROM concerns AS bulk_concern WHERE bulk_concern.barangay = concerns.barangay AND bulk_concern.triage_status IN ('pending_review', 'in_progress') AND bulk_concern.reviewed_at IS NULL AND (bulk_concern.decision IS NULL OR bulk_concern.decision NOT IN ('confirmed', 'rejected', 'unmatched')) AND {$bulkCategorySql} = {$outerCategorySql})";
            $bulkGroupCountSql = "CASE WHEN {$isMatchedSql} THEN {$bulkMatchedCountSql} ELSE {$bulkCategoryCountSql} END";
            $bulkPrioritySql = "CASE WHEN {$bulkGroupCountSql} >= 2 THEN 0 ELSE 1 END";

            $query
                ->orderByRaw($bulkPrioritySql)
                ->orderByRaw("{$bulkGroupCountSql} DESC")
                ->orderBy('concerns.barangay')
                ->orderByRaw("CASE WHEN {$isMatchedSql} THEN 0 ELSE 1 END")
                ->orderByRaw("CASE WHEN {$isMatchedSql} THEN LOWER({$matchedGroupValueSql}) ELSE LOWER({$primaryCategorySql}) END")
                ->when($sort === 'oldest', fn (Builder $builder) => $builder->oldest('concerns.created_at'))
                ->when($sort === 'newest', fn (Builder $builder) => $builder->latest('concerns.created_at'))
                ->orderBy('concerns.id');
        } elseif ($sort === 'oldest') {
            $query->oldest('concerns.created_at');
        } else {
            $query->latest('concerns.created_at');
        }
        $concerns = $query->paginate(15)->withQueryString();
        $concerns->getCollection()->each(function (Concern $concern) {
            $this->prepareQueueConcern($concern);
        });
        $activeOrdinances = $canTriage
            ? Ordinance::published()->orderBy('number')->get(['id', 'number', 'title'])
            : collect();

        return view('staff.concerns.index', [
            'concerns' => $concerns,
            'filters'  => array_merge($request->only(['q', 'category', 'barangay']), [
                'status' => $status,
                'date_from' => $dateFilters['date_from'] ?? '',
                'date_to' => $dateFilters['date_to'] ?? '',
                'sort' => $sort,
                'my_office' => $myOfficeQueue,
                'group_by' => $groupBy,
            ]),
            'total'    => Concern::count(),
            'canTriage' => $canTriage,
            'activeOrdinances' => $activeOrdinances,
        ]);
    }

    public function exportCsv(Request $request)
    {
        $concerns = $this->exportConcernQuery($request)->get();
        $headers = $this->standardConcernHeaders();

        $output = fopen('php://temp', 'w+');
        if ($output === false) {
            throw new \RuntimeException('Unable to create the CSV export.');
        }
        fputcsv($output, $headers, ',', '"', '');
        foreach ($concerns as $concern) {
            fputcsv($output, array_map(
                fn ($value) => ExportSecurity::csvSafe((string) $value),
                $this->standardConcernRow($concern),
            ), ',', '"', '');
        }
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        if ($csv === false) {
            throw new \RuntimeException('Unable to read the CSV export.');
        }
        ExportSecurity::audit('CSV', 'Assigned Concerns', $request->query(), $concerns->count(), $csv);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="citizen-concerns-'.now()->format('Y-m-d').'.csv"',
        ]);
    }

    public function exportPdf(Request $request)
    {
        $concerns = $this->exportConcernQuery($request)->get();
        $headers = $this->standardConcernHeaders();
        $rows = $concerns->map(fn (Concern $concern) => $this->standardConcernRow($concern))->all();
        $columns = array_map(fn (string $label) => ['label' => $label, 'width' => 80], $headers);
        $pdf = SimpleReportPdf::render('Citizen Concerns', $columns, $rows, [
            'Filters: '.json_encode($request->query(), JSON_UNESCAPED_SLASHES),
            'Records: '.$concerns->count(),
        ]);
        ExportSecurity::audit('PDF', 'Assigned Concerns', $request->query(), $concerns->count(), $pdf);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="citizen-concerns-'.now()->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function exportConcernQuery(Request $request)
    {
        $filters = $request->only(['q', 'category', 'barangay']);
        $rawStatus = $request->query('status');
        $status = $this->staffStatusFilter($rawStatus);
        $openQueue = in_array($rawStatus, [
            'needs_review',
            'no_ordinance',
            'Needs review',
            'No ordinance found',
        ], true);
        $sort = $this->concernSortOrder($request, $openQueue);
        $dateFilters = $this->validatedConcernDateFilters($request);

        $query = Concern::with(['user:id,name,violation_count', 'matchedOrdinance'])
            ->filter($filters)
            ->staffStatus($status);

        $this->applyConcernDateFilters($query, $dateFilters);
        $this->applyMyOfficeQueue($query, $request);

        return $sort === 'oldest'
            ? $query->oldest('concerns.created_at')
            : $query->latest('concerns.created_at');
    }

    private function standardConcernHeaders(): array
    {
        return [
            'Reference ID', 'Date Submitted', 'Complainant Name', 'Barangay',
            'Specific Location', 'Category', 'Subcategory / Issue', 'Description',
            'Matched Ordinance', 'Status', 'Strike Count', 'Assigned Office', 'Date Resolved',
        ];
    }

    private function standardConcernRow(Concern $concern): array
    {
        $categories = collect($concern->categoryKeys())
            ->map(fn (string $key) => config('concerns.categories.'.$key.'.label', ucfirst($key)))
            ->implode(' · ');
        $issue = trim((string) $concern->title);
        if ($issue === '' && in_array('flood', $concern->categoryKeys(), true) && preg_match('/drainage|waterway/i', (string) $concern->description)) {
            $issue = 'Drainage of Waterways';
        }
        $ordinance = $concern->matchedOrdinance;
        $strikeCount = (int) ($concern->user?->violation_count ?? 0);

        return [
            $concern->reference,
            $concern->submitted_at?->format('Y-m-d') ?? '—',
            $concern->user?->name ?: '—',
            $concern->barangay ?: '—',
            $concern->location ?: '—',
            $categories ?: 'Others',
            $issue !== '' ? $issue : '—',
            $concern->description ?: '—',
            $ordinance ? trim(($ordinance->number ? $ordinance->number.' · ' : '').$ordinance->title) : '—',
            $concern->staffStatus()[0],
            (string) $strikeCount,
            $concern->assigned_to ?: '—',
            $concern->resolved_at?->format('Y-m-d') ?? '—',
        ];
    }

    /**
     * One concern. The first time staff open it, it is analyzed (if needed) and the view is logged,
     * which also moves the citizen's tracker forward. Shows the candidate ordinances,
     * or the "no ordinance found" page when there are none.
     */
    public function show(Request $request, Concern $concern, OrdinanceMatcher $matcher)
    {
        $canDecide = $this->canManageConcerns($request->user());
        $canSuggestNew = $request->user()->isSbMember() || $canDecide;

        if (! $concern->viewed_at) {
            if (! $concern->analyzed_at) $matcher->matchAndSave($concern);

            $concern->viewed_at = Carbon::now();
            $concern->save();
            $concern->log('Viewed by staff');
        }

        $concern->load(['user.barangay', 'matches.ordinance', 'matchedOrdinance', 'userViolations', 'logs.user']);
        $candidates = $concern->matches
            ->filter(fn ($match) => $match->ordinance?->status === 'Active')
            ->sortByDesc('score')
            ->values();
        if ($candidates->contains(fn ($match) => ! is_array($match->reasons[0] ?? null))) {
            $candidates = $matcher->match($concern)->map(function ($result) use ($concern) {
                $match = new ConcernMatch([
                    'concern_id' => $concern->id,
                    'ordinance_id' => $result['ordinance']->id,
                    'score' => $result['score'],
                    'confidence' => $result['confidence'],
                    'reasons' => $result['reasons'],
                ]);
                $match->setRelation('ordinance', $result['ordinance']);

                return $match;
            });
        }
        $photoAvailable = $concern->photo_path && Storage::disk('local')->exists($concern->photo_path);

        // No suggestions: show the page for manual linking
        if ($candidates->isEmpty()) {
            return view('staff.concerns.nomatch', [
                'concern'   => $concern,
                'ordinances' => Ordinance::published()->orderBy('title')->get(['id', 'title', 'number']),
                'photoAvailable' => $photoAvailable,
                'canDecide' => $canDecide,
                'canSuggestNew' => $canSuggestNew,
            ]);
        }

        $cands = $candidates->map(fn ($m) => [
            'match' => $m,
            'breakdown' => collect($m->reasons)
                ->filter(fn ($criterion) => is_array($criterion))
                ->values(),
            'hits' => collect($m->reasons)
                ->filter(fn ($criterion) => is_array($criterion))
                ->flatMap(fn ($criterion) => $criterion['keywords'] ?? [])
                ->values()
                ->all(),
        ]);

        // Selected candidate: ?o=ID, else the one staff chose, else the best one
        $wanted   = (int) $request->query('o', $concern->matched_ordinance_id);
        $selected = $cands->first(fn ($c) => $c['match']->ordinance_id === $wanted) ?? $cands->first();

        return view('staff.concerns.show', [
            'concern'  => $concern,
            'cands'    => $cands,
            'selected' => $selected,
            'section'  => $selected['match']->ordinance->bestSection($selected['hits']),
            'offices'  => $this->offices($concern),
            'endorsementOffices' => $this->endorsementOffices($concern),
            'photoAvailable' => $photoAvailable,
            'canDecide' => $canDecide,
            'canSuggestNew' => $canSuggestNew,
        ]);
    }

    /** Serve a concern photo privately to an authenticated staff or SB member. */
    public function photo(Concern $concern)
    {
        if (! $concern->photo_path || ! Storage::disk('local')->exists($concern->photo_path)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($concern->photo_path), [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Endorse the open concerns selected from one visible queue cluster. */
    public function bulkEndorse(Request $request)
    {
        $this->authorizeConcernMutation($request);

        $data = $request->validate([
            'concern_ids' => ['required', 'array', 'min:2'],
            'concern_ids.*' => ['required', 'integer', 'distinct', Rule::exists('concerns', 'id')],
            'assigned_to' => ['required', 'string', 'max:160'],
            'ordinance_id' => ['nullable', 'integer', Rule::exists('ordinances', 'id')->where('status', 'Active')],
            'sla_tier_days' => ['required', 'integer', Rule::in([3, 7, 20])],
            'remarks' => ['nullable', 'string', 'max:500'],
            'index_query' => ['nullable', 'string', 'max:4000'],
        ]);
        $concernIds = array_map('intval', $data['concern_ids']);
        $remarks = trim((string) ($data['remarks'] ?? ''));

        $endorsedCount = DB::transaction(function () use ($request, $data, $concernIds, $remarks) {
            $tickets = Concern::with(['matchedOrdinance', 'matches.ordinance'])
                ->whereIn('id', $concernIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($tickets->count() !== count($concernIds)) {
                throw ValidationException::withMessages([
                    'concern_ids' => 'One or more selected concerns are no longer available.',
                ]);
            }

            $firstTicket = $tickets->first();
            $group = $this->queueGroupDetails($firstTicket);
            if (! $this->isOpenTriageConcern($firstTicket)) {
                throw ValidationException::withMessages([
                    'concern_ids' => 'Only open, unreviewed concerns can be bulk-endorsed.',
                ]);
            }

            if (! in_array($data['assigned_to'], $this->endorsementOffices($firstTicket), true)) {
                throw ValidationException::withMessages([
                    'assigned_to' => 'Select MENRO or the Barangay Captain for this concern cluster.',
                ]);
            }

            foreach ($tickets as $ticket) {
                if (! $this->isOpenTriageConcern($ticket)) {
                    throw ValidationException::withMessages([
                        'concern_ids' => 'Only open, unreviewed concerns can be bulk-endorsed.',
                    ]);
                }

                if ($ticket->barangay !== $firstTicket->barangay
                    || $this->queueGroupDetails($ticket)['key'] !== $group['key']) {
                    throw ValidationException::withMessages([
                        'concern_ids' => 'All selected concerns must belong to the same barangay and ordinance/category cluster.',
                    ]);
                }
            }

            $ordinance = null;
            if (filled($data['ordinance_id'] ?? null)) {
                $ordinance = Ordinance::query()
                    ->whereKey($data['ordinance_id'])
                    ->where('status', 'Active')
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $now = now();
            $tierDays = (int) $data['sla_tier_days'];
            foreach ($tickets as $ticket) {
                $submittedAt = $ticket->submitted_at ?: $ticket->created_at ?: $now;
                $updates = [
                    'triage_status' => 'in_progress',
                    'decision' => 'confirmed',
                    'reviewed_at' => $now,
                    'reviewed_by' => $request->user()->id,
                    'rejection_reason' => null,
                    'match_confirmed_at' => $now,
                    'assigned_to' => $data['assigned_to'],
                    'sla_tier_days' => $tierDays,
                    'eo6_deadline_at' => $ticket->eo6_deadline_at ?: $submittedAt->copy()->addHours(72),
                    'ra11032_deadline_at' => WorkingDayCalculator::add($submittedAt->copy(), $tierDays),
                ];
                if ($ordinance) {
                    $updates['matched_ordinance_id'] = $ordinance->id;
                    $updates['matched_at'] = $ticket->matched_at ?: $now;
                }

                $ticket->forceFill($updates)->save();
                $log = 'Bulk endorsed to '.$data['assigned_to'].' for '.$tierDays.' working days.'
                    .($ordinance ? ' '.$ordinance->title.'.' : '')
                    .($remarks !== '' ? ' Remarks: '.$remarks : '');
                $ticket->log($log, $request->user());
                Notification::create([
                    'user_id' => $ticket->user_id,
                    'title' => $ticket->isEnvironmentRelated() ? 'Concern approved' : 'Concern reviewed',
                    'message' => 'Concern '.$ticket->reference.' was endorsed to '.$data['assigned_to']
                        .' with a '.$tierDays.' working-day resolution target.',
                    'type' => 'concern',
                    'link' => route('concerns.status', ['ref' => $ticket->reference]),
                ]);
            }

            AuditLogger::activity(
                'Concern cluster bulk-endorsed',
                $tickets->count().' concerns · '.$data['assigned_to'].' · '.$tierDays.' working days'
                    .($ordinance ? ' · '.$ordinance->title : ''),
                $request->user(),
            );

            return $tickets->count();
        });

        return $this->redirectToConcernIndex($request)
            ->with('status', $endorsedCount.' concerns in the cluster were endorsed.');
    }

    /** Confirm the selected ordinance match. */
    public function decide(Request $request, Concern $concern)
    {
        $this->authorizeConcernMutation($request);

        $data = $request->validate([
            'action'       => ['required', Rule::in(['confirm'])],
            'ordinance_id' => ['required', Rule::exists('ordinances', 'id')->where('status', 'Active')],
            'assigned_to'  => ['required', 'string', 'max:160', Rule::in($this->endorsementOffices($concern))],
            'sla_tier_days' => ['required', 'integer', Rule::in([3, 7, 20])],
            'note'         => ['required', 'string', 'max:500'],
        ], [
            'ordinance_id.exists' => 'Select an active ordinance before confirming the match.',
            'assigned_to.required' => 'Select the office responsible for resolving this concern.',
            'sla_tier_days.in' => 'Select a 3, 7, or 20 working-day resolution target.',
            'note.required' => 'Please add a message before confirming the match.',
        ]);

        $note      = trim($data['note'] ?? '');
        $environmentConcern = $concern->isEnvironmentRelated();

        DB::transaction(function () use ($request, $concern, $data, $note, $environmentConcern) {
            $ticket = Concern::whereKey($concern->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpenTicket($ticket);
            if ($ticket->decision === 'confirmed') {
                throw ValidationException::withMessages([
                    'decision' => 'This match was already confirmed and cannot be confirmed twice.',
                ]);
            }

            $ordinance = Ordinance::query()
                ->whereKey($data['ordinance_id'])
                ->where('status', 'Active')
                ->lockForUpdate()
                ->firstOrFail();
            $submittedAt = $ticket->submitted_at ?: now();
            $tierDays = (int) $data['sla_tier_days'];

            $ticket->forceFill([
                'triage_status' => 'in_progress',
                'decision' => 'confirmed',
                'matched_ordinance_id' => $ordinance->id,
                'matched_at' => $ticket->matched_at ?: now(),
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
                'rejection_reason' => null,
                'match_confirmed_at' => now(),
                'assigned_to' => $data['assigned_to'],
                'sla_tier_days' => $tierDays,
                'eo6_deadline_at' => $ticket->eo6_deadline_at ?: $submittedAt->copy()->addHours(72),
                'ra11032_deadline_at' => WorkingDayCalculator::add($submittedAt->copy(), $tierDays),
            ])->save();

            $ticket->log(
                ($environmentConcern ? 'Concern approved and endorsed to ' : 'Match confirmed and endorsed to ')
                    .$data['assigned_to'].' for '.$tierDays.' working days. '.$ordinance->title.'.'
                    .($note !== '' ? ' Note: '.$note : ''),
                $request->user(),
            );
            AuditLogger::activity(
                $environmentConcern ? 'Environment concern approved and endorsed' : 'Match confirmed and endorsed',
                $ticket->reference.' · '.$data['assigned_to'].' · '.$tierDays.' working days · '.$ordinance->title,
                $request->user(),
            );
            Notification::create([
                'user_id' => $ticket->user_id,
                'title' => $environmentConcern ? 'Concern approved' : 'Concern reviewed',
                'message' => 'Concern '.$ticket->reference.' was endorsed to '.$data['assigned_to']
                    .' with a '.$tierDays.' working-day resolution target.',
                'type' => 'concern',
                'link' => route('concerns.status', ['ref' => $ticket->reference]),
            ]);
        });

        $message = $environmentConcern ? 'Concern approved.' : 'Match confirmed.';
        $statusMessage = $message.' Reviewed by '.$request->user()->username.'.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'id' => $concern->id,
                'status_label' => 'Reviewed',
            ]);
        }

        if ($request->boolean('from_index')) {
            return $this->redirectToConcernIndex($request)->with('status', $statusMessage);
        }

        return redirect()->route('staff.dashboard')->with('status', $statusMessage);
    }

    /** Mark a reviewed concern resolved after MENRO verifies the field outcome. */
    public function resolve(Request $request, Concern $concern)
    {
        $this->authorizeConcernMutation($request);

        $data = $request->validate([
            'resolution_note' => ['required', 'string', 'min:20', 'max:2000'],
        ]);
        $resolutionNote = trim($data['resolution_note']);

        DB::transaction(function () use ($request, $concern, $resolutionNote) {
            $ticket = Concern::whereKey($concern->id)->lockForUpdate()->firstOrFail();
            if ($ticket->triage_status !== 'in_progress'
                || $ticket->decision !== 'confirmed'
                || $ticket->reviewed_at === null
                || $ticket->resolved_at !== null) {
                throw ValidationException::withMessages([
                    'ticket' => 'Only reviewed, unresolved concerns can be marked resolved.',
                ]);
            }

            $ticket->forceFill([
                'triage_status' => 'resolved',
                'resolved_at' => now(),
                'reviewed_by' => $request->user()->id,
            ])->save();
            $ticket->log('Marked resolved. Outcome: '.$resolutionNote, $request->user());
            AuditLogger::activity('Concern resolved', $ticket->reference.' · '.$resolutionNote, $request->user());
            Notification::create([
                'user_id' => $ticket->user_id,
                'title' => 'Concern resolved',
                'message' => 'Concern '.$ticket->reference.' was marked resolved. Outcome: '.$resolutionNote,
                'type' => 'concern',
                'link' => route('concerns.status', ['ref' => $ticket->reference]),
            ]);
        });

        return redirect()->route('staff.concerns.show', $concern)
            ->with('status', 'Concern marked resolved.');
    }

    /** Disapprove a concern and record at most one strike for selected violation categories. */
    public function disapprove(Request $request, Concern $concern, ViolationStrikeManager $strikeManager)
    {
        $this->authorizeConcernMutation($request);

        $request->merge(['remarks' => trim((string) $request->input('remarks', ''))]);
        $data = $request->validate([
            'categories' => ['required', 'array', 'min:1', 'max:3'],
            'categories.*' => ['required', 'string', 'distinct', Rule::in([
                'duplicate', 'outside_jurisdiction', 'incomplete', 'sexual_harassment', 'troll_spam', 'misinformation',
            ])],
            'remarks' => ['required', 'string', 'min:20', 'max:2000'],
        ], [
            'categories.required' => 'Select at least one disapproval category.',
            'categories.min' => 'Select at least one disapproval category.',
            'categories.max' => 'Select no more than three disapproval categories.',
            'remarks.min' => 'The disapproval reason must be at least 20 characters.',
        ]);

        $labels = [
            'duplicate' => 'Duplicate concern',
            'outside_jurisdiction' => 'Outside municipal jurisdiction',
            'incomplete' => 'Incomplete or unclear details',
            'sexual_harassment' => 'Sexual harassment / explicit content',
            'troll_spam' => 'Trolls / spam / gibberish submission',
            'misinformation' => 'Misinformation / false report',
        ];
        $violationCategories = ['sexual_harassment', 'troll_spam', 'misinformation'];
        $selectedViolationCategories = array_values(array_intersect($data['categories'], $violationCategories));
        $recordViolation = $selectedViolationCategories !== [];

        $actor = $request->user();
        $reasonLabel = implode(', ', array_map(fn ($category) => $labels[$category], $data['categories']));
        $remarks = trim($data['remarks']);

        $result = DB::transaction(function () use ($concern, $actor, $data, $reasonLabel, $remarks, $selectedViolationCategories, $recordViolation, $labels, $strikeManager) {
            $lockedConcern = Concern::whereKey($concern->id)->lockForUpdate()->firstOrFail();
            if ($lockedConcern->decision === 'confirmed') {
                return 'A confirmed concern cannot be disapproved.';
            }
            if ($lockedConcern->decision === 'rejected') {
                return 'This concern has already been disapproved.';
            }

            $user = User::whereKey($lockedConcern->user_id)->lockForUpdate()->firstOrFail();
            $rejectionReason = $reasonLabel.': '.$remarks;

            $lockedConcern->forceFill([
                'decision' => 'rejected',
                'reviewed_at' => now(),
                'reviewed_by' => $actor->id,
                'rejection_reason' => $rejectionReason,
                'match_confirmed_at' => null,
            ])->save();
            $lockedConcern->log('Concern disapproved. Categories: '.$reasonLabel.'. Remarks: '.$remarks, $actor);

            if ($recordViolation && ! Violation::where('concern_id', $lockedConcern->id)->exists()) {
                $violationLabels = array_map(fn ($category) => $labels[$category], $selectedViolationCategories);
                $violationDescription = implode(', ', $violationLabels);
                $violation = UserViolation::create([
                    'user_id' => $user->id,
                    'concern_id' => $lockedConcern->id,
                    'recorded_by' => $actor->id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                    'barangay' => $lockedConcern->barangay,
                    'category' => 'user_violation',
                    'reason' => $selectedViolationCategories[0],
                    'reasons' => $selectedViolationCategories,
                    'remarks' => $remarks,
                    'description' => $remarks,
                    'occurred_at' => now()->toDateString(),
                    'status' => 'open',
                ]);
                $strike = $strikeManager->reconcile($user);
                $action = $strike >= 3 ? 'account_suspended' : 'warning';
                $violation->forceFill([
                    'reference' => 'VIC-VIO-'.now()->format('Y').'-'.str_pad((string) $violation->id, 6, '0', STR_PAD_LEFT),
                    'action_taken' => $action,
                ])->save();
                $lockedConcern->log('User violation strike '.$strike.' recorded for '.$violationDescription.'. Action: '.$action.'.', $actor);
                AuditLogger::activity('User violation recorded', $violation->reference.' · strike '.$strike.' · '.$action, $actor);

                [$strikeTitle, $strikeMessage, $notificationType] = match ($strike) {
                    1 => [
                        'Account Warning (Strike 1 of 3)',
                        'Violations recorded for '.$violationDescription.' on concern '.$lockedConcern->reference.'. Two active strikes do not limit distinct reports; an account is suspended at three active strikes.',
                        'strike_warning',
                    ],
                    2 => [
                        'Account Warning (Strike 2 of 3)',
                        'Violations recorded for '.$violationDescription.' on concern '.$lockedConcern->reference.'. One more active strike will suspend the account.',
                        'strike_warning',
                    ],
                    default => [
                        'Account Suspended (Strike 3 of 3)',
                        'Violations recorded for '.$violationDescription.' on concern '.$lockedConcern->reference.'. Your account is suspended. Contact Municipal Hall to request a review.',
                        'strike_blocked',
                    ],
                };
                Notification::create([
                    'user_id' => $user->id,
                    'title' => $strikeTitle,
                    'message' => $strikeMessage,
                    'type' => $notificationType,
                    'link' => route('concerns.status', ['ref' => $lockedConcern->reference]),
                ]);
            }

            Notification::create([
                'user_id' => $user->id,
                'title' => 'Concern disapproved',
                'message' => 'Concern '.$lockedConcern->reference.' was disapproved. '.$rejectionReason,
                'type' => 'concern',
                'link' => route('concerns.status', ['ref' => $lockedConcern->reference]),
            ]);

            AuditLogger::activity('Concern disapproved', $lockedConcern->reference.' · '.$reasonLabel, $actor);

            return null;
        });

        if ($result !== null) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $result,
                ], 422);
            }

            $redirect = $request->boolean('from_index')
                ? $this->redirectToConcernIndex($request)
                : back();

            return $redirect->withErrors(['disapprove' => $result]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'id' => $concern->id,
                'status_label' => 'Disapproved',
            ]);
        }

        if ($request->boolean('from_index')) {
            return $this->redirectToConcernIndex($request)
                ->with('status', 'Concern disapproved and the decision was recorded.')
                ->with('status_type', 'error');
        }

        return back()
            ->with('status', 'Concern disapproved and the decision was recorded.')
            ->with('status_type', 'error');
    }

    /** Send the concern to another office, with a reason (shown in the activity log). */
    public function reassign(Request $request, Concern $concern)
    {
        $this->authorizeConcernMutation($request);

        $data = $request->validate([
            'assigned_to' => ['required', Rule::in($this->offices($concern))],
            'reason'      => ['required', 'string', 'min:5', 'max:500'],
        ], ['reason.min' => 'Please write a short reason (at least 5 characters).', 'reason.required' => 'Please write a short reason (at least 5 characters).']);

        $concern->forceFill(['assigned_to' => $data['assigned_to']])->save();
        $concern->log('Reassigned to '.$data['assigned_to'].'. Reason: '.trim($data['reason']));
        AuditLogger::activity('Concern reassigned', $concern->reference.' · '.$data['assigned_to']);

        return back()->with('status', 'Concern reassigned.');
    }

    /** No-match page: link an ordinance by hand. */
    public function link(Request $request, Concern $concern)
    {
        $this->authorizeConcernMutation($request);

        $data = $request->validate([
            'ordinance_id' => ['required', Rule::exists('ordinances', 'id')->where('status', 'Active')],
            'reason'       => ['nullable', 'string', 'max:500'],
        ], [
            'ordinance_id.exists' => 'Select an active ordinance to approve or link this concern.',
        ]);

        $ordinance = Ordinance::findOrFail($data['ordinance_id']);
        $reason    = trim($data['reason'] ?? '');

        $concern->forceFill([
            'decision'             => 'confirmed',
            'matched_ordinance_id' => $ordinance->id,
            'reviewed_at'          => now(),
            'reviewed_by'          => $request->user()->id,
        ])->save();

        $concern->log('Manually linked to '.$ordinance->title.'.'.($reason !== '' ? ' Reason: '.$reason : ''));
        $environmentConcern = $concern->isEnvironmentRelated();
        AuditLogger::activity(
            $environmentConcern ? 'Environment concern approved' : 'Ordinance linked manually',
            $concern->reference.' · '.$ordinance->title
        );
        if ($environmentConcern) {
            Notification::create([
                'user_id' => $concern->user_id,
                'title' => 'Concern approved',
                'message' => 'Concern '.$concern->reference.' was approved.',
                'type' => 'concern',
                'link' => route('concerns.status', ['ref' => $concern->reference]),
            ]);
        }

        return back()->with('status', $environmentConcern ? 'Concern approved.' : 'Ordinance linked.');
    }

    /** No-match page: mark the concern as unmatched (it counts as reviewed). */
    public function unmatched(Request $request, Concern $concern)
    {
        $this->authorizeConcernMutation($request);
        $environmentConcern = $concern->isEnvironmentRelated();
        if ($environmentConcern) {
            return back()->withErrors([
                'disapprove' => 'Select a disapproval category using the Disapprove concern form.',
            ]);
        }

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000', $this->moreThanTwentyWords()],
        ], [
            'rejection_reason.required' => 'Please explain why you are disapproving this concern.',
        ]);
        $reason = trim($data['rejection_reason'] ?? '');

        $concern->forceFill([
            'decision' => 'unmatched',
            'reviewed_at' => now(),
            'reviewed_by' => $request->user()->id,
            'rejection_reason' => $reason !== '' ? $reason : null,
        ])->save();

        $concern->log('Marked as unmatched'.($reason !== '' ? '. Reason: '.$reason : ''));
        AuditLogger::activity('Concern marked unmatched', $concern->reference);
        Notification::create([
            'user_id' => $concern->user_id,
            'title' => 'Concern disapproved',
            'message' => 'Concern '.$concern->reference.' was disapproved. Reason: '.$reason,
            'type' => 'concern',
            'link' => route('concerns.status', ['ref' => $concern->reference]),
        ]);

        return back()
            ->with('status', $environmentConcern
                ? 'Concern disapproved. The reason was sent to the citizen.'
                : "Marked as unmatched. The citizen's tracker now shows Reviewed.")
            ->with('status_type', 'error');
    }

    public function snooze(Request $request, Concern $concern)
    {
        $this->authorizeConcernMutation($request);

        $concern->forceFill(['reminder_snoozed_at' => now()->addDay()])->save();
        $concern->log('Review reminder snoozed for one day', auth()->user());

        return back()->with('status', 'Reminder snoozed until tomorrow.');
    }

    /** No-match page: flag the concern as a possible new ordinance for the Sangguniang Bayan. */
    public function suggestNew(Request $request, Concern $concern)
    {
        if ($request->user()->isStaff()) {
            $this->authorizeConcernMutation($request);
        } elseif (! $request->user()->isSbMember()) {
            abort(403, 'Only Staff or SB Members may draft legislative concern suggestions.');
        }

        $concern->forceFill(['suggest_new' => true])->save();

        $concern->log('Flagged as a suggestion for a new ordinance');
        AuditLogger::activity('Flagged for a new ordinance', $concern->reference);

        return back()->with('status', 'Flagged as a possible new ordinance.');
    }

    /** The offices a concern can be sent to (includes the barangay captain of its barangay). */
    private function offices(Concern $concern): array
    {
        $members = User::where('role','sb_member')->where('is_active',true)
            ->pluck('name')->map(fn ($name) => 'SB member: '.$name);
        $reviewers = collect($concern->primaryReviewers());
        $offices = $members->merge($reviewers);

        if ($reviewers->isNotEmpty()) {
            $offices->push($reviewers->implode('; '));
        }

        return $offices->push('Barangay Captain of '.$concern->barangay)->unique()->values()->all();
    }

    private function endorsementOffices(Concern $concern): array
    {
        return [
            'MENRO',
            'Barangay Captain of '.$concern->barangay,
        ];
    }

    private function prepareQueueConcern(Concern $concern): void
    {
        $group = $this->queueGroupDetails($concern);
        $concern->setAttribute('queue_group_key', $group['key']);
        $concern->setAttribute('queue_group_type', $group['type']);
        $concern->setAttribute('queue_group_value', $group['value']);
        $concern->setAttribute('queue_group_label', $group['label']);
        $concern->setAttribute('queue_group_ordinance_id', $group['ordinance_id']);
    }

    private function queueGroupDetails(Concern $concern): array
    {
        $rules = config('ordinance_matching');
        foreach ($concern->matches as $match) {
            $reweighted = OrdinanceMatcher::reweightSavedBreakdown(
                (array) ($match->reasons ?? []),
                $match->ordinance?->isMatchingEligible() ?? false,
                $rules,
            );
            if ($reweighted !== null) {
                $match->setAttribute('score', $reweighted['score']);
                $match->setAttribute('reasons', $reweighted['breakdown']);
            }
        }

        $topMatch = $concern->matches
            ->filter(fn ($match) => $match->ordinance?->isMatchingEligible())
            ->sortByDesc('score')
            ->first();
        $groupOrdinance = $topMatch?->ordinance
            ?? ($concern->matchedOrdinance?->isMatchingEligible() ? $concern->matchedOrdinance : null);
        $barangayKey = mb_strtolower(trim((string) $concern->barangay));

        if ($concern->isMatched()) {
            $number = trim((string) $groupOrdinance?->number);
            $value = $number !== '' ? $number : 'Ordinance ID '.($groupOrdinance?->id ?? $concern->id);

            return [
                'key' => $barangayKey.'|ordinance|'.mb_strtolower($value),
                'type' => 'ordinance',
                'value' => $value,
                'label' => $number !== '' ? $number : $value,
                'ordinance_id' => $groupOrdinance?->id,
                'top_match' => $topMatch,
            ];
        }

        $categoryKey = $concern->categoryKeys()[0] ?? 'other';
        $categoryLabel = config('concerns.categories.'.$categoryKey.'.label', ucfirst($categoryKey));

        return [
            'key' => $barangayKey.'|category|'.mb_strtolower($categoryKey),
            'type' => 'category',
            'value' => $categoryKey,
            'label' => $categoryLabel.' (No ordinance)',
            'ordinance_id' => null,
            'top_match' => $topMatch,
        ];
    }

    private function isOpenTriageConcern(Concern $concern): bool
    {
        return in_array($concern->triage_status, ['pending_review', 'in_progress'], true)
            && $concern->reviewed_at === null
            && ! in_array($concern->decision, ['confirmed', 'rejected'], true);
    }

    private function myOfficeQueueRequested(Request $request): bool
    {
        return $request->boolean('my_office');
    }

    private function staffStatusFilter(?string $status): ?string
    {
        return [
            'needs_review' => 'Needs review',
            'reviewed' => 'Reviewed',
            'disapproved' => 'Disapproved',
            'unmatched' => 'Unmatched',
            'no_ordinance' => 'No ordinance found',
        ][$status] ?? $status;
    }

    private function concernSortOrder(Request $request, bool $openQueue): string
    {
        return $request->validate([
            'sort' => ['nullable', 'string', Rule::in(['oldest', 'newest'])],
        ])['sort'] ?? ($openQueue ? 'oldest' : 'newest');
    }

    private function validatedConcernDateFilters(Request $request): array
    {
        $dates = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (! empty($dates['date_from']) && ! empty($dates['date_to'])
            && $dates['date_to'] < $dates['date_from']) {
            throw ValidationException::withMessages([
                'date_to' => 'The To Date must be on or after the From Date.',
            ]);
        }

        return $dates;
    }

    private function applyConcernDateFilters(Builder $query, array $dates): Builder
    {
        if (! empty($dates['date_from'])) {
            $query->whereDate('concerns.created_at', '>=', $dates['date_from']);
        }
        if (! empty($dates['date_to'])) {
            $query->whereDate('concerns.created_at', '<=', $dates['date_to']);
        }

        return $query;
    }

    private function redirectToConcernIndex(Request $request)
    {
        $query = [];
        $serializedQuery = $request->input('index_query');
        if (is_string($serializedQuery)) {
            parse_str($serializedQuery, $query);
        }
        $filters = [];
        foreach (['q', 'category', 'barangay', 'status', 'date_from', 'date_to', 'sort', 'my_office', 'group_by'] as $key) {
            if (array_key_exists($key, $query) && is_scalar($query[$key])) {
                $filters[$key] = $query[$key];
            }
        }

        return redirect()->route('staff.concerns.index', $filters);
    }

    private function applyMyOfficeQueue(Builder $query, Request $request): Builder
    {
        if (! $this->myOfficeQueueRequested($request)) {
            return $query;
        }

        $user = $request->user();
        $office = trim((string) $user?->office_or_committee);
        $officeNames = collect([$office, Str::before($office, ' (')])
            ->map(fn (string $name) => mb_strtolower(trim($name)))
            ->filter()
            ->unique()
            ->values();
        $assignedCategories = collect($user?->assigned_categories ?? [])
            ->filter(fn ($category) => is_string($category) && array_key_exists($category, config('concerns.categories', [])))
            ->values();

        if ($officeNames->isEmpty() && $assignedCategories->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $assignment) use ($officeNames, $assignedCategories) {
            $hasCondition = false;
            foreach ($officeNames as $officeName) {
                $method = $hasCondition ? 'orWhere' : 'where';
                $assignment->{$method}(function (Builder $officeMatch) use ($officeName) {
                    $officeMatch->whereRaw('LOWER(TRIM(assigned_to)) = ?', [$officeName]);
                    if ($officeName === 'barangay captain') {
                        $officeMatch->orWhereRaw('LOWER(TRIM(assigned_to)) LIKE ?', ['barangay captain of %']);
                    }
                });
                $hasCondition = true;
            }
            foreach ($assignedCategories as $category) {
                $method = $hasCondition ? 'orWhereJsonContains' : 'whereJsonContains';
                $assignment->{$method}('categories', $category);
                $hasCondition = true;
            }
        });
    }

    private function ensureOpenTicket(Concern $concern): void
    {
        if (! in_array($concern->triage_status, ['pending_review', 'in_progress'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Only pending or in-progress concerns can be endorsed.',
            ]);
        }
    }

    private function canManageConcerns(User $user): bool
    {
        return $user->isStaff();
    }

    private function authorizeConcernMutation(Request $request): void
    {
        $user = $request->user();
        if ($user->role === 'sb_member') {
            abort(403, 'SB Members have read-only access to concern triage actions.');
        }

        if (! $this->canManageConcerns($user)) {
            abort(403, 'Only Staff may perform concern triage actions.');
        }
    }

    private function moreThanTwentyWords(): \Closure
    {
        return function ($attribute, $value, $fail) {
            $wordCount = preg_match_all('/[\p{L}\p{N}]+(?:[\'’][\p{L}\p{N}]+)*/u', trim((string) $value));
            if ($wordCount === false || $wordCount <= 20) {
                $fail('Please provide a reason with more than 20 words.');
            }
        };
    }

}
