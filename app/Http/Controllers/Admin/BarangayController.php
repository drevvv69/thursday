<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\Concern;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\SimpleReportPdf;
use App\Support\SimpleSpreadsheetXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BarangayController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');
        $barangays = $this->filteredBarangays($request)->paginate(10)->withQueryString();
        $barangayStats = Barangay::query()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive')
            ->first();

        return view('admin.barangays', compact('barangays','q','status','barangayStats'));
    }

    public function exportCsv(Request $request)
    {
        $barangays = $this->filteredBarangays($request)->get();
        AuditLogger::security('Barangays CSV exported', $barangays->count().' records');

        return response()->streamDownload(function () use ($barangays) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Name', 'Latitude', 'Longitude', 'Status'], ',', '"', '');
            foreach ($barangays as $barangay) {
                $values = [
                    $barangay->name,
                    $barangay->latitude,
                    $barangay->longitude,
                    $barangay->is_active ? 'Active' : 'Inactive',
                ];
                fputcsv($output, array_map(fn ($value) => $this->csvSafe((string) $value), $values), ',', '"', '');
            }
            fclose($output);
        }, 'barangays-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportPdf(Request $request)
    {
        $barangays = $this->filteredBarangays($request)->get();
        AuditLogger::security('Barangays PDF exported', $barangays->count().' records');
        $rows = $barangays->map(fn (Barangay $barangay) => [
            $barangay->name,
            (string) $barangay->latitude,
            (string) $barangay->longitude,
            $barangay->is_active ? 'Active' : 'Inactive',
        ])->all();
        $pdf = SimpleReportPdf::render('Barangay register', [
            ['label' => 'Name', 'width' => 220],
            ['label' => 'Latitude', 'width' => 130],
            ['label' => 'Longitude', 'width' => 130],
            ['label' => 'Status', 'width' => 100],
        ], $rows, [
            'Generated: '.now()->format('Y-m-d H:i:s'),
            'Records: '.$barangays->count(),
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="barangays-'.now()->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportExcel(Request $request)
    {
        $barangays = $this->filteredBarangays($request)->get();
        AuditLogger::security('Barangays Excel exported', $barangays->count().' records');
        $rows = $barangays->map(fn (Barangay $barangay) => [
            $barangay->name,
            $barangay->latitude,
            $barangay->longitude,
            $barangay->is_active ? 'Active' : 'Inactive',
        ])->all();

        return response(SimpleSpreadsheetXlsx::render(
            'Barangays',
            ['Name', 'Latitude', 'Longitude', 'Status'],
            $rows,
        ), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="barangays-'.now()->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function filteredBarangays(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');

        return Barangay::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.$q.'%'))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name');
    }

    private function csvSafe(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/', $value) ? "'".$value : $value;
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required','string','max:60','unique:barangays,name'],
            'latitude' => ['required','numeric','between:13.00,13.35'],
            'longitude' => ['required','numeric','between:121.10,121.45'],
        ], [
            'latitude.between' => 'Latitude must be between 13.00 and 13.35 for Victoria, Oriental Mindoro.',
            'longitude.between' => 'Longitude must be between 121.10 and 121.45 for Victoria, Oriental Mindoro.',
        ]);
        $barangay = Barangay::create($data);
        AuditLogger::security('Barangay added',$barangay->name);

        return back()->with('status','Barangay added.');
    }

    public function update(Request $request, Barangay $barangay)
    {
        $data = $request->validate([
            'name' => ['required','string','max:60','unique:barangays,name,'.$barangay->id],
            'latitude' => ['required','numeric','between:13.00,13.35'],
            'longitude' => ['required','numeric','between:121.10,121.45'],
        ], [
            'latitude.between' => 'Latitude must be between 13.00 and 13.35 for Victoria, Oriental Mindoro.',
            'longitude.between' => 'Longitude must be between 121.10 and 121.45 for Victoria, Oriental Mindoro.',
        ]);
        $barangay->update($data);
        AuditLogger::security('Barangay edited',$barangay->name);

        return back()->with('status','Barangay updated.');
    }

    public function toggle(Barangay $barangay)
    {
        $activeUserCount = DB::transaction(function () use ($barangay) {
            $lockedBarangay = Barangay::query()->whereKey($barangay->id)->lockForUpdate()->firstOrFail();
            if ($lockedBarangay->is_active) {
                $activeUsers = User::query()
                    ->where('barangay_id', $lockedBarangay->id)
                    ->where('status', User::STATUS_ACTIVE)
                    ->where('is_active', true)
                    ->count();
                if ($activeUsers > 0) {
                    return $activeUsers;
                }
            }
            $lockedBarangay->update(['is_active' => ! $lockedBarangay->is_active]);
            $barangay->setAttribute('is_active', $lockedBarangay->is_active);

            return 0;
        });
        if ($activeUserCount > 0) {
            return back()->withErrors([
                'barangays' => "This barangay cannot be deactivated while {$activeUserCount} active user(s) are registered. Move or deactivate those accounts first.",
            ]);
        }
        AuditLogger::security($barangay->is_active?'Barangay reactivated':'Barangay deactivated',$barangay->name);

        return back()->with('status','Barangay status updated.');
    }

    public function destroy(Barangay $barangay)
    {
        if (Concern::where('barangay',$barangay->name)->exists()) {
            return back()->withErrors(['barangays'=>'A barangay with concern history cannot be permanently deleted.']);
        }
        if (User::withTrashed()->where('barangay_id', $barangay->id)->exists()) {
            return back()->withErrors(['barangays'=>'A barangay assigned to one or more accounts cannot be permanently deleted.']);
        }
        $name = $barangay->name;
        $barangay->delete();
        AuditLogger::security('Barangay deleted',$name);

        return back()->with('status','Barangay permanently deleted.');
    }
}
