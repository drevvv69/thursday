<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        return redirect()->route('admin.dashboard');
    }

    public function updateRecurringThreshold(Request $request)
    {
        $data = $request->validate([
            'recurring_min_months' => ['required', 'integer', 'min:2', 'max:6'],
            'recurring_min_reports_per_month' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        $previousMonths = (int) AppSetting::valueFor(
            'recurring_min_months',
            (string) config('staff.recurring_min_months', 2)
        );
        $previousReports = (int) AppSetting::valueFor(
            'recurring_min_reports_per_month',
            (string) config('staff.recurring_min_reports_per_month', 1)
        );
        $updatedMonths = (int) $data['recurring_min_months'];
        $updatedReports = isset($data['recurring_min_reports_per_month'])
            ? (int) $data['recurring_min_reports_per_month']
            : $previousReports;

        AppSetting::updateOrCreate(['key' => 'recurring_min_months'], ['value' => (string) $updatedMonths]);
        AppSetting::updateOrCreate(['key' => 'recurring_min_reports_per_month'], ['value' => (string) $updatedReports]);

        AuditLogger::security(
            'Updated recurring issue settings',
            "Distinct months: {$previousMonths} to {$updatedMonths}; reports per month: {$previousReports} to {$updatedReports}"
        );

        return redirect()->route('admin.dashboard')
            ->with('status', 'Recurring issue settings updated.');
    }
}
