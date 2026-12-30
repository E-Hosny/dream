<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\User;
use App\Models\ZoomAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with('roles')
            ->when($request->search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('notification_email', 'like', "%{$search}%");
            })
            ->when($request->role, function ($query, $role) {
                $query->role($role);
            })
            ->orderBy($request->sort ?? 'created_at', $request->direction ?? 'desc')
            ->paginate(10)
            ->withQueryString();

        $roles = Role::all();

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => $roles,
            'filters' => $request->only(['search', 'role'])
        ]);
    }

    public function create(Request $request)
    {
        $roles = Role::all();
        
        return Inertia::render('Admin/Users/Create', [
            'roles' => $roles,
            'families' => $this->familiesForSelect(),
            'returnTo' => $this->returnContext($request),
        ]);
    }

    public function store(Request $request)
    {
        if (! $request->filled('family_id')) {
            $request->merge(['family_id' => null]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'notification_email' => ['nullable', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', 'exists:roles,name'],
            'phone' => ['nullable', 'string', 'max:30'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'grade_level' => ['nullable', 'string', 'max:255'],
            'family_id' => ['nullable', 'integer', 'exists:families,id'],
        ]);

        $role = strtolower($validated['role']);
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'notification_email' => in_array($role, ['teacher', 'student'], true)
                ? $this->nullableString($validated['notification_email'] ?? null)
                : null,
            'phone' => $this->nullableString($validated['phone'] ?? null),
            'specialty' => $role === 'teacher' ? $this->nullableString($validated['specialty'] ?? null) : null,
            'grade_level' => $role === 'student' ? $this->nullableString($validated['grade_level'] ?? null) : null,
            'family_id' => $role === 'student' ? ($validated['family_id'] ?? null) : null,
            'password' => Hash::make($validated['password']),
        ]);

        $user->assignRole($validated['role']);

        return $this->redirectAfterUserSave($request, 'تم إنشاء المستخدم بنجاح');
    }

    public function show(Request $request, User $user)
    {
        $user->load(['roles', 'teachingCourses', 'enrolledCourses', 'family']);
        
        return Inertia::render('Admin/Users/Show', [
            'user' => $user,
            'returnTo' => $this->returnContext($request),
        ]);
    }

    public function edit(Request $request, User $user)
    {
        $user->load('roles');
        $roles = Role::all();
        
        return Inertia::render('Admin/Users/Edit', [
            'user' => $user,
            'roles' => $roles,
            'families' => $this->familiesForSelect(),
            'returnTo' => $this->returnContext($request),
        ]);
    }

    public function update(Request $request, User $user)
    {
        if (! $request->boolean('change_password') || ! $request->filled('password')) {
            $request->merge([
                'password' => null,
                'password_confirmation' => null,
                'change_password' => false,
            ]);
        }

        if (! $request->filled('family_id')) {
            $request->merge(['family_id' => null]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'notification_email' => ['nullable', 'string', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', 'exists:roles,name'],
            'phone' => ['nullable', 'string', 'max:30'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'grade_level' => ['nullable', 'string', 'max:255'],
            'family_id' => ['nullable', 'integer', 'exists:families,id'],
        ]);

        $role = strtolower($validated['role']);
        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'notification_email' => in_array($role, ['teacher', 'student'], true)
                ? $this->nullableString($validated['notification_email'] ?? null)
                : null,
            'phone' => $this->nullableString($validated['phone'] ?? null),
            'specialty' => $role === 'teacher' ? $this->nullableString($validated['specialty'] ?? null) : null,
            'grade_level' => $role === 'student' ? $this->nullableString($validated['grade_level'] ?? null) : null,
            'family_id' => $role === 'student' ? ($validated['family_id'] ?? null) : null,
        ];

        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);
        $user->syncRoles([$validated['role']]);

        return $this->redirectAfterUserSave($request, 'تم تحديث المستخدم بنجاح');
    }

    public function destroy(User $user)
    {
        // منع حذف المدير الرئيسي
        if ($user->hasRole('admin') && User::role('admin')->count() <= 1) {
            return back()->with('error', 'لا يمكن حذف المدير الوحيد في النظام');
        }

        $user->delete();

        return back()->with('success', 'تم حذف المستخدم بنجاح');
    }

    // صفحات منفصلة للمعلمين والطلاب
    public function teachers(Request $request)
    {
        $teachers = User::role('teacher')
            ->with(['roles', 'teachingCourses', 'zoomAccount'])
            ->when($request->search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('notification_email', 'like', "%{$search}%");
            })
            ->orderBy($request->sort ?? 'created_at', $request->direction ?? 'desc')
            ->paginate(10)
            ->withQueryString();

        $zoomAccounts = ZoomAccount::active()->with('teachers')->get(['id', 'name', 'email', 'is_active']);

        return Inertia::render('Admin/Teachers/Index', [
            'teachers' => $teachers,
            'zoomAccounts' => $zoomAccounts,
            'filters' => $request->only(['search'])
        ]);
    }

    public function students(Request $request)
    {
        $students = User::role('student')
            ->with(['roles', 'family'])
            ->withCount('enrolledCourses')
            ->when($request->search, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('notification_email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy($request->sort ?? 'created_at', $request->direction ?? 'desc')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Admin/Students/Index', [
            'students' => $students,
            'filters' => $request->only(['search'])
        ]);
    }

    /**
     * ربط المعلم بحساب Zoom
     */
    public function linkZoomAccount(Request $request, User $teacher)
    {
        $request->validate([
            'zoom_account_id' => 'required|exists:zoom_accounts,id'
        ]);

        // التحقق من أن المستخدم معلم
        if (!$teacher->hasRole('teacher')) {
            return response()->json([
                'success' => false,
                'message' => 'يمكن ربط حسابات Zoom بالمعلمين فقط'
            ], 400);
        }

        // التحقق من أن الحساب نشط
        $zoomAccount = ZoomAccount::find($request->zoom_account_id);
        if (!$zoomAccount->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'هذا الحساب غير نشط حالياً'
            ], 400);
        }

        try {
            // التحقق من أن المعلم ليس مرتبطاً بنفس الحساب بالفعل
            if ($teacher->zoom_account_id == $request->zoom_account_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'المعلم مرتبط بهذا الحساب بالفعل'
                ], 400);
            }

            $teacher->update(['zoom_account_id' => $request->zoom_account_id]);

            // عدد المعلمين المرتبطين بهذا الحساب
            $teachersCount = $zoomAccount->teachers()->count();

            return response()->json([
                'success' => true,
                'message' => 'تم ربط المعلم بحساب Zoom بنجاح',
                'zoom_account' => [
                    'id' => $zoomAccount->id,
                    'name' => $zoomAccount->name,
                    'email' => $zoomAccount->email,
                    'teachers_count' => $teachersCount
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء ربط الحساب: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * إلغاء ربط المعلم بحساب Zoom
     */
    public function unlinkZoomAccount(User $teacher)
    {
        try {
            $teacher->update(['zoom_account_id' => null]);

            return response()->json([
                'success' => true,
                'message' => 'تم إلغاء ربط المعلم بحساب Zoom بنجاح'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء إلغاء ربط الحساب'
            ], 500);
        }
    }

    private function nullableString(?string $value): ?string
    {
        $trimmed = $value !== null ? trim($value) : '';

        return $trimmed === '' ? null : $trimmed;
    }

    private function familiesForSelect()
    {
        return Family::orderBy('name')->get(['id', 'name', 'phone', 'notification_email']);
    }

    private function returnContext(Request $request): string
    {
        $from = $request->input('from', $request->query('from'));

        return $from === 'students' ? 'students' : 'users';
    }

    private function redirectAfterUserSave(Request $request, string $message)
    {
        $route = $this->returnContext($request) === 'students'
            ? 'admin.students.index'
            : 'admin.users.index';

        return redirect()->route($route)->with('success', $message);
    }
}
