<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\Concern;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserViolation;
use App\Models\Violation;
use App\Services\AuditLogger;
use App\Services\ViolationStrikeManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConcernTriageController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending_review', 'in_progress', 'duplicate', 'rejected', 'resolved'])],
            'barangay_id' => ['nullable', 'integer', Rule::exists('barangays', 'id')],
            'ordinance_id' => ['nullable', 'integer', Rule::exists('ordinances', 'id')],
            'urgency' => ['nullable', Rule::in(['nearing', 'overdue', 'on_track'])],
            'group' => ['nullable', 'boolean'],
        ]);
        $filters = [
            'status' => $filters['status'] ?? '',
            'barangay_id' => $filters['barangay_id'] ?? '',
            'ordinance_id' => $filters['ordinance_id'] ?? '',
            'urgency' => $filters['urgency'] ?? '',
            'group' => (bool) ($filters['group'] ?? false),
        ];

        $query = Concern::query()->with([
            'user',
            'incidentBarangay',
            'matchedOrdinance',
            'matches.ordinance',
            'masterTicket',
        ])
            ->when($filters['status'] !== '', fn ($builder) => $builder->where('triage_status', $filters['status']))
            ->when($filters['barangay_id'] !== '', fn ($builder) => $builder->where('incident_barangay_id', $filters['barangay_id']))
            ->when($filters['ordinance_id'] !== '', function ($builder) use ($filters) {
                $builder->where(fn ($matches) => $matches
                    ->where('matched_ordinance_id', $filters['ordinance_id'])
                    ->orWhereHas('matches', fn ($match) => $match->where('ordinance_id', $filters['ordinance_id'])));
            });

        if ($filters['urgency'] === 'overdue') {
            $query->where('triage_status', 'pending_review')
                ->whereNotNull('eo6_deadline_at')->where('eo6_deadline_at', '<', now());
        } elseif ($filters['urgency'] === 'nearing') {
            $query->where('triage_status', 'pending_review')
                ->whereNotNull('eo6_deadline_at')->whereBetween('eo6_deadline_at', [now(), now()->addHours(24)]);
        } elseif ($filters['urgency'] === 'on_track') {
            $query->where('triage_status', 'pending_review')
                ->where('eo6_deadline_at', '>', now()->addHours(24));
        }

        $concerns = $query
            ->orderByRaw("CASE WHEN triage_status IN ('pending_review', 'in_progress') THEN 0 ELSE 1 END")
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();
        $userIds = $concerns->getCollection()->pluck('user_id')->unique()->values();
        $strikeCounts = $userIds->isEmpty()
            ? collect()
            : Violation::query()
                ->whereIn('user_id', $userIds)
                ->where('status', '!=', 'dismissed')
                ->selectRaw('user_id, COUNT(*) AS active_strikes')
                ->groupBy('user_id')
                ->pluck('active_strikes', 'user_id');
        $concerns->getCollection()->each(function (Concern $concern) use ($strikeCounts) {
            $concern->setAttribute('current_strikes_count', (int) ($strikeCounts[$concern->user_id] ?? 0));
        });

        $groupedConcerns = $filters['group']
            ? $concerns->getCollection()->groupBy(function (Concern $concern) {
                $ordinanceId = $concern->bestOrdinanceId() ?: 'unmatched';

                return ($concern->incident_barangay_id ?: $concern->barangay).'|'.$ordinanceId;
            })
            : null;

        $kpis = [
            'pending' => Concern::where('triage_status', 'pending_review')->count(),
            'nearing' => Concern::where('triage_status', 'pending_review')
                ->whereNotNull('eo6_deadline_at')
                ->whereBetween('eo6_deadline_at', [now(), now()->addHours(24)])
                ->count(),
            'active' => Concern::where('triage_status', 'in_progress')->count(),
            'duplicate_clusters' => Concern::where('triage_status', 'duplicate')
                ->whereNotNull('master_ticket_id')
                ->distinct()
                ->count('master_ticket_id'),
        ];
        $possibleMasters = Concern::query()
            ->with('matches')
            ->whereIn('triage_status', ['pending_review', 'in_progress'])
            ->whereNull('master_ticket_id')
            ->where('submitted_at', '>=', now()->subHours(24))
            ->orderBy('submitted_at')
            ->limit(100)
            ->get(['id', 'reference', 'title', 'barangay', 'incident_barangay_id', 'categories', 'matched_ordinance_id']);

        return view('admin.concerns.triage', [
            'concerns' => $concerns,
            'groupedConcerns' => $groupedConcerns,
            'filters' => $filters,
            'kpis' => $kpis,
            'possibleMasters' => $possibleMasters,
            'barangays' => Barangay::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'ordinances' => \App\Models\Ordinance::matchingEligible()->orderBy('number')->get(['id', 'number', 'title']),
            'slaHoursThreshold' => 24,
        ]);
    }

    public function photo(Concern $concern)
    {
        abort_unless($concern->photo_path && Storage::disk('local')->exists($concern->photo_path), 404);

        return response()->file(Storage::disk('local')->path($concern->photo_path), [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function endorse(Request $request, Concern $concern)
    {
        $data = $request->validate([
            'sla_tier_days' => ['required', 'integer', Rule::in([3, 7, 20])],
            'assigned_to' => ['required', 'string', 'max:160', Rule::in($this->availableOffices($concern))],
            'matched_ordinance_id' => ['nullable', 'integer', Rule::exists('ordinances', 'id')->where('status', 'Active')],
        ]);

        DB::transaction(function () use ($request, $concern, $data) {
            $ticket = Concern::whereKey($concern->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpenTicket($ticket);
            $ticket->loadMissing(['matchedOrdinance', 'matches.ordinance']);
            $submittedAt = $ticket->submitted_at ?: now();
            $tierDays = (int) $data['sla_tier_days'];
            $bestActiveMatch = $ticket->matches
                ->filter(fn ($match) => $match->ordinance?->status === 'Active')
                ->sortByDesc('score')
                ->first();
            $ordinanceId = $data['matched_ordinance_id']
                ?? ($ticket->matchedOrdinance?->status === 'Active'
                    ? $ticket->matched_ordinance_id
                    : $bestActiveMatch?->ordinance_id);

            $ticket->forceFill([
                'triage_status' => 'in_progress',
                'decision' => $ordinanceId ? 'confirmed' : $ticket->decision,
                'matched_ordinance_id' => $ordinanceId,
                'matched_at' => $ordinanceId ? ($ticket->matched_at ?: now()) : $ticket->matched_at,
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
                'assigned_to' => $data['assigned_to'],
                'sla_tier_days' => $tierDays,
                // EO No. 6: retain the 72-hour response clock from complete submission.
                'eo6_deadline_at' => $ticket->eo6_deadline_at ?: $submittedAt->copy()->addHours(72),
                // RA 11032: calculate the tiered working-day target from complete submission.
                'ra11032_deadline_at' => $this->addWorkingDays($submittedAt->copy(), $tierDays),
            ])->save();
            $ticket->log('Validated and endorsed to '.$data['assigned_to'].' with a '.$tierDays.' working-day resolution target.', $request->user());
            AuditLogger::activity('Concern endorsed', $ticket->reference.' · '.$data['assigned_to'].' · '.$tierDays.' working days', $request->user());
            $this->notifyCitizen($ticket, 'Concern validated', 'Your concern '.$ticket->reference.' was validated and referred to '.$data['assigned_to'].'.');
        });

        return back()->with('status', 'Concern validated and endorsed with its resolution target.');
    }

    public function markDuplicate(Request $request, Concern $concern)
    {
        $data = $request->validate([
            'master_ticket_id' => ['required', 'integer', Rule::exists('concerns', 'id')],
        ]);
        if ((int) $data['master_ticket_id'] === (int) $concern->id) {
            throw ValidationException::withMessages(['master_ticket_id' => 'A ticket cannot be its own master.']);
        }

        DB::transaction(function () use ($request, $concern, $data) {
            $ticket = Concern::whereKey($concern->id)->lockForUpdate()->firstOrFail();
            $master = Concern::whereKey($data['master_ticket_id'])->lockForUpdate()->firstOrFail();
            $this->ensureOpenTicket($ticket);
            if (! $this->canMergeInto($ticket, $master, true)) {
                throw ValidationException::withMessages([
                    'master_ticket_id' => 'Choose an active ticket from the same incident barangay with a matching category or ordinance, submitted within the last 24 hours.',
                ]);
            }

            $ticket->forceFill([
                'triage_status' => 'duplicate',
                'master_ticket_id' => $master->id,
                'canonical_concern_id' => $master->id,
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
            ])->save();
            // 8888/QC iReport duplicate handling links reports without penalizing the citizen.
            $master->increment('reports_count');
            $ticket->log('Linked as a duplicate of master ticket '.$master->reference.'. No citizen strike was recorded.', $request->user());
            $master->log('Duplicate ticket '.$ticket->reference.' was linked to this master report.', $request->user());
            AuditLogger::activity('Concern linked as duplicate', $ticket->reference.' → '.$master->reference, $request->user());
            $this->notifyCitizen($ticket, 'Report linked to an existing ticket', 'Your report '.$ticket->reference.' was linked to master ticket '.$master->reference.'. No strike was recorded.');
        });

        return back()->with('status', 'Concern linked to its master ticket. No strike was recorded.');
    }

    public function reject(Request $request, Concern $concern, ViolationStrikeManager $strikeManager)
    {
        $data = $request->validate([
            'remarks' => ['required', 'string', 'min:20', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $concern, $data, $strikeManager) {
            $ticket = Concern::whereKey($concern->id)->lockForUpdate()->firstOrFail();
            $this->rejectTicket($ticket, $request->user(), trim($data['remarks']), $strikeManager, true);
        });

        return back()->with('status', 'Concern rejected. The decision and applicable strike were recorded.');
    }

    public function resolve(Request $request, Concern $concern)
    {
        $data = $request->validate([
            'resolution_note' => ['required', 'string', 'min:20', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $concern, $data) {
            $ticket = Concern::whereKey($concern->id)->lockForUpdate()->firstOrFail();
            if ($ticket->triage_status !== 'in_progress') {
                throw ValidationException::withMessages(['ticket' => 'Only in-progress tickets can be marked resolved.']);
            }
            $ticket->forceFill([
                'triage_status' => 'resolved',
                'resolved_at' => now(),
                'reviewed_by' => $request->user()->id,
            ])->save();
            $ticket->log('Marked resolved. Outcome: '.trim($data['resolution_note']), $request->user());
            AuditLogger::activity('Concern resolved', $ticket->reference.' · '.trim($data['resolution_note']), $request->user());
            $this->notifyCitizen($ticket, 'Concern resolved', 'Concern '.$ticket->reference.' was marked resolved. Outcome: '.trim($data['resolution_note']));
        });

        return back()->with('status', 'Concern marked resolved.');
    }

    public function bulkMerge(Request $request)
    {
        $data = $request->validate([
            'ticket_ids' => ['required', 'array', 'min:2', 'max:100'],
            'ticket_ids.*' => ['required', 'integer', 'distinct', Rule::exists('concerns', 'id')],
            'master_ticket_id' => ['required', 'integer', Rule::in($request->input('ticket_ids', []))],
        ]);

        DB::transaction(function () use ($request, $data) {
            $tickets = Concern::whereIn('id', $data['ticket_ids'])->lockForUpdate()->get()->keyBy('id');
            if ($tickets->count() !== count($data['ticket_ids'])) {
                throw ValidationException::withMessages(['ticket_ids' => 'One or more selected tickets are no longer available.']);
            }
            $master = $tickets->get((int) $data['master_ticket_id']);
            if (! $master || ! $this->isOpenMaster($master)) {
                throw ValidationException::withMessages(['master_ticket_id' => 'Choose an active selected ticket as the master.']);
            }

            $duplicates = $tickets->except($master->id);
            foreach ($duplicates as $ticket) {
                if (! $this->canMergeInto($ticket, $master, false)) {
                    throw ValidationException::withMessages([
                        'ticket_ids' => 'Every selected ticket must share the master ticket’s incident barangay and a category or ordinance match.',
                    ]);
                }
            }

            foreach ($duplicates as $ticket) {
                $this->markDuplicateTicket($ticket, $master, $request->user());
            }
            $master->increment('reports_count', $duplicates->count());
            AuditLogger::activity('Concern batch merged', $duplicates->count().' tickets linked to '.$master->reference, $request->user());
        });

        return back()->with('status', 'Selected tickets were merged into the chosen master report.');
    }

    public function bulkReject(Request $request, ViolationStrikeManager $strikeManager)
    {
        $data = $request->validate([
            'ticket_ids' => ['required', 'array', 'min:1', 'max:100'],
            'ticket_ids.*' => ['required', 'integer', 'distinct', Rule::exists('concerns', 'id')],
            'remarks' => ['required', 'string', 'min:20', 'max:2000'],
        ]);
        $remarks = trim($data['remarks']);

        DB::transaction(function () use ($request, $data, $remarks, $strikeManager) {
            $tickets = Concern::whereIn('id', $data['ticket_ids'])->orderBy('id')->lockForUpdate()->get();
            if ($tickets->count() !== count($data['ticket_ids'])) {
                throw ValidationException::withMessages(['ticket_ids' => 'One or more selected tickets are no longer available.']);
            }
            $struckUsers = [];
            foreach ($tickets as $ticket) {
                $ticket->refresh();
                $userId = (int) $ticket->user_id;
                $recordStrike = ! isset($struckUsers[$userId]);
                $this->rejectTicket($ticket, $request->user(), $remarks, $strikeManager, $recordStrike);
                $struckUsers[$userId] = true;
            }
            AuditLogger::activity('Concern batch rejected as nuisance', count($data['ticket_ids']).' tickets; one strike per citizen in this batch', $request->user());
        });

        return back()->with('status', 'Selected tickets were rejected. A maximum of one strike per citizen was recorded for this batch.');
    }

    private function rejectTicket(
        Concern $ticket,
        User $actor,
        string $remarks,
        ViolationStrikeManager $strikeManager,
        bool $recordStrike
    ): void {
        $this->ensureOpenTicket($ticket);
        $user = User::whereKey($ticket->user_id)->lockForUpdate()->firstOrFail();
        $ticket->forceFill([
            'triage_status' => 'rejected',
            'decision' => 'rejected',
            'reviewed_at' => now(),
            'reviewed_by' => $actor->id,
            'rejection_reason' => 'Nuisance / spam: '.$remarks,
        ])->save();
        $ticket->log('Rejected as nuisance/spam. Reason: '.$remarks, $actor);
        $strikeRecorded = false;
        $strike = null;

        if ($recordStrike && ! Violation::where('concern_id', $ticket->id)->where('category', 'user_violation')->exists()) {
            $violation = UserViolation::create([
                'user_id' => $user->id,
                'concern_id' => $ticket->id,
                'recorded_by' => $actor->id,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
                'barangay' => $ticket->barangay,
                'category' => 'user_violation',
                'reason' => 'troll_spam',
                'reasons' => ['troll_spam'],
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
            $ticket->forceFill(['strikes_count' => $strike])->save();
            $ticket->log('One active strike recorded. Current strike count: '.$strike.'/3.', $actor);
            AuditLogger::activity('User nuisance strike recorded', $violation->reference.' · '.$strike.'/3 active strikes', $actor);
            $strikeRecorded = true;
        }

        AuditLogger::activity('Concern rejected as nuisance', $ticket->reference.' · '.$remarks, $actor);
        $this->notifyCitizen(
            $ticket,
            $strike === 3 ? 'Account suspended' : 'Concern rejected',
            $strike === 3
                ? 'Your account reached three active strikes and is suspended. Contact Municipal Hall to request a review.'
                : 'Concern '.$ticket->reference.' was rejected as nuisance/spam. Reason: '.$remarks
                    .($strikeRecorded ? ' An active strike was recorded ('.$strike.'/3).' : ' No additional strike was recorded for this ticket.')
        );
    }

    private function markDuplicateTicket(Concern $ticket, Concern $master, User $actor): void
    {
        $this->ensureOpenTicket($ticket);
        $ticket->forceFill([
            'triage_status' => 'duplicate',
            'master_ticket_id' => $master->id,
            'canonical_concern_id' => $master->id,
            'reviewed_at' => now(),
            'reviewed_by' => $actor->id,
        ])->save();
        $ticket->log('Linked as a duplicate of master ticket '.$master->reference.'. No citizen strike was recorded.', $actor);
        $this->notifyCitizen($ticket, 'Report linked to an existing ticket', 'Your report '.$ticket->reference.' was linked to master ticket '.$master->reference.'. No strike was recorded.');
    }

    private function canMergeInto(Concern $ticket, Concern $master, bool $within24Hours): bool
    {
        if (
            ! in_array($ticket->triage_status, ['pending_review', 'in_progress'], true)
            || ! $this->isOpenMaster($master)
            || $ticket->id === $master->id
        ) {
            return false;
        }
        $sameBarangay = $ticket->incident_barangay_id && $master->incident_barangay_id
            ? (int) $ticket->incident_barangay_id === (int) $master->incident_barangay_id
            : $ticket->barangay === $master->barangay;
        if (! $sameBarangay) {
            return false;
        }
        if ($within24Hours && (
            $ticket->submitted_at?->lt(now()->subHours(24))
            || $master->submitted_at?->lt(now()->subHours(24))
        )) {
            return false;
        }
        $sameCategory = collect($ticket->categories ?: [])
            ->intersect($master->categories ?: [])
            ->isNotEmpty();
        $sameOrdinance = $ticket->bestOrdinanceId() !== null
            && $ticket->bestOrdinanceId() === $master->bestOrdinanceId();

        return $sameCategory || $sameOrdinance;
    }

    private function isOpenMaster(Concern $concern): bool
    {
        return in_array($concern->triage_status, ['pending_review', 'in_progress'], true)
            && $concern->master_ticket_id === null;
    }

    private function ensureOpenTicket(Concern $concern): void
    {
        if (! in_array($concern->triage_status, ['pending_review', 'in_progress'], true)) {
            throw ValidationException::withMessages(['ticket' => 'Only pending or in-progress tickets can be triaged.']);
        }
    }

    private function availableOffices(Concern $concern): array
    {
        return collect($concern->primaryReviewers())
            ->merge([
                'Municipal Engineering Office',
                'Municipal Health Office',
                'Municipal Disaster Risk Reduction and Management Office',
                'Barangay Captain of '.$concern->barangay,
            ])
            ->unique()
            ->values()
            ->all();
    }

    private function addWorkingDays(Carbon $date, int $days): Carbon
    {
        $holidays = config('concern_sla.philippine_holidays', []);
        $added = 0;
        while ($added < $days) {
            $date->addDay();
            if (! $date->isWeekend() && ! in_array($date->toDateString(), $holidays, true)) {
                $added++;
            }
        }

        return $date;
    }

    private function notifyCitizen(Concern $concern, string $title, string $message): void
    {
        Notification::create([
            'user_id' => $concern->user_id,
            'title' => $title,
            'message' => $message,
            'type' => 'concern',
            'link' => route('concerns.status', ['ref' => $concern->reference]),
        ]);
    }
}
