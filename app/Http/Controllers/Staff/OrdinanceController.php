<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Ordinance;
use App\Models\ConcernCategory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OrdinanceMatcher;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** The ordinance register: list, add a new ordinance, and view one. */
class OrdinanceController extends Controller
{
    /** The register with search (number or title), category and status filters. */
    public function index(Request $request)
    {
        if ($request->boolean('create')) {
            $this->authorizeStaff($request);
        }

        $q        = trim((string) $request->query('q', ''));
        $category = $request->query('category');
        $status   = $request->query('status');
        $fiscalYear = $request->query('fiscal_year');
        $fiscalYear = is_scalar($fiscalYear) ? (string) $fiscalYear : '';
        $publisher = $request->query('published_by');
        $publisher = is_scalar($publisher) ? (string) $publisher : '';
        $categories = config('concerns.categories');
        $fiscalYears = Ordinance::whereNotNull('enacted_on')->orderByDesc('enacted_on')->pluck('enacted_on')
            ->map(fn ($date) => (int) substr((string) $date, 0, 4))->unique()->values();
        $sbMembers = $this->sbMembers();
        $publishers = User::withTrashed()->where('role', 'sb_member')->orderBy('name')->pluck('name')
            ->merge(Ordinance::query()->whereNotNull('published_by')->whereDoesntHave('authors')->distinct()->pluck('published_by'))
            ->filter()->unique()->sort()->values();

        $ordinances = Ordinance::query()
            ->with('categoryRecord')
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $w->where(fn ($x) => $x->where('number', 'like', $like)->orWhere('title', 'like', $like));
            })
            ->when(in_array($fiscalYear, $fiscalYears->map(fn ($year) => (string) $year)->all(), true), fn ($w) => $w->whereYear('enacted_on', $fiscalYear))
            ->when($publisher !== '' && $publishers->contains($publisher), fn ($w) => $w->where(function ($query) use ($publisher) {
                $query->whereHas('authors', fn ($authors) => $authors->withTrashed()->where('users.name', $publisher))
                    ->orWhere('published_by', $publisher);
            }))
            ->when($category && isset($categories[$category]) && ($categories[$category]['selectable'] ?? true), fn ($w) => $w->where('category', $category))
            ->when($status && in_array($status, Ordinance::STATUSES, true), fn ($w) => $w->where('status', $status))
            ->orderBy('number')->paginate(10)->withQueryString();

        return view('staff.ordinances.index', [
            'ordinances' => $ordinances,
            'fiscalYears' => $fiscalYears,
            'publishers' => $publishers,
            'sbMembers'  => $sbMembers,
            'filters'    => ['q' => $q, 'fiscal_year' => $fiscalYear, 'published_by' => $publisher, 'category' => $category, 'status' => $status],
        ]);
    }

    /** Open the existing creation modal for staff. */
    public function create(Request $request)
    {
        $this->authorizeStaff($request);

        return redirect()->route('staff.ordinances.index', ['create' => 1]);
    }

    /** Save a new ordinance as Active with classified keywords. */
    public function store(Request $request)
    {
        $this->authorizeStaff($request);

        $data = $request->validate([
            'number'       => ['required', 'string', 'max:40', 'unique:ordinances,number'],
            'title'        => ['required', 'string', 'max:300'],
            'enacted_on'   => ['nullable', 'date'],
            'published_by' => ['required', 'array', 'min:1'],
            'published_by.*' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->where(fn ($query) => $query
                ->where('role', 'sb_member')->whereNull('deleted_at'))],
            'category'     => ['required', Rule::in($this->selectableCategoryKeys())],
            'keywords'     => ['required', 'array', 'min:1', 'max:100'],
            'keywords.*'   => ['required', 'array'],
            'keywords.*.keyword' => $this->keywordValueRules(),
            'keywords.*.word_type' => ['required', Rule::in(array_keys(config('ordinance_matching.word_type_weights')))],
            'file'         => ['required', 'file', 'mimes:pdf,doc,docx', 'max:20480'],
        ], [
            'number.required'       => 'Please fill in the ordinance number.',
            'number.unique'         => 'An ordinance with this number already exists.',
            'title.required'        => 'Please fill in the title.',
            'title.max'             => 'The title must be 300 characters or fewer.',
            'published_by.required' => 'Please select at least one SB member.',
            'published_by.min'      => 'Please select at least one SB member.',
            'published_by.*.exists' => 'Select only SB member accounts.',
            'keywords.required'     => 'Please add at least one keyword.',
            'keywords.*.keyword.required' => 'Enter a keyword or phrase.',
            'keywords.*.word_type.required' => 'Choose a word type for each keyword.',
            'keywords.*.word_type.in' => 'Choose a supported word type.',
            'file.required'         => 'Please upload the ordinance document.',
        ]);

        $title = $this->normalizeTitle($data['title']);

        $authorIds = array_map('intval', $data['published_by']);
        $authors = User::whereIn('id', $authorIds)
            ->where('role', 'sb_member')->orderBy('name')->get(['id', 'name']);

        $keywordEntries = $this->cleanKeywordEntries($data['keywords']);

        [$filePath, $fileName] = $this->storeDocumentFile($request);

        $ordinance = DB::transaction(function () use ($data, $authors, $authorIds, $keywordEntries, $filePath, $fileName, $title) {
            $ordinance = Ordinance::create([
                'number'       => $data['number'],
                'title'        => $title,
                'enacted_on'   => $data['enacted_on'] ?? null,
                'published_by' => $authors->pluck('name')->implode(', '),
                'category'     => $data['category'],
                'category_id'  => ConcernCategory::query()->where('key', $data['category'])->value('id'),
                'status'       => 'Active',
                'keywords'     => array_column($keywordEntries, 'keyword'),
                'sections'     => [['n' => 1, 'title' => 'Main provisions', 'text' => 'No text added yet.']],
                'file_path'    => $filePath,
                'file_name'    => $fileName,
            ]);
            $ordinance->authors()->sync($authorIds);
            $ordinance->keywordEntries()->createMany($keywordEntries);

            return $ordinance;
        });

        AuditLogger::activity('Ordinance added', $ordinance->number.' · '.$ordinance->title);

        return redirect()->route('staff.ordinances.show', $ordinance)
            ->with('status', 'Ordinance saved as Active. New concerns will now be matched against it.');
    }

    /** One ordinance: its PDF and record details. */
    public function show(Request $request, Ordinance $ordinance)
    {
        if ($request->boolean('edit')) {
            $this->authorizeStaff($request);
        }

        $ordinance->load('keywordEntries');
        $authors = $ordinance->authors()->withTrashed()->orderBy('name')->get(['users.id', 'users.name', 'users.is_active', 'users.deleted_at']);
        $sbMembers = $this->sbMembers()->merge($authors)->unique('id')->sortBy('name')->values();

        return view('staff.ordinances.show', [
            'ordinance'     => $ordinance,
            'sbMembers'     => $sbMembers,
            'authorIds'     => $authors->modelKeys(),
            'fileAvailable' => $ordinance->file_path && Storage::disk('local')->exists($ordinance->file_path),
        ]);
    }

    /** Open the existing edit panel for staff. */
    public function edit(Request $request, Ordinance $ordinance)
    {
        $this->authorizeStaff($request);

        return redirect()->route('staff.ordinances.show', ['ordinance' => $ordinance, 'edit' => 1]);
    }

    /** Update an existing or imported ordinance's metadata, status, keywords, or PDF. */
    public function update(Request $request, Ordinance $ordinance)
    {
        $this->authorizeStaff($request);

        $existingAuthorIds = $ordinance->authors()->withTrashed()->pluck('users.id')->all();
        $authorExists = Rule::exists('users', 'id')->where(function ($query) use ($existingAuthorIds) {
            $query->where('role', 'sb_member')->where(function ($query) use ($existingAuthorIds) {
                $query->whereNull('deleted_at');
                if ($existingAuthorIds) {
                    $query->orWhereIn('id', $existingAuthorIds);
                }
            });
        });

        $data = $request->validate([
            'number'       => ['required', 'string', 'max:40', Rule::unique('ordinances', 'number')->ignore($ordinance->id)],
            'title'        => ['required', 'string', 'max:313'],
            'enacted_on'   => ['nullable', 'date'],
            'published_by' => ['nullable', 'array'],
            'published_by.*' => ['required', 'integer', 'distinct', $authorExists],
            'category'     => ['required', Rule::in($this->editableCategoryKeys($ordinance))],
            'status'       => ['required', Rule::in(Ordinance::STATUSES)],
            'keywords'     => ['nullable', 'array', 'max:100'],
            'keywords.*'   => ['required', 'array'],
            'keywords.*.keyword' => $this->keywordValueRules(),
            'keywords.*.word_type' => ['required', Rule::in(array_keys(config('ordinance_matching.word_type_weights')))],
            'file'         => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:20480'],
        ], [
            'number.required' => 'Please fill in the ordinance number.',
            'number.unique'   => 'An ordinance with this number already exists.',
            'title.required'  => 'Please fill in the title.',
            'title.max'       => 'The title must be 313 characters or fewer, including the standard prefix.',
            'published_by.*.exists' => 'Select only SB member accounts.',
            'keywords.*.keyword.required' => 'Enter a keyword or phrase.',
            'keywords.*.word_type.required' => 'Choose a word type for each keyword.',
            'keywords.*.word_type.in' => 'Choose a supported word type.',
        ]);

        $title = $this->normalizeTitle($data['title']);
        $titleContent = preg_replace('/^AN ORDINANCE\s+/iu', '', $title, 1) ?? $title;
        if (mb_strlen($titleContent) > 300) {
            return back()->withInput()->withErrors(['title' => 'The ordinance title must be 300 characters or fewer, excluding the standard prefix.']);
        }

        $authorIds = array_map('intval', $data['published_by'] ?? []);
        $authors = User::withTrashed()->whereIn('id', $authorIds)
            ->where('role', 'sb_member')->orderBy('name')->get(['id', 'name']);
        $publishedBy = $authors->pluck('name')->implode(', ') ?: null;
        if (! $authorIds && ! $existingAuthorIds) {
            $publishedBy = $ordinance->published_by;
        }
        $keywordEntries = $this->cleanKeywordEntries($data['keywords'] ?? []);

        $filePath = $ordinance->file_path;
        $fileName = $ordinance->file_name;
        if ($request->hasFile('file')) {
            $oldPath = $ordinance->file_path;
            [$filePath, $fileName] = $this->storeDocumentFile($request);
            if ($oldPath && $oldPath !== $filePath && ! Ordinance::where('id', '!=', $ordinance->id)->where('file_path', $oldPath)->exists()) {
                Storage::disk('local')->delete($oldPath);
            }
        }

        DB::transaction(function () use ($ordinance, $data, $title, $publishedBy, $keywordEntries, $filePath, $fileName, $authorIds) {
            $ordinance->update([
                'number'       => $data['number'],
                'title'        => $title,
                'enacted_on'   => $data['enacted_on'] ?? null,
                'published_by' => $publishedBy,
                'category'     => $data['category'],
                'category_id'  => ConcernCategory::query()->where('key', $data['category'])->value('id'),
                'status'       => $data['status'],
                'keywords'     => array_column($keywordEntries, 'keyword'),
                'file_path'    => $filePath,
                'file_name'    => $fileName,
            ]);
            $ordinance->authors()->sync($authorIds);
            $ordinance->keywordEntries()->delete();
            $ordinance->keywordEntries()->createMany($keywordEntries);
        });

        AuditLogger::activity('Ordinance updated', $ordinance->number.' · '.$ordinance->title);

        return redirect()->route('staff.ordinances.show', $ordinance)
            ->with('status', 'Ordinance updated.');
    }

    /** Ordinance deletion is not part of the register workflow. */
    public function destroy(Request $request, Ordinance $ordinance)
    {
        $this->authorizeStaff($request);

        abort(405, 'Ordinance deletion is not supported.');
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()?->isStaff(), 403);
    }

    private function sbMembers()
    {
        return User::where('role', 'sb_member')->orderBy('name')->get(['id', 'name', 'is_active', 'status', 'deleted_at']);
    }

    private function selectableCategoryKeys(): array
    {
        return collect(config('concerns.categories'))
            ->filter(fn ($category) => $category['selectable'] ?? true)
            ->keys()
            ->all();
    }

    private function editableCategoryKeys(Ordinance $ordinance): array
    {
        return collect($this->selectableCategoryKeys())
            ->push($ordinance->category)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function cleanKeywordEntries(array $entries): array
    {
        $cleaned = [];
        $seen = [];

        foreach ($entries as $entry) {
            $keyword = trim(preg_replace('/\s+/u', ' ', (string) ($entry['keyword'] ?? '')) ?? '');
            $wordType = (string) ($entry['word_type'] ?? '');
            $normalized = OrdinanceMatcher::normalizeText($keyword);
            $key = $wordType.'|'.$normalized;

            if ($normalized === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $cleaned[] = ['keyword' => $keyword, 'word_type' => $wordType];
        }

        return $cleaned;
    }

    private function keywordValueRules(): array
    {
        return [
            'required',
            'string',
            'max:255',
            function ($attribute, $value, $fail): void {
                if (OrdinanceMatcher::normalizeText((string) $value) === '') {
                    $fail('A keyword must contain at least one letter or number.');
                }
            },
        ];
    }

    private function normalizeTitle(string $title): string
    {
        $title = trim($title);
        $title = preg_replace('/[\r\n]+/u', ' ', $title) ?? $title;
        $title = preg_replace('/rn(?=\p{Lu}{2,})/u', ' ', $title) ?? $title;
        $title = preg_replace('/\s+/u', ' ', $title) ?? $title;

        if (preg_match('/^(?:AN\s+)?ORDINANCE\b/i', $title)) {
            return preg_replace('/^(?:AN\s+)?ORDINANCE\b/i', 'AN ORDINANCE', $title, 1) ?? $title;
        }

        return 'AN ORDINANCE '.$title;
    }

    private function storeDocumentFile(Request $request): array
    {
        if (! $request->hasFile('file')) {
            return [null, null];
        }

        $file = $request->file('file');

        return [$file->store('ordinance-files', 'local'), $file->getClientOriginalName()];
    }

}
