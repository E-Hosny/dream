<?php

namespace App\Http\Controllers;
use App\Http\Controllers\Controller;
use App\Models\ZoomMeeting;
use App\Models\Course;
use App\Models\CourseSchedule;
use App\Exceptions\ZoomAccountUnavailableException;
use App\Services\ZoomAccountAllocator;
use App\Services\ZoomService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use App\Models\ZoomAccount;
use App\Models\CourseEnrollment;
use App\Models\MeetingAttendance;
use App\Notifications\MeetingStartedNotification;
use Illuminate\Support\Facades\Notification;

class ZoomMeetingController extends Controller
{
    // تمت إزالة $zoomService من هنا لأننا سننشئه ديناميكياً حسب الحساب
    
    /**
     * الحصول على ZoomService للمعلم الحالي
     */
    private function getZoomService($userId = null)
    {
        $userId = $userId ?? Auth::id();
        $user = \App\Models\User::find($userId);
        
        if ($user && $user->zoom_account_id) {
            $zoomAccount = ZoomAccount::find($user->zoom_account_id);
            if ($zoomAccount && $zoomAccount->is_active) {
                return new ZoomService($zoomAccount);
            }
        }
        
        // استخدام الحساب الافتراضي إذا لم يكن للمعلم حساب محدد
        return new ZoomService();
    }

    /**
     * عرض قائمة الاجتماعات
     */
    public function index(Request $request)
    {
        $query = ZoomMeeting::with(['course', 'courseSchedule', 'creator'])
            ->orderBy('start_time', 'desc');

        // فلترة حسب الدور
        if (Auth::user()->hasRole('teacher')) {
            $query->byInstructor(Auth::id());
        } elseif (Auth::user()->hasRole('student')) {
            $query->whereHas('course.enrollments', function ($q) {
                $q->where('student_id', Auth::id());
            });
        }

        // فلترة حسب الحالة
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // فلترة حسب الكورس
        if ($request->filled('course_id')) {
            $query->where('course_id', $request->course_id);
        }

        $meetings = $query->paginate(15);

        return Inertia::render('ZoomMeetings/Index', [
            'meetings' => $meetings,
            'filters' => $request->only(['status', 'course_id']),
            'courses' => Course::select('id', 'title', 'title_ar')->get()
        ]);
    }

    /**
     * عرض صفحة إنشاء اجتماع جديد
     */
    public function create(Request $request)
    {
        $courses = Course::select('id', 'title', 'title_ar')->get();
        $schedules = collect();

        if ($request->filled('course_id')) {
            $schedules = CourseSchedule::where('course_id', $request->course_id)
                ->where('is_active', true)
                ->get();
        }

        return Inertia::render('ZoomMeetings/Create', [
            'courses' => $courses,
            'schedules' => $schedules,
            'selectedCourseId' => $request->course_id
        ]);
    }

