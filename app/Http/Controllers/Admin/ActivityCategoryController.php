<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ActivityCategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.activities.categories.index', [
            'categories' => ActivityCategory::query()->withCount('activities')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $name = trim($data['name']);
        $category = ActivityCategory::firstOrCreate(
            ['normalized_name' => Str::lower($name)],
            ['name' => $name, 'is_predefined' => false]
        );

        return redirect()->route('admin.activity-categories.index')
            ->with('status', $category->wasRecentlyCreated ? 'Category created.' : 'That category already exists.');
    }

    public function update(Request $request, ActivityCategory $activityCategory): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $name = trim($data['name']);
        $normalized = Str::lower($name);
        $duplicate = ActivityCategory::where('normalized_name', $normalized)->where('id', '!=', $activityCategory->id)->exists();
        if ($duplicate) {
            return back()->withErrors(['name' => 'A category with this name already exists.']);
        }

        DB::transaction(function () use ($activityCategory, $name, $normalized): void {
            $activityCategory->update(['name' => $name, 'normalized_name' => $normalized]);
            $activityCategory->activities()->update(['development_area' => $name]);
        });

        return redirect()->route('admin.activity-categories.index')->with('status', 'Category updated.');
    }

    public function destroy(ActivityCategory $activityCategory): RedirectResponse
    {
        if ($activityCategory->activities()->exists()) {
            return back()->withErrors(['category' => 'Move activities to another category before deleting this one.']);
        }
        if ($activityCategory->is_predefined) {
            return back()->withErrors(['category' => 'Predefined categories cannot be deleted.']);
        }

        $activityCategory->delete();

        return redirect()->route('admin.activity-categories.index')->with('status', 'Category deleted.');
    }
}
