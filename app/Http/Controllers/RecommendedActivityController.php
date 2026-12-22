<?php

namespace App\Http\Controllers;

use App\Models\ActivityEnrollment;
use App\Models\ActivityRecommendation;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecommendedActivityController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $children = $user->children()->orderBy('name')->get();
        $selectedChild = $children->firstWhere('id', $request->integer('child_id')) ?? $children->first();

        return view('dashboard.recommendations', [
            'children' => $children,
            'selectedChild' => $selectedChild,
            'recommendations' => ActivityRecommendation::with(['activity', 'doctorProfile.user'])
                ->where('patient_user_id', $user->id)
                ->whereHas('activity', fn ($activities) => $activities->published())
                ->latest()->get(),
            'enrollments' => $selectedChild
                ? ActivityEnrollment::where('user_id', $user->id)->where('child_id', $selectedChild->id)->get()->keyBy('activity_id')
                : collect(),
        ]);
    }
}
