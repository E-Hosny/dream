<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Family;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FamilyController extends Controller
{
    public function index(Request $request)
    {
        $families = Family::query()
            ->select('families.*')
            ->selectSub($this->familyCoursesCountSubquery(), 'courses_count')
            ->withCount('students')
            ->when($request->search, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('notification_email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Admin/Families/Index', [
            'families' => $families,
            'filters' => $request->only(['search']),
        ]);
    }

    public function create()
    {
        return redirect()->route('admin.families.index');
    }

    public function store(Request $request)
    {
        $validated = $this->validateFamily($request);

        Family::create($validated);

        return redirect()->route('admin.families.index')->with('success', 'تم إنشاء العائلة بنجاح');
    }

    public function show(Family $family)
    {
        $family->loadCount('students');
        $family->courses_count = $this->countFamilyCourses($family);

        $students = $family->students()
            ->withCount('enrolledCourses')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'grade_level', 'created_at']);

        return Inertia::render('Admin/Families/Show', [
            'family' => $family,
            'students' => $students,
        ]);
    }

    public function edit(Family $family)
    {
        return Inertia::render('Admin/Families/Edit', [
            'family' => $family,
        ]);
    }

    public function update(Request $request, Family $family)
    {
        $family->update($this->validateFamily($request));

        return redirect()->route('admin.families.index')->with('success', 'تم تحديث العائلة بنجاح');
    }

    public function destroy(Family $family)
    {
        $family->delete();

        return redirect()->route('admin.families.index')->with('success', 'تم حذف العائلة بنجاح');
    }

    private function validateFamily(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'notification_email' => ['nullable', 'string', 'email', 'max:255'],
        ]);

        $validated['name'] = trim($validated['name']);
        $validated['phone'] = trim($validated['phone']);
        $email = trim((string) ($validated['notification_email'] ?? ''));
        $validated['notification_email'] = $email !== '' ? $email : null;

        return $validated;
    }

    private function familyCoursesCountSubquery()
    {
        return function ($query) {
            $query->from('course_enrollments')
                ->join('users', 'users.id', '=', 'course_enrollments.student_id')
                ->whereColumn('users.family_id', 'families.id')
                ->whereIn('course_enrollments.status', ['enrolled', 'active', 'completed'])
                ->selectRaw('count(distinct course_enrollments.course_id)');
        };
    }

    private function countFamilyCourses(Family $family): int
    {
        return (int) $family->students()
            ->join('course_enrollments', 'course_enrollments.student_id', '=', 'users.id')
            ->whereIn('course_enrollments.status', ['enrolled', 'active', 'completed'])
            ->distinct()
            ->count('course_enrollments.course_id');
    }
}