    /**
     * حفظ اجتماع جديد
     */
    public function store(Request $request)
    {
        $request->validate([
            'course_id' => 'required|exists:courses,id',
            'course_schedule_id' => 'nullable|exists:course_schedules,id',
            'topic' => 'required|string|max:255',
            'start_time' => 'required|date|after:now',
            'duration' => 'required|integer|min:15|max:480', // 15 دقيقة إلى 8 ساعات
            'timezone' => 'nullable|string',
            'password' => 'nullable|string|max:10'
        ]);

        try {
            DB::beginTransaction();

            // الحصول على ZoomService للمستخدم الحالي
            $zoomService = $this->getZoomService();
            $currentUser = Auth::user();
            
            // إنشاء الاجتماع في Zoom
            $meetingData = [
                'topic' => $request->topic,
                'start_time' => $request->start_time,
                'duration' => $request->duration,
                'timezone' => $request->timezone ?? 'Asia/Riyadh',
                'password' => $request->password
            ];
            
            $zoomData = $zoomService->createMeeting($currentUser->email, $meetingData);

            // حفظ الاجتماع في قاعدة البيانات
            $meeting = ZoomMeeting::create([
                'course_id' => $request->course_id,
                'course_schedule_id' => $request->course_schedule_id,
                'zoom_account_id' => $currentUser->zoom_account_id,
                'zoom_meeting_id' => $zoomData['zoom_meeting_id'],
                'topic' => $request->topic,
                'start_time' => $request->start_time,
                'duration' => $request->duration,
                'session_price' => optional(Course::find($request->course_id))->price,
                'is_paid' => false,
                'join_url' => $zoomData['join_url'],
                'start_url' => $zoomData['start_url'],
                'password' => $zoomData['password'],
                'status' => 'scheduled',
                'host_email' => $zoomData['host_email'],
                'timezone' => $request->timezone ?? 'Asia/Riyadh',
                'created_by' => Auth::id(),
                'updated_by' => Auth::id()
            ]);

            if ($meeting->course) {
                $meeting->course->consumePrepaidForMeeting($meeting);
            }

            DB::commit();

            return redirect()->route('zoom-meetings.index')
                ->with('success', 'تم إنشاء الاجتماع بنجاح');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Zoom Meeting Creation Error: ' . $e->getMessage());

            return back()->withErrors([
                'error' => 'حدث خطأ أثناء إنشاء الاجتماع: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * عرض اجتماع معين
     */
    public function show(ZoomMeeting $meeting)
    {
        $meeting->load(['course', 'courseSchedule', 'creator', 'participants.user']);

        return Inertia::render('ZoomMeetings/Show', [
            'meeting' => $meeting
        ]);
    }

    /**
     * عرض صفحة تعديل اجتماع
     */
    public function edit(ZoomMeeting $meeting)
    {
        $courses = Course::select('id', 'title', 'title_ar')->get();
        $schedules = CourseSchedule::where('course_id', $meeting->course_id)
            ->where('is_active', true)
            ->get();

        return Inertia::render('ZoomMeetings/Edit', [
            'meeting' => $meeting,
            'courses' => $courses,
            'schedules' => $schedules
        ]);
    }

    /**
     * تحديث اجتماع
     */
    public function update(Request $request, ZoomMeeting $meeting)
    {
        $request->validate([
            'course_id' => 'required|exists:courses,id',
            'course_schedule_id' => 'nullable|exists:course_schedules,id',
            'topic' => 'required|string|max:255',
            'start_time' => 'required|date',
            'duration' => 'required|integer|min:15|max:480',
            'timezone' => 'nullable|string'
        ]);

        try {
            DB::beginTransaction();

            // الحصول على ZoomService للمستخدم المالك للاجتماع
            $zoomService = $this->getZoomService($meeting->created_by);

            // تحديث الاجتماع في Zoom
            $zoomService->updateMeeting($meeting->zoom_meeting_id, [
                'topic' => $request->topic,
                'start_time' => $request->start_time,
                'duration' => $request->duration,
                'timezone' => $request->timezone ?? 'Asia/Riyadh'
            ]);

            // تحديث الاجتماع في قاعدة البيانات
            $meeting->update([
                'course_id' => $request->course_id,
                'course_schedule_id' => $request->course_schedule_id,
                'topic' => $request->topic,
                'start_time' => $request->start_time,
                'duration' => $request->duration,
                'timezone' => $request->timezone ?? 'Asia/Riyadh',
                'updated_by' => Auth::id()
            ]);

            DB::commit();

            return redirect()->route('zoom-meetings.index')
                ->with('success', 'تم تحديث الاجتماع بنجاح');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Zoom Meeting Update Error: ' . $e->getMessage());

            return back()->withErrors([
                'error' => 'حدث خطأ أثناء تحديث الاجتماع: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * حذف اجتماع
     */
    public function destroy(ZoomMeeting $meeting)
    {
        try {
            DB::beginTransaction();

            // الحصول على ZoomService للمستخدم المالك للاجتماع
            $zoomService = $this->getZoomService($meeting->created_by);

            // حذف الاجتماع من Zoom
            $zoomService->deleteMeeting($meeting->zoom_meeting_id);

            // حذف الاجتماع من قاعدة البيانات
            $meeting->delete();

            DB::commit();

            return redirect()->route('zoom-meetings.index')
                ->with('success', 'تم حذف الاجتماع بنجاح');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Zoom Meeting Deletion Error: ' . $e->getMessage());

            return back()->withErrors([
                'error' => 'حدث خطأ أثناء حذف الاجتماع: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * بدء اجتماع
     */
    public function start(ZoomMeeting $meeting)
    {
        try {
            // التحقق من أن المستخدم هو المعلم المسؤول عن الكورس
            if (!Auth::user()->hasRole('teacher') || 
                $meeting->course->instructor_id !== Auth::id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك ببدء هذا الاجتماع'
                ], 403);
            }

            $allocator = app(ZoomAccountAllocator::class);

            $allocator->runExclusive(function () use ($meeting, $allocator) {
                $account = $meeting->zoom_account_id
                    ? ZoomAccount::find($meeting->zoom_account_id)
                    : ZoomAccount::find(Auth::user()->zoom_account_id);

                if ($account && $account->is_active && $allocator->isAccountBusy($account) && !$allocator->isMeetingLiveOnZoom($meeting)) {
                    $availableAccount = $allocator->resolveAvailableAccount(Auth::user());
                    $zoomService = new ZoomService($availableAccount);
                    $created = $zoomService->createMeeting(Auth::user()->email, [
                        'topic' => $meeting->topic,
                        'type' => 1,
                        'start_time' => now()->format('Y-m-d\TH:i:s'),
                        'duration' => $meeting->duration ?: 60,
                        'timezone' => $meeting->timezone ?? 'Asia/Riyadh',
                    ]);

                    $meeting->update([
                        'zoom_meeting_id' => $created['zoom_meeting_id'],
                        'zoom_account_id' => $availableAccount->id,
                        'join_url' => $created['join_url'],
                        'start_url' => $created['start_url'],
                        'password' => $created['password'],
                        'host_email' => $created['host_email'] ?? $meeting->host_email,
                    ]);

                    Log::info('Recreated scheduled meeting on an available Zoom account', [
                        'meeting_id' => $meeting->id,
                        'zoom_account_id' => $availableAccount->id,
                    ]);
                }
            });

            DB::beginTransaction();

            // تحديث حالة الاجتماع
            $meeting->refresh();
            $meeting->update([
                'status' => 'started',
                'updated_by' => Auth::id()
            ]);

            // تسجيل بداية الاجتماع للمعلم
            MeetingAttendance::logAttendance(
                $meeting->id,
                Auth::id(),
                MeetingAttendance::USER_TYPE_TEACHER,
                MeetingAttendance::ACTION_MEETING_START,
                [
                    'zoom_meeting_id' => $meeting->zoom_meeting_id,
                    'course_id' => $meeting->course_id,
                    'meeting_topic' => $meeting->topic
                ]
            );

            // إرسال إشعار لجميع الطلاب المسجلين في الكورس
            $course = $meeting->course;
            $enrolledStudents = $course->enrolledStudents()->get();
            
            foreach ($enrolledStudents as $student) {
                $student->notify(new MeetingStartedNotification($meeting, $course));
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'تم بدء الاجتماع بنجاح',
                'start_url' => $meeting->start_url
            ]);

        } catch (ZoomAccountUnavailableException $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], $e->status);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error('Zoom Meeting Start Error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء بدء الاجتماع'
            ], 500);
        }
    }

    /**
     * إنهاء اجتماع
     */
    public function end(ZoomMeeting $meeting)
    {
        try {
            DB::beginTransaction();

            // تحديث حالة الاجتماع
            $meeting->update([
                'status' => 'ended',
                'actual_end_time' => now(),
                'updated_by' => Auth::id()
            ]);

            // تسجيل نهاية الاجتماع للمعلم
            MeetingAttendance::logAttendance(
                $meeting->id,
                Auth::id(),
                MeetingAttendance::USER_TYPE_TEACHER,
                MeetingAttendance::ACTION_MEETING_END,
                [
                    'zoom_meeting_id' => $meeting->zoom_meeting_id,
                    'course_id' => $meeting->course_id,
                    'meeting_topic' => $meeting->topic
                ]
            );

            // حساب مدة حضور المعلم
            MeetingAttendance::calculateAndUpdateDuration($meeting->id, Auth::id());

            // تسجيل مغادرة تلقائية لجميع الطلاب المتصلين
            $joinedStudents = MeetingAttendance::where('meeting_id', $meeting->id)
                ->where('user_type', MeetingAttendance::USER_TYPE_STUDENT)
                ->where('action_type', MeetingAttendance::ACTION_JOIN)
                ->pluck('user_id');

            $leftStudents = MeetingAttendance::where('meeting_id', $meeting->id)
                ->where('user_type', MeetingAttendance::USER_TYPE_STUDENT)
                ->where('action_type', MeetingAttendance::ACTION_LEAVE)
                ->pluck('user_id');

            $activeStudents = $joinedStudents->diff($leftStudents);

            foreach ($activeStudents as $studentId) {
                MeetingAttendance::logAttendance(
                    $meeting->id,
                    $studentId,
                    MeetingAttendance::USER_TYPE_STUDENT,
                    MeetingAttendance::ACTION_LEAVE,
                    [
                        'zoom_meeting_id' => $meeting->zoom_meeting_id,
                        'auto_logout' => true,
                        'reason' => 'Meeting ended by teacher'
                    ]
                );

                // حساب مدة حضور الطالب
                MeetingAttendance::calculateAndUpdateDuration($meeting->id, $studentId);
            }

            DB::commit();

            if ($meeting->course_id) {
                ZoomMeeting::consolidateSameDaySessions(
                    (int) $meeting->course_id,
                    null,
                    $meeting->id
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'تم إنهاء الاجتماع بنجاح'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Zoom Meeting End Error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء إنهاء الاجتماع'
            ], 500);
        }
    }

    /**
     * تسجيل انضمام طالب للاجتماع
     */
    public function studentJoin(Request $request)
    {
        try {
            $meetingId = $request->input('meeting_id');
            $meeting = ZoomMeeting::findOrFail($meetingId);
            
            // التحقق من أن المستخدم طالب مسجل في الكورس
            if (!Auth::user()->hasRole('student')) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بالانضمام للاجتماع'
                ], 403);
            }

            // التحقق من أن الطالب مسجل في الكورس
            $enrollment = CourseEnrollment::where('course_id', $meeting->course_id)
                ->where('student_id', Auth::id())
                ->first();

            if (!$enrollment) {
                return response()->json([
                    'success' => false,
                    'message' => 'يجب أن تكون مسجلاً في الكورس للانضمام للاجتماع'
                ], 403);
            }

            // تسجيل انضمام الطالب
            MeetingAttendance::logAttendance(
                $meeting->id,
                Auth::id(),
                MeetingAttendance::USER_TYPE_STUDENT,
                MeetingAttendance::ACTION_JOIN,
                [
                    'zoom_meeting_id' => $meeting->zoom_meeting_id,
                    'course_id' => $meeting->course_id,
                    'enrollment_id' => $enrollment->id
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'تم تسجيل انضمامك للاجتماع',
                'join_url' => $meeting->join_url
            ]);

        } catch (\Exception $e) {
            Log::error('Student Meeting Join Error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء تسجيل الانضمام'
            ], 500);
        }
    }

    /**
     * تسجيل مغادرة طالب للاجتماع
     */
    public function studentLeave(Request $request)
    {
        try {
            $meetingId = $request->input('meeting_id');
            $meeting = ZoomMeeting::findOrFail($meetingId);

            // تسجيل مغادرة الطالب
            MeetingAttendance::logAttendance(
                $meeting->id,
                Auth::id(),
                MeetingAttendance::USER_TYPE_STUDENT,
                MeetingAttendance::ACTION_LEAVE,
                [
                    'zoom_meeting_id' => $meeting->zoom_meeting_id,
                    'course_id' => $meeting->course_id
                ]
            );

            // حساب مدة حضور الطالب
            MeetingAttendance::calculateAndUpdateDuration($meeting->id, Auth::id());

            return response()->json([
                'success' => true,
                'message' => 'تم تسجيل مغادرتك للاجتماع'
            ]);

        } catch (\Exception $e) {
            Log::error('Student Meeting Leave Error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء تسجيل المغادرة'
            ], 500);
        }
    }

    /**
     * الحصول على اجتماعات قادمة
     */
    public function upcoming()
    {
        $meetings = ZoomMeeting::with(['course', 'courseSchedule'])
            ->upcoming(7)
            ->get();

        return response()->json($meetings);
    }

    /**
     * توليد كلمة مرور عشوائية للاجتماع
     */
    private function generatePassword($length = 8)
    {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $password = '';
        
        for ($i = 0; $i < $length; $i++) {
            $password .= $characters[rand(0, strlen($characters) - 1)];
        }
        
        return $password;
    }

    /**
     * بدء اجتماع فوري للمعلم
     */
    public function startInstantMeeting(Request $request)
    {
        try {
            // التحقق من أن المستخدم معلم
            if (!Auth::user()->hasRole('teacher')) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك ببدء اجتماعات Zoom'
                ], 403);
            }

