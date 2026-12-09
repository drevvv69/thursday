<?php

namespace App\Http\Controllers;

use App\Models\Concern;
use App\Models\Ordinance;
use Illuminate\Http\Request;

class GuestPortalController extends Controller
{
    public function overview()
    {
        if (auth()->check()) {
            return redirect()->route(auth()->user()->homeRoute());
        }

        return view('guest.overview', $this->overviewData());
    }

    public function trackConcern(Request $request)
    {
        if ($request->user()) {
            return redirect()->route($request->user()->homeRoute());
        }

        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
        ]);
        $reference = strtoupper(trim($validated['reference']));
        $trackedConcern = Concern::query()
            ->with(['matchedOrdinance' => fn ($query) => $query->visibleToCitizens()->select(['id', 'number', 'title', 'category', 'status'])])
            ->where('reference', $reference)
            ->first([
                'id', 'reference', 'categories', 'barangay', 'decision', 'matched_ordinance_id',
                'submitted_at', 'analyzed_at', 'matched_at', 'reviewed_at', 'resolved_at',
            ]);

        return view('guest.track', [
            'trackedConcern' => $trackedConcern,
            'trackingAttempted' => true,
            'trackingReference' => $reference,
        ]);
    }

    private function overviewData(): array
    {
        $concerns = Concern::query()->whereNull('canonical_concern_id');
        $stats = [
            'public_concerns' => (clone $concerns)->count(),
            'ordinances' => Ordinance::visibleToCitizens()->count(),
        ];
        return compact('stats');
    }

    public function track(Request $request)
    {
        if ($request->user()) {
            return redirect()->route($request->user()->homeRoute());
        }

        return view('guest.track', [
            'trackedConcern' => null,
            'trackingAttempted' => false,
            'trackingReference' => '',
        ]);
    }
}
