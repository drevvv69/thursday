<?php

namespace App\Console\Commands;

use App\Models\Concern;
use App\Models\Ordinance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CleanupPlaceholderDemoData extends Command
{
    protected $signature = 'demo:cleanup-placeholder-data
        {--apply : Delete the exact placeholder concerns and known non-Victoria sample ordinances}
        {--force : Allow cleanup in production}';

    protected $description = 'Preview or remove known placeholder demo data';

    public function handle(): int
    {
        if ($this->option('apply') && app()->environment('production') && ! $this->option('force')) {
            $this->error('Production cleanup requires the --force option.');

            return self::FAILURE;
        }

        $placeholderText = ['ghghgh', 'as as as', 'da da da'];
        $concerns = Concern::query()
            ->where(function ($query) use ($placeholderText) {
                foreach (['title', 'description', 'location'] as $column) {
                    foreach ($placeholderText as $text) {
                        $query->orWhereRaw('LOWER(TRIM('.$column.')) = ?', [$text]);
                    }
                }
            })
            ->get(['id', 'reference', 'photo_path']);
        $sampleOrdinanceNumbers = collect([7528, 7535, 7542])
            ->flatMap(fn ($number) => [(string) $number, 'Ordinance No. '.$number])
            ->all();
        $ordinances = Ordinance::query()
            ->whereIn('number', $sampleOrdinanceNumbers)
            ->get(['id', 'number']);

        $rows = $concerns
            ->map(fn (Concern $concern) => ['Placeholder concern', $concern->reference])
            ->concat($ordinances->map(fn (Ordinance $ordinance) => ['Non-Victoria sample ordinance', $ordinance->number]))
            ->all();

        if ($rows === []) {
            $this->info('No matching placeholder demo data was found.');

            return self::SUCCESS;
        }

        $this->table(['Record type', 'Reference / number'], $rows);
        if (! $this->option('apply')) {
            $this->comment('Dry run only. Re-run with --apply to delete these exact records.');

            return self::SUCCESS;
        }

        $photoPaths = $concerns->pluck('photo_path')->filter()->unique()->values();
        DB::transaction(function () use ($concerns, $ordinances) {
            if ($concerns->isNotEmpty()) {
                Concern::whereKey($concerns->modelKeys())->delete();
            }
            if ($ordinances->isNotEmpty()) {
                Ordinance::whereKey($ordinances->modelKeys())->delete();
            }
        });

        foreach ($photoPaths as $path) {
            if (! Concern::where('photo_path', $path)->exists()) {
                if (Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
                    $this->warn("Could not remove the orphaned sample photo: {$path}");
                }
            }
        }

        $this->info('Removed '.$concerns->count().' placeholder concern(s) and '.$ordinances->count().' sample ordinance(s).');

        return self::SUCCESS;
    }
}
