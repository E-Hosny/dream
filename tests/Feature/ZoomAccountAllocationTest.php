<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Models\ZoomAccount;
use App\Models\ZoomMeeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ZoomAccountAllocationTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;
    private User $otherTeacher;
    private Course $course;
    private Course $otherCourse;
    private ZoomAccount $busyAccount;
    private ZoomAccount $freeAccount;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('teacher');

        $this->teacher = User::factory()->create();
        $this->teacher->assignRole('teacher');

        $this->otherTeacher = User::factory()->create();
        $this->otherTeacher->assignRole('teacher');

        $admin = User::factory()->create();

        $this->busyAccount = ZoomAccount::create([
            'name' => 'Zoom A',
            'email' => 'zooma@example.com',
            'account_id' => 'account-a',
            'client_id' => 'client-a',
            'client_secret' => 'secret-a',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $this->freeAccount = ZoomAccount::create([
            'name' => 'Zoom B',
            'email' => 'zoomb@example.com',
            'account_id' => 'account-b',
            'client_id' => 'client-b',
            'client_secret' => 'secret-b',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $this->teacher->update(['zoom_account_id' => $this->busyAccount->id]);
        $this->otherTeacher->update(['zoom_account_id' => $this->busyAccount->id]);

        $this->course = Course::create([
            'title' => 'Math',
            'title_ar' => 'رياضيات',
            'description' => 'Math course',
            'instructor_id' => $this->teacher->id,
            'status' => 'published',
        ]);

        $this->otherCourse = Course::create([
            'title' => 'Science',
            'title_ar' => 'علوم',
            'description' => 'Science course',
            'instructor_id' => $this->otherTeacher->id,
            'status' => 'published',
        ]);
    }

    public function test_teacher_starts_meeting_on_assigned_account_when_it_is_free(): void
    {
        $this->fakeZoomApi([
            'client-a' => ['live' => [], 'meetings' => []],
            'client-b' => ['live' => [], 'meetings' => []],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertSame('https://zoom.us/s/new-a', $response->json('data.start_url'));

        $meeting = ZoomMeeting::where('course_id', $this->course->id)->first();
        $this->assertNotNull($meeting);
        $this->assertSame($this->busyAccount->id, $meeting->zoom_account_id);
        $this->assertSame($this->busyAccount->id, $this->teacher->fresh()->zoom_account_id);
        $this->assertSame('started', $meeting->status);
    }

    public function test_teacher_is_switched_to_available_zoom_account_when_assigned_account_is_live(): void
    {
        ZoomMeeting::create($this->meetingAttributes([
            'course_id' => $this->otherCourse->id,
            'zoom_account_id' => $this->busyAccount->id,
            'zoom_meeting_id' => '111111111',
            'created_by' => $this->otherTeacher->id,
            'status' => 'started',
        ]));

        $this->fakeZoomApi([
            'client-a' => [
                'live' => [['id' => 111111111, 'topic' => 'Live science']],
                'meetings' => [
                    '111111111' => ['id' => 111111111, 'status' => 'started'],
                ],
            ],
            'client-b' => ['live' => [], 'meetings' => []],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertSame('https://zoom.us/s/new-b', $response->json('data.start_url'));
        $this->assertSame('https://zoom.us/j/new-b', $response->json('data.join_url'));

        $meeting = ZoomMeeting::where('course_id', $this->course->id)->first();
        $this->assertSame($this->freeAccount->id, $meeting->zoom_account_id);
        $this->assertSame('https://zoom.us/j/new-b', $meeting->join_url);
        $this->assertSame($this->busyAccount->id, $this->teacher->fresh()->zoom_account_id);
        $this->assertSame('started', ZoomMeeting::where('course_id', $this->otherCourse->id)->value('status'));
    }

    public function test_stale_started_meeting_is_closed_when_zoom_says_it_already_ended(): void
    {
        $stale = ZoomMeeting::create($this->meetingAttributes([
            'course_id' => $this->otherCourse->id,
            'zoom_account_id' => $this->busyAccount->id,
            'zoom_meeting_id' => '222222222',
            'created_by' => $this->otherTeacher->id,
            'status' => 'started',
            'actual_start_time' => now()->subHour(),
            'start_time' => now()->subHour(),
        ]));

        $this->fakeZoomApi([
            'client-a' => [
                'live' => [],
                'meetings' => [
                    '222222222' => null,
                ],
            ],
            'client-b' => ['live' => [], 'meetings' => []],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $this->assertSame('ended', $stale->fresh()->status);
        $meeting = ZoomMeeting::where('course_id', $this->course->id)->first();
        $this->assertSame($this->busyAccount->id, $meeting->zoom_account_id);
        $this->assertSame('https://zoom.us/s/new-a', $response->json('data.start_url'));
    }

    public function test_returns_clear_error_when_all_zoom_accounts_are_busy(): void
    {
        $this->fakeZoomApi([
            'client-a' => [
                'live' => [['id' => 111111111]],
                'meetings' => [],
            ],
            'client-b' => [
                'live' => [['id' => 333333333]],
                'meetings' => [],
            ],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'جميع حسابات Zoom مشغولة حالياً. حاول مرة أخرى بعد انتهاء إحدى الحصص.');

        $this->assertNull(ZoomMeeting::where('course_id', $this->course->id)->first());
    }

    public function test_reuses_same_course_meeting_only_when_zoom_still_live(): void
    {
        $existing = ZoomMeeting::create($this->meetingAttributes([
            'course_id' => $this->course->id,
            'zoom_account_id' => $this->busyAccount->id,
            'zoom_meeting_id' => '444444444',
            'created_by' => $this->teacher->id,
            'status' => 'started',
            'start_url' => 'https://zoom.us/s/existing',
            'join_url' => 'https://zoom.us/j/existing',
        ]));

        $this->fakeZoomApi([
            'client-a' => [
                'live' => [['id' => 444444444]],
                'meetings' => [
                    '444444444' => ['id' => 444444444, 'status' => 'started'],
                ],
            ],
            'client-b' => ['live' => [], 'meetings' => []],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.reused', true)
            ->assertJsonPath('data.start_url', 'https://zoom.us/s/existing');

        $this->assertSame($existing->id, ZoomMeeting::where('course_id', $this->course->id)->value('id'));
        Http::assertNotSent(function ($request) {
            return $request->method() === 'POST' && str_contains($request->url(), '/users/me/meetings');
        });
    }

    public function test_does_not_reuse_same_course_meeting_after_zoom_has_ended(): void
    {
        ZoomMeeting::create($this->meetingAttributes([
            'course_id' => $this->course->id,
            'zoom_account_id' => $this->busyAccount->id,
            'zoom_meeting_id' => '555555555',
            'created_by' => $this->teacher->id,
            'status' => 'started',
            'actual_start_time' => now()->subMinutes(40),
            'start_time' => now()->subMinutes(40),
            'start_url' => 'https://zoom.us/s/old',
            'join_url' => 'https://zoom.us/j/old',
        ]));

        $this->fakeZoomApi([
            'client-a' => [
                'live' => [],
                'meetings' => [
                    '555555555' => null,
                ],
            ],
            'client-b' => ['live' => [], 'meetings' => []],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertNotSame('https://zoom.us/s/old', $response->json('data.start_url'));
        $this->assertSame('https://zoom.us/s/new-a', $response->json('data.start_url'));

        $meeting = ZoomMeeting::where('course_id', $this->course->id)->first();
        $this->assertSame('started', $meeting->status);
        $this->assertSame('https://zoom.us/j/new-a', $meeting->join_url);
    }

    public function test_presence_status_switches_account_when_meeting_read_scopes_are_missing(): void
    {
        ZoomMeeting::create($this->meetingAttributes([
            'course_id' => $this->otherCourse->id,
            'zoom_account_id' => $this->busyAccount->id,
            'zoom_meeting_id' => '111111111',
            'created_by' => $this->otherTeacher->id,
            'status' => 'started',
            'actual_start_time' => now()->subMinutes(20),
            'start_time' => now()->subMinutes(20),
        ]));

        $this->fakeZoomApi([
            'client-a' => [
                'list_denied' => true,
                'read_denied' => true,
                'presence' => 'In_Meeting',
            ],
            'client-b' => [
                'list_denied' => true,
                'read_denied' => true,
                'presence' => 'Offline',
            ],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertSame('https://zoom.us/s/new-b', $response->json('data.start_url'));

        $meeting = ZoomMeeting::where('course_id', $this->course->id)->first();
        $this->assertSame($this->freeAccount->id, $meeting->zoom_account_id);
        $this->assertSame($this->busyAccount->id, $this->teacher->fresh()->zoom_account_id);
    }

    public function test_offline_presence_closes_forgotten_meeting_when_scopes_are_missing(): void
    {
        $stale = ZoomMeeting::create($this->meetingAttributes([
            'course_id' => $this->otherCourse->id,
            'zoom_account_id' => $this->busyAccount->id,
            'zoom_meeting_id' => '222222222',
            'created_by' => $this->otherTeacher->id,
            'status' => 'started',
            'actual_start_time' => now()->subHour(),
            'start_time' => now()->subHour(),
        ]));

        $this->fakeZoomApi([
            'client-a' => [
                'list_denied' => true,
                'read_denied' => true,
                'presence' => 'Offline',
            ],
            'client-b' => [
                'list_denied' => true,
                'read_denied' => true,
                'presence' => 'Offline',
            ],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertSame('ended', $stale->fresh()->status);
        $this->assertSame($this->busyAccount->id, ZoomMeeting::where('course_id', $this->course->id)->value('zoom_account_id'));
        $this->assertSame('https://zoom.us/s/new-a', $response->json('data.start_url'));
    }

    public function test_recent_start_keeps_account_reserved_during_join_grace_even_if_presence_is_offline(): void
    {
        ZoomMeeting::create($this->meetingAttributes([
            'course_id' => $this->otherCourse->id,
            'zoom_account_id' => $this->busyAccount->id,
            'zoom_meeting_id' => '666666666',
            'created_by' => $this->otherTeacher->id,
            'status' => 'started',
            'actual_start_time' => now()->subMinutes(2),
            'start_time' => now()->subMinutes(2),
        ]));

        $this->fakeZoomApi([
            'client-a' => [
                'list_denied' => true,
                'read_denied' => true,
                'presence' => 'Offline',
            ],
            'client-b' => [
                'list_denied' => true,
                'read_denied' => true,
                'presence' => 'Offline',
            ],
        ]);

        $response = $this->actingAs($this->teacher)->postJson('/zoom-meetings/start-instant', [
            'course_id' => $this->course->id,
            'topic' => 'حصة رياضيات',
            'duration' => 60,
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertSame($this->freeAccount->id, ZoomMeeting::where('course_id', $this->course->id)->value('zoom_account_id'));
        $this->assertSame('started', ZoomMeeting::where('course_id', $this->otherCourse->id)->value('status'));
    }

    private function meetingAttributes(array $overrides = []): array
    {
        return array_merge([
            'course_id' => $this->course->id,
            'zoom_meeting_id' => '999999999',
            'topic' => 'اجتماع',
            'start_time' => now(),
            'actual_start_time' => now(),
            'duration' => 60,
            'join_url' => 'https://zoom.us/j/existing',
            'start_url' => 'https://zoom.us/s/existing',
            'password' => 'pass1234',
            'status' => 'started',
            'host_email' => 'host@example.com',
            'created_by' => $this->teacher->id,
            'updated_by' => $this->teacher->id,
        ], $overrides);
    }

    private function fakeZoomApi(array $accounts): void
    {
        Http::fake(function ($request) use ($accounts) {
            $url = $request->url();

            if (str_contains($url, 'oauth/token')) {
                $clientId = $this->clientIdFromRequest($request);

                return Http::response([
                    'access_token' => 'token-' . $clientId,
                    'expires_in' => 3600,
                ], 200);
            }

            $clientId = str_replace('token-', '', $this->bearerToken($request));
            $account = $accounts[$clientId] ?? ['live' => [], 'meetings' => []];

            if ($request->method() === 'GET' && str_contains($url, '/users/me/presence_status')) {
                return Http::response([
                    'status' => $account['presence'] ?? 'Offline',
                ], 200);
            }

            if ($request->method() === 'GET' && str_contains($url, '/users/me/meetings')) {
                if (!empty($account['list_denied'])) {
                    return Http::response([
                        'code' => 4711,
                        'message' => 'Invalid access token, does not contain scopes',
                    ], 400);
                }

                return Http::response([
                    'meetings' => $account['live'] ?? [],
                    'next_page_token' => '',
                ], 200);
            }

            if ($request->method() === 'GET' && preg_match('#/meetings/([^/?]+)#', $url, $matches)) {
                if (!empty($account['read_denied'])) {
                    return Http::response([
                        'code' => 4711,
                        'message' => 'Invalid access token, does not contain scopes',
                    ], 400);
                }

                $meetingId = $matches[1];
                $meeting = $account['meetings'][$meetingId] ?? null;

                if ($meeting === null) {
                    return Http::response(['code' => 3001, 'message' => 'Meeting does not exist'], 404);
                }

                return Http::response($meeting, 200);
            }

            if ($request->method() === 'POST' && str_contains($url, '/users/me/meetings')) {
                $suffix = $clientId === 'client-b' ? 'b' : 'a';

                return Http::response([
                    'id' => $suffix === 'b' ? 9002 : 9001,
                    'join_url' => 'https://zoom.us/j/new-' . $suffix,
                    'start_url' => 'https://zoom.us/s/new-' . $suffix,
                    'password' => 'newpass',
                    'host_email' => $suffix === 'b' ? 'zoomb@example.com' : 'zooma@example.com',
                ], 201);
            }

            return Http::response(['message' => 'Unexpected Zoom request: ' . $url], 500);
        });
    }

    private function clientIdFromRequest($request): string
    {
        $header = $request->header('Authorization')[0] ?? '';

        if (str_starts_with($header, 'Basic ')) {
            $decoded = base64_decode(substr($header, 6)) ?: '';

            return explode(':', $decoded)[0] ?: 'unknown';
        }

        return 'unknown';
    }

    private function bearerToken($request): string
    {
        $header = $request->header('Authorization')[0] ?? '';

        return str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';
    }
}
