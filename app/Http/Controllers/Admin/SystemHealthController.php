<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Concern;
use App\Models\User;
use App\Models\Violation;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SystemHealthController extends Controller
{
    public function __invoke(Request $request)
    {
        $lastChecked = now();
        $totalStorage = 0;
        $freeStorage = 0;
        $usedStorage = 0;
        $storagePercent = 0;
        $storageStatus = 'Unavailable';

        try {
            $storagePath = Storage::disk('local')->path('');
            $diskTotal = @disk_total_space($storagePath);
            $diskFree = @disk_free_space($storagePath);

            if (is_numeric($diskTotal) && is_numeric($diskFree) && $diskTotal > 0) {
                $totalStorage = (float) $diskTotal;
                $freeStorage = max(0, (float) $diskFree);
                $usedStorage = max(0, $totalStorage - $freeStorage);
                $storagePercent = min(100, max(0, $usedStorage / $totalStorage * 100));
                $storageStatus = $storagePercent >= 90 ? 'Critical'
                    : ($storagePercent >= 80 ? 'Warning' : 'Healthy');
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        $responseStart = hrtime(true);
        try {
            DB::select('SELECT 1');
            $dbStatus = 'Connected';
        } catch (\Throwable) {
            $dbStatus = 'Disconnected';
        }
        $dbMs = round((hrtime(true) - $responseStart) / 1000000, 1);
        if ($dbStatus === 'Connected' && $dbMs > 200) {
            $dbStatus = 'Slow';
        }

        $totalUsers = null;
        $newUsersThisMonth = null;
        $citizenCount = null;
        $pendingApprovals = null;
        $openViolations = null;
        $resolvedConcerns = null;
        $kpiMetricsAvailable = false;

        $timeRanges = [
            '1d' => 'Last 24 hours',
            '7d' => 'Last 7 days',
            '30d' => 'Last 30 days',
            '1y' => 'Last 1 year',
        ];
        $requestedPeriod = $request->query('period');
        $selectedPeriod = is_string($requestedPeriod) && array_key_exists($requestedPeriod, $timeRanges)
            ? $requestedPeriod
            : null;

        $requestedStatus = $request->query('user_status');
        $selectedUserStatus = is_string($requestedStatus)
            && in_array($requestedStatus, ['active', 'pending', 'inactive'], true)
                ? $requestedStatus
                : null;

        $cutoff = match ($selectedPeriod) {
            '1d' => $lastChecked->copy()->subDay(),
            '7d' => $lastChecked->copy()->subDays(7),
            '30d' => $lastChecked->copy()->subDays(30),
            '1y' => $lastChecked->copy()->subYear(),
            default => null,
        };

        if ($dbStatus !== 'Disconnected') {
            try {
                $userQuery = User::query()
                    ->when($cutoff !== null, fn ($query) => $query->where('created_at', '>=', $cutoff));
                $this->applyAccountStatus($userQuery, $selectedUserStatus);
                $totalUsers = (clone $userQuery)->count();
                $newUsersThisMonth = (clone $userQuery)->whereBetween('created_at', [
                    $lastChecked->copy()->startOfMonth(),
                    $lastChecked,
                ])->count();
                $citizenCount = (clone $userQuery)->where('role', 'citizen')
                    ->where('is_victoria_masterlist', true)
                    ->count();
                $pendingApprovals = User::query()
                    ->where('role', 'citizen')
                    ->where('is_victoria_masterlist', false)
                    ->where('status', User::STATUS_PENDING)
                    ->where('is_active', false)
                    ->count();
                $openViolations = Violation::query()
                    ->where('status', 'open')
                    ->count();

                $concernQuery = Concern::query()
                    ->when($cutoff !== null, fn ($query) => $query->where('submitted_at', '>=', $cutoff));
                $resolvedConcerns = (clone $concernQuery)->whereNotNull('resolved_at')->count();
                $kpiMetricsAvailable = true;
            } catch (QueryException $exception) {
                report($exception);
            }
        }

        $photoUsed = null;
        if ($dbStatus !== 'Disconnected') {
            try {
                $photoUsed = Concern::sum('photo_size');
            } catch (QueryException) {
                $photoUsed = null;
            }
        }

        $logMetrics = $this->readLogMetrics($lastChecked);

        return view('admin.health', [
            'totalStorage' => $totalStorage,
            'usedStorage' => $usedStorage,
            'freeStorage' => $freeStorage,
            'storagePercent' => $storagePercent,
            'storageStatus' => $storageStatus,
            'photoUsed' => $photoUsed,
            'dbStatus' => $dbStatus,
            'dbMs' => $dbMs,
            'lastChecked' => $lastChecked,
            'errors24h' => $logMetrics['errors24h'],
            'errors7d' => $logMetrics['errors7d'],
            'logStatus' => $logMetrics['logStatus'],
            'totalUsers' => $totalUsers,
            'newUsersThisMonth' => $newUsersThisMonth,
            'citizenCount' => $citizenCount,
            'pendingApprovals' => $pendingApprovals,
            'openViolations' => $openViolations,
            'resolvedConcerns' => $resolvedConcerns,
            'kpiMetricsAvailable' => $kpiMetricsAvailable,
            'timeRanges' => $timeRanges,
            'selectedPeriod' => $selectedPeriod,
            'selectedUserStatus' => $selectedUserStatus,
        ]);
    }

    private function applyAccountStatus($query, ?string $status): void
    {
        match ($status) {
            'active' => $query->where(fn ($where) => $where
                ->where('status', 'active')
                ->orWhere(fn ($legacy) => $legacy->whereNull('status')->where('is_active', true))),
            'pending' => $query->where('status', 'pending'),
            'inactive' => $query->where(fn ($where) => $where
                ->whereIn('status', ['inactive', 'deactivated', 'declined'])
                ->orWhere(fn ($legacy) => $legacy->whereNull('status')->where('is_active', false))),
            default => null,
        };
    }

    private function readLogMetrics(Carbon $checkedAt): array
    {
        $errors24h = 0;
        $errors7d = 0;
        $dayAgo = $checkedAt->copy()->subDay();
        $weekAgo = $checkedAt->copy()->subDays(7);
        $failedReads = 0;

        try {
            $logPaths = glob(storage_path('logs/*.log')) ?: [];
            $readablePaths = array_values(array_filter($logPaths, fn ($path) => is_file($path) && is_readable($path)));

            foreach ($readablePaths as $path) {
                try {
                    foreach ($this->readLinesFromEnd($path) as $line) {
                        if (! preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s+[^ ]+\.(EMERGENCY|ALERT|CRITICAL|ERROR):/', $line, $matches)) {
                            continue;
                        }

                        try {
                            $loggedAt = Carbon::createFromFormat('Y-m-d H:i:s', $matches[1], config('app.timezone'));
                        } catch (\InvalidArgumentException) {
                            continue;
                        }
                        if ($loggedAt === false) {
                            continue;
                        }
                        if ($loggedAt->lt($weekAgo)) {
                            break;
                        }
                        if ($loggedAt->gt($checkedAt)) {
                            continue;
                        }

                        $errors7d++;
                        if ($loggedAt->gte($dayAgo)) {
                            $errors24h++;
                        }
                    }
                } catch (\Throwable $exception) {
                    $failedReads++;
                    report($exception);
                }
            }

            if (count($readablePaths) === 0) {
                $logStatus = count($logPaths) > 0 ? 'Unavailable' : 'No log files found';
            } elseif ($failedReads > 0 || count($readablePaths) < count($logPaths)) {
                $logStatus = 'Partial';
            } else {
                $logStatus = 'Available';
            }
        } catch (\Throwable $exception) {
            report($exception);
            $logStatus = 'Unavailable';
        }

        return [
            'errors24h' => $errors24h,
            'errors7d' => $errors7d,
            'logStatus' => $logStatus,
        ];
    }

    private function readLinesFromEnd(string $path): \Generator
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Unable to read an application log file.');
        }

        try {
            $fileStats = fstat($handle);
            if ($fileStats === false) {
                throw new \RuntimeException('Unable to inspect an application log file.');
            }

            $position = $fileStats['size'];
            $buffer = '';
            while ($position > 0) {
                $length = min(8192, $position);
                $position -= $length;
                if (fseek($handle, $position) !== 0) {
                    throw new \RuntimeException('Unable to seek in an application log file.');
                }

                $chunk = fread($handle, $length);
                if ($chunk === false) {
                    throw new \RuntimeException('Unable to read an application log file.');
                }

                $lines = explode("\n", $chunk.$buffer);
                $buffer = array_shift($lines);
                for ($index = count($lines) - 1; $index >= 0; $index--) {
                    yield rtrim($lines[$index], "\r");
                }
            }

            if ($buffer !== '') {
                yield rtrim($buffer, "\r");
            }
        } finally {
            fclose($handle);
        }
    }
}