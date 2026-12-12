<?php

namespace Database\Seeders;

use App\Models\Ordinance;
use App\Models\ConcernCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Imports local ordinance PDFs as pending-effectivity records until their metadata is verified. */
class FolderOrdinanceSeeder extends Seeder
{
    // The 7876 source file is attached to the non-Victoria ordinance record.
    private const EXCLUDED_SOURCE_NUMBERS = ['7528', '7535', '7542', '7870', '7876'];

    public function run(): void
    {
        $directory = base_path('Ordinances');
        $knownTitles = [
            'DIGITAL-INFORMATION-ORDINANCE.pdf' => 'Digital Information Ordinance',
        ];

        if (! File::isDirectory($directory)) {
            throw new RuntimeException("Ordinance PDF folder is missing: {$directory}");
        }

        $files = collect(File::files($directory))
            ->filter(fn ($file) => strtolower($file->getExtension()) === 'pdf')
            ->sortBy(fn ($file) => strtolower($file->getFilename()))
            ->values();

        if ($files->isEmpty()) {
            throw new RuntimeException("No PDF files found in the ordinance folder: {$directory}");
        }

        foreach ($files as $file) {
            $filename = $file->getFilename();
            $stem = pathinfo($filename, PATHINFO_FILENAME);
            $numberSuffix = preg_replace('/^ordinance[\s_.-]*no\.?[\s_.-]*/i', '', $stem);
            $numberSuffix = trim($numberSuffix, " \t\n\r\0\x0B._-");

            if ($numberSuffix === '') {
                throw new RuntimeException("Unable to derive an ordinance number from filename: {$filename}");
            }
            if (in_array($numberSuffix, self::EXCLUDED_SOURCE_NUMBERS, true)) {
                $this->command?->warn("Skipped non-Victoria sample ordinance: {$filename}");
                continue;
            }

            $sourcePath = $file->getRealPath();
            if ($sourcePath === false) {
                throw new RuntimeException("Unable to resolve ordinance PDF path: {$filename}");
            }

            $filePath = 'ordinance-files/'.$filename;
            if (! Storage::disk('local')->put($filePath, File::get($sourcePath))) {
                throw new RuntimeException("Unable to copy ordinance PDF into local storage: {$filePath}");
            }

            $candidateNumber = 'Ordinance No. '.$numberSuffix;
            $number = strlen($candidateNumber) <= 40 ? $candidateNumber : null;
            $ordinance = Ordinance::query()
                ->where('file_path', $filePath)
                ->first();

            if (! $ordinance && $number !== null) {
                $ordinance = Ordinance::firstOrNew(['number' => $number]);
            }

            $ordinance ??= new Ordinance();
            $ordinance->number = $number;

            if (! $ordinance->exists) {
                $ordinance->fill([
                    'title' => Ordinance::cleanTitle($knownTitles[$filename] ?? ($number ?? $stem).' (Metadata Pending)'),
                    'category' => 'other',
                    'status' => 'Pending effectivity',
                    'version' => 'v1',
                    'enacted_on' => null,
                    'keywords' => [],
                    'summary' => 'Imported from the project Ordinances folder. Verify the official title, category, and keywords before activating this record for recommendations.',
                    'sections' => [],
                ]);
            } elseif (isset($knownTitles[$filename]) && $ordinance->title === $number.' (Metadata Pending)') {
                $ordinance->title = Ordinance::cleanTitle($knownTitles[$filename]);
            }

            $ordinance->file_path = $filePath;
            $ordinance->file_name = $filename;
            $ordinance->category_id = ConcernCategory::query()->where('key', $ordinance->category)->value('id');
            $ordinance->save();
        }
    }
}