            $teacher = Auth::user();
            
            // التحقق من وجود حساب Zoom مرتبط
            if (!$teacher->zoom_account_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يوجد حساب Zoom مرتبط'
                ], 400);
            }

            // التحقق من أن حساب Zoom مفعل
            $zoomAccount = ZoomAccount::find($teacher->zoom_account_id);
            if (!$zoomAccount || !$zoomAccount->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'حساب Zoom غير مفعل'
                ], 400);
            }

            $allocator = app(ZoomAccountAllocator::class);

            return $allocator->runExclusive(function () use ($request, $teacher, $allocator) {
                // إنشاء بيانات الاجتماع
                $meetingData = [
                    'topic' => $request->input('topic', 'اجتماع فوري'),
                    'type' => 1, // Instant meeting
                    'start_time' => now()->format('Y-m-d\TH:i:s'),
                    'duration' => $request->input('duration', 30),
                    'timezone' => 'Asia/Riyadh'
                ];

                Log::info('Creating instant meeting with data:', $meetingData);

                $courseId = $request->input('course_id') ? (int) $request->input('course_id') : null;

                // إن وُجد اجتماع نشط لنفس الكورس اليوم: أعد استخدامه فقط إذا كان Zoom ما زال حياً
                if ($courseId) {
                    $existingActive = ZoomMeeting::findActiveForCourseToday($courseId);
                    if ($existingActive && $allocator->isMeetingReusable($existingActive)) {
                        MeetingAttendance::logAttendance(
                            $existingActive->id,
                            $teacher->id,
                            MeetingAttendance::USER_TYPE_TEACHER,
                            MeetingAttendance::ACTION_MEETING_START,
                            [
                                'zoom_meeting_id' => $existingActive->zoom_meeting_id,
                                'course_id' => $courseId,
                                'meeting_topic' => $existingActive->topic,
                                'meeting_type' => 'instant',
                                'reused_existing_session' => true,
                            ]
                        );

                        Log::info('Reusing existing active meeting for course today', [
                            'meeting_id' => $existingActive->id,
                            'course_id' => $courseId,
                            'teacher_id' => $teacher->id,
                        ]);

                        return response()->json([
                            'success' => true,
                            'message' => 'تم استئناف اجتماع اليوم الحالي',
                            'data' => [
                                'meeting_id' => $existingActive->id,
                                'start_url' => $existingActive->start_url,
                                'join_url' => $existingActive->join_url,
                                'password' => $existingActive->password,
                                'reused' => true,
                            ],
                        ]);
                    }

                    // إنهاء اجتماعات started قديمة (من أيام سابقة أو راكدة)
                    ZoomMeeting::where('course_id', $courseId)
                        ->where('status', 'started')
                        ->where('created_at', '<', now()->subHours(2))
                        ->update([
                            'status' => 'ended',
                            'actual_end_time' => DB::raw('COALESCE(actual_end_time, NOW())'),
                            'updated_at' => now(),
                        ]);
                }

                $selectedAccount = $allocator->resolveAvailableAccount($teacher);
                $zoomService = new ZoomService($selectedAccount);

                // إنشاء الاجتماع عبر Zoom Service
                $meeting = $zoomService->createMeeting($teacher->email, $meetingData);
                
                Log::info('Meeting created successfully:', $meeting);

                $existingToday = $courseId
                    ? ZoomMeeting::forCourseOnDate($courseId)->orderByDesc('id')->first()
                    : null;

                $courseModel = $courseId ? Course::find($courseId) : null;
                $sessionPrice = $courseModel ? (float) $courseModel->price : null;

                if ($existingToday) {
                    // نفس اليوم: حدّث نفس السجل بروابط Zoom الجديدة بدل إنشاء صف مكرر
                    $existingToday->update([
                        'course_schedule_id' => $request->input('course_schedule_id') ?: $existingToday->course_schedule_id,
                        'zoom_meeting_id' => $meeting['zoom_meeting_id'],
                        'zoom_account_id' => $selectedAccount->id,
                        'topic' => $meetingData['topic'] ?: $existingToday->topic,
                        'actual_start_time' => now(),
                        'start_time' => $existingToday->start_time ?: now(),
                        'actual_end_time' => null,
                        'duration' => $meetingData['duration'],
                        'session_price' => $existingToday->session_price ?? $sessionPrice,
                        'join_url' => $meeting['join_url'],
                        'start_url' => $meeting['start_url'],
                        'password' => $meeting['password'],
                        'status' => 'started',
                        'host_email' => $meeting['host_email'] ?? $teacher->email,
                        'updated_by' => $teacher->id,
                    ]);

                    $zoomMeeting = $existingToday->fresh();

                    Log::info('Updated existing same-day meeting instead of creating duplicate', [
                        'meeting_id' => $zoomMeeting->id,
                        'course_id' => $courseId,
                        'zoom_account_id' => $selectedAccount->id,
                    ]);
                } else {
                    // أول جلسة لهذا الكورس اليوم
                    $zoomMeeting = ZoomMeeting::create([
                        'course_id' => $courseId,
                        'course_schedule_id' => $request->input('course_schedule_id'),
                        'zoom_meeting_id' => $meeting['zoom_meeting_id'],
                        'zoom_account_id' => $selectedAccount->id,
                        'topic' => $meetingData['topic'],
                        'start_time' => now(),
                        'actual_start_time' => now(),
                        'duration' => $meetingData['duration'],
                        'session_price' => $sessionPrice,
                        'is_paid' => false,
                        'join_url' => $meeting['join_url'],
                        'start_url' => $meeting['start_url'],
                        'password' => $meeting['password'],
                        'status' => 'started',
                        'host_email' => $meeting['host_email'] ?? $teacher->email,
                        'created_by' => $teacher->id,
                        'updated_by' => $teacher->id,
                    ]);

                    if ($courseModel) {
                        $courseModel->consumePrepaidForMeeting($zoomMeeting);
                    }

                    Log::info('Zoom meeting saved to database:', $zoomMeeting->toArray());
                }

                // تسجيل بداية الاجتماع للمعلم
                MeetingAttendance::logAttendance(
                    $zoomMeeting->id,
                    $teacher->id,
                    MeetingAttendance::USER_TYPE_TEACHER,
                    MeetingAttendance::ACTION_MEETING_START,
                    [
                        'zoom_meeting_id' => $meeting['zoom_meeting_id'],
                        'course_id' => $courseId,
                        'meeting_topic' => $meetingData['topic'],
                        'meeting_type' => 'instant',
                        'resumed_same_day' => (bool) $existingToday,
                        'zoom_account_id' => $selectedAccount->id,
                        'switched_zoom_account' => (int) $selectedAccount->id !== (int) $teacher->zoom_account_id,
                    ]
                );

                Log::info('Teacher attendance logged for instant meeting', [
                    'meeting_id' => $zoomMeeting->id,
                    'teacher_id' => $teacher->id,
                    'zoom_account_id' => $selectedAccount->id,
                ]);

                // إرسال إشعار لجميع الطلاب المسجلين في الكورس (إذا كان الاجتماع مرتبط بكورس)
                // لا نعيد الإشعار عند استئناف جلسة نفس اليوم
                if ($courseId && !$existingToday) {
                    $course = $courseModel?->loadMissing('enrolledStudents') ?? Course::with('enrolledStudents')->find($courseId);
                    if ($course) {
                        foreach ($course->enrolledStudents as $student) {
                            $student->notify(new MeetingStartedNotification($zoomMeeting, $course));
                        }
                        
                        Log::info('Meeting started notifications sent to students', [
                            'meeting_id' => $zoomMeeting->id,
                            'course_id' => $course->id,
                            'students_count' => $course->enrolledStudents->count()
                        ]);
                    }
                }

                return response()->json([
                    'success' => true,
                    'message' => $existingToday
                        ? 'تم استئناف اجتماع اليوم بنجاح'
                        : 'تم إنشاء الاجتماع بنجاح',
                    'data' => [
                        'meeting_id' => $zoomMeeting->id,
                        'start_url' => $meeting['start_url'],
                        'join_url' => $meeting['join_url'],
                        'password' => $meeting['password']
                    ]
                ]);
            });

        } catch (ZoomAccountUnavailableException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], $e->status);
        } catch (\Exception $e) {
            Log::error('Error creating instant meeting: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());
            
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء بدء الاجتماع: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * إنشاء رابط انضمام للضيف (الطالب)
     */
    public function generateGuestJoinUrl(ZoomMeeting $meeting)
    {
        try {
            Log::info('generateGuestJoinUrl called for meeting ID: ' . $meeting->id);
            Log::info('Meeting data: ' . json_encode([
                'id' => $meeting->id,
                'zoom_meeting_id' => $meeting->zoom_meeting_id,
                'course_id' => $meeting->course_id,
                'topic' => $meeting->topic,
                'password' => $meeting->password,
                'status' => $meeting->status,
                'join_url' => $meeting->join_url
            ]));
            
            // التحقق من حالة الاجتماع
            if ($meeting->status !== 'started') {
                Log::warning('Meeting is not started. Current status: ' . $meeting->status);
                return response()->json([
                    'success' => false,
                    'message' => 'الاجتماع ليس نشطاً حالياً'
                ], 400);
            }
            
            // التحقق من أن المستخدم طالب
            if (!Auth::user()->hasRole('student')) {
                Log::warning('User is not a student: ' . Auth::id());
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بالوصول لهذا الرابط'
                ], 403);
            }

            // التحقق من أن الطالب مسجل في الكورس
            $enrollment = CourseEnrollment::where('student_id', Auth::id())
                ->where('course_id', $meeting->course_id)
                ->first();

            if (!$enrollment) {
                Log::warning('Student not enrolled in course. Student ID: ' . Auth::id() . ', Course ID: ' . $meeting->course_id);
                return response()->json([
                    'success' => false,
                    'message' => 'أنت غير مسجل في هذا الكورس'
                ], 403);
            }

            Log::info('Student enrollment verified successfully');

            // إنشاء رابط انضمام للضيف من قاعدة البيانات مباشرة
            Log::info('Generating guest join URL for meeting ID: ' . $meeting->zoom_meeting_id);
            
            // التحقق من حالة الاجتماع
            if ($meeting->status !== 'started') {
                Log::warning('Meeting is not started. Current status: ' . $meeting->status);
                return response()->json([
                    'success' => false,
                    'message' => 'الاجتماع ليس نشطاً حالياً'
                ], 400);
            }
            
            // إنشاء رابط انضمام للضيوف
            $guestJoinUrl = $meeting->join_url;
            
            // إذا كان هناك كلمة مرور، أضفها للرابط
            if ($meeting->password) {
                $separator = strpos($guestJoinUrl, '?') !== false ? '&' : '?';
                $guestJoinUrl .= $separator . 'pwd=' . $meeting->password;
            }
            
            $guestUrl = [
                'success' => true,
                'guest_join_url' => $guestJoinUrl,
                'meeting_id' => $meeting->zoom_meeting_id,
                'password' => $meeting->password
            ];

            Log::info('Guest join URL generated successfully: ' . json_encode($guestUrl));

            if ($guestUrl['success']) {
                // تسجيل انضمام الطالب للاجتماع
                MeetingAttendance::logAttendance(
                    $meeting->id,
                    Auth::id(),
                    MeetingAttendance::USER_TYPE_STUDENT,
                    MeetingAttendance::ACTION_JOIN,
                    [
                        'zoom_meeting_id' => $meeting->zoom_meeting_id,
                        'course_id' => $meeting->course_id,
                        'enrollment_id' => $enrollment->id,
                        'join_method' => 'guest_url'
                    ]
                );

                Log::info('Student attendance logged for guest join', [
                    'meeting_id' => $meeting->id,
                    'student_id' => Auth::id()
                ]);

                $response = [
                    'success' => true,
                    'guest_join_url' => $guestUrl['guest_join_url'],
                    'meeting_id' => $meeting->id,
                    'password' => $meeting->password
                ];
                
                Log::info('Successfully generated guest join URL: ' . json_encode($response));
                return response()->json($response);
            }

            Log::error('Failed to generate guest join URL: ' . $guestUrl['message']);
            return response()->json([
                'success' => false,
                'message' => $guestUrl['message']
            ], 400);

        } catch (\Exception $e) {
            Log::error('Guest Join URL Generation Error: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء إنشاء رابط الانضمام: ' . $e->getMessage()
            ], 500);
        }
    }
}
