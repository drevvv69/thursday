<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConcernCategory;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class EnvironmentController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');
        $categories = ConcernCategory::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.$q.'%'))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->get();

        return view('admin.environment', compact('categories', 'q', 'status'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['required', 'string', 'max:32', 'alpha_dash', 'unique:concern_categories,key'],
            'color' => ['nullable', 'string', 'max:20'],
            'keywords_en' => ['nullable', 'string', 'max:500'],
        ]);

        $category = ConcernCategory::create([
            'key' => strtolower($data['key']),
            'name' => $data['name'],
            'color' => ($data['color'] ?? null) ?: '#64748b',
            'keywords_en' => $this->keywords($data['keywords_en'] ?? ''),
            'is_active' => true,
        ]);
        AuditLogger::security('Concern category added', $category->key.' · '.$category->name);

        return back()->with('status', 'Environment category added.');
    }

    public function update(Request $request, ConcernCategory $category)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);
        $category->update(['name' => $data['name']]);
        AuditLogger::security('Concern category updated', $category->key.' · '.$category->name);

        return back()->with('status', 'Environment category name updated.');
    }

    public function toggle(ConcernCategory $category)
    {
        if ($category->key === 'other') {
            return back()->withErrors(['category' => 'The Others category cannot be deactivated.']);
        }

        $category->update(['is_active' => ! $category->is_active]);
        AuditLogger::security(
            $category->is_active ? 'Concern category activated' : 'Concern category deactivated',
            $category->key.' · '.$category->name
        );

        return back()->with('status', 'Environment category status updated.');
    }

    private function keywords(string $text): array
    {
        return collect(preg_split('/[,\n]+/', $text))
            ->map(fn ($value) => mb_strtolower(trim($value)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
