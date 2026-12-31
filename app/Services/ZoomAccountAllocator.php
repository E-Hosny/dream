<?php

namespace App\Services;

use App\Exceptions\ZoomAccountUnavailableException;
use App\Models\User;
use App\Models\ZoomAccount;
use App\Models\ZoomMeeting;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ZoomAccountAllocator
{
    public const JOIN_GRACE_MINUTES = 8;

    private const BUSY_PRESENCE_STATUSES = [
        'In_Meeting',
        'Presenting',
        'On_A_Call',
        'In_A_Calendar_Meeting',
    ];

    public function runExclusive(callable $callback)
    {
        $lock = Cache::lock('zoom-account-allocation', 30);
        $acquired = false;

        try {
            $lock->block(15);
            $acquired = true;

            return $callback();
        } catch (LockTimeoutException $e) {
            throw new ZoomAccountUnavailableException('يتم بدء اجتماع آخر الآن. حاول مرة أخرى بعد لحظات.');
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    public function resolveAvailableAccount(User $teacher): ZoomAccount
    {
        $preferred = $teacher->zoom_account_id
            ? ZoomAccount::find($teacher->zoom_account_id)
            : null;

        if (!$preferred || !$preferred->is_active) {
            throw new ZoomAccountUnavailableException('حساب Zoom غير مفعل', 400);
        }

        $candidates = collect([$preferred])->merge(
            ZoomAccount::active()
                ->where('id', '!=', $preferred->id)
                ->orderBy('id')
                ->get()
        );

        foreach ($candidates as $account) {
            if (!$this->isAccountBusy($account)) {
                if ((int) $account->id !== (int) $preferred->id) {
                    Log::info('Switching teacher to an available Zoom account', [
                        'teacher_id' => $teacher->id,
                        'preferred_zoom_account_id' => $preferred->id,
                        'selected_zoom_account_id' => $account->id,
                    ]);
                }

                return $account;
            }
        }

        throw new ZoomAccountUnavailableException('جميع حسابات Zoom مشغولة حالياً. حاول مرة أخرى بعد انتهاء إحدى الحصص.');
    }

    public function isAccountBusy(ZoomAccount $account): bool
    {
        $zoomService = new ZoomService($account);

        try {
            $liveMeetings = $zoomService->listLiveMeetings();

            if (count($liveMeetings) > 0) {
                Log::info('Zoom account is busy according to Zoom live meetings', [
                    'zoom_account_id' => $account->id,
                    'live_meetings_count' => count($liveMeetings),
                ]);

                $this->reconcileStartedMeetings($account, $zoomService, $liveMeetings);

                return true;
            }

            return $this->reconcileStartedMeetings($account, $zoomService, []);
        } catch (\Throwable $e) {
            Log::warning('Zoom live meetings API unavailable, checking presence status', [
                'zoom_account_id' => $account->id,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            return $this->isAccountBusyByPresence($account, $zoomService);
        } catch (\Throwable $e) {
            Log::warning('Falling back to local Zoom occupancy check', [
                'zoom_account_id' => $account->id,
                'error' => $e->getMessage(),
            ]);

            return $this->hasLocalActiveMeeting($account);
        }
    }

    public function isMeetingLiveOnZoom(ZoomMeeting $meeting): bool
    {
        $account = $this->accountForMeeting($meeting);

        if (!$account) {
            return false;
        }

        $zoomService = new ZoomService($account);

        try {
            $liveIds = $this->liveMeetingIds($zoomService->listLiveMeetings());

            if (in_array((string) $meeting->zoom_meeting_id, $liveIds, true)) {
                return true;
            }

            return $this->isRemoteMeetingLive($zoomService->findMeeting($meeting->zoom_meeting_id));
        } catch (\Throwable $e) {
            Log::warning('Unable to verify whether Zoom meeting is live', [
                'meeting_id' => $meeting->id,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $latestStarted = $this->latestStartedMeetingForAccount($account);

            return $this->isBusyPresence($zoomService->getPresenceStatus())
                && $latestStarted
                && (int) $latestStarted->id === (int) $meeting->id;
        } catch (\Throwable $e) {
            return $meeting->status === 'started' && $this->isLocallyActive($meeting);
        }
    }

    public function isMeetingReusable(ZoomMeeting $meeting): bool
    {
        $account = $this->accountForMeeting($meeting);

        if (!$account) {
            return $meeting->status === 'started';
        }

        $zoomService = new ZoomService($account);

        try {
            $liveMeetings = $zoomService->listLiveMeetings();
            $liveIds = $this->liveMeetingIds($liveMeetings);

            if (in_array((string) $meeting->zoom_meeting_id, $liveIds, true)) {
                return true;
            }

            try {
                $remote = $zoomService->findMeeting($meeting->zoom_meeting_id);
            } catch (\Throwable $e) {
                if ($this->isMeetingWithinJoinGrace($meeting)) {
                    return true;
                }

                $this->closeStaleMeeting($meeting, 'Meeting is not in the live Zoom list');

                return false;
            }

            if ($this->isRemoteMeetingLive($remote) || $this->isRemoteMeetingWaitingInGrace($meeting, $remote)) {
                return true;
            }

            $this->closeStaleMeeting($meeting, 'Zoom reported the meeting is no longer live');

            return false;
        } catch (\Throwable $e) {
            Log::warning('Zoom meeting lookup unavailable, checking presence before reuse', [
                'meeting_id' => $meeting->id,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            if ($this->isMeetingWithinJoinGrace($meeting)) {
                return true;
            }

            $presence = $zoomService->getPresenceStatus();
            $latestStarted = $this->latestStartedMeetingForAccount($account);

            if ($this->isBusyPresence($presence) && $latestStarted && (int) $latestStarted->id === (int) $meeting->id) {
                return true;
            }

            $this->closeStaleMeeting($meeting, 'Zoom presence shows the meeting is no longer active');

            return false;
        } catch (\Throwable $e) {
            Log::warning('Unable to verify reusable Zoom meeting, using local status', [
                'meeting_id' => $meeting->id,
                'error' => $e->getMessage(),
            ]);

            return $meeting->status === 'started';
        }
    }

    public function closeStaleMeeting(ZoomMeeting $meeting, string $reason = 'Stale Zoom meeting'): void
    {
        if ($meeting->status !== 'started') {
            return;
        }

        $meeting->update([
            'status' => 'ended',
            'actual_end_time' => $meeting->actual_end_time ?: now(),
            'updated_at' => now(),
        ]);

        Log::info('Closed stale Zoom meeting after Zoom status check', [
            'meeting_id' => $meeting->id,
            'zoom_meeting_id' => $meeting->zoom_meeting_id,
            'zoom_account_id' => $meeting->zoom_account_id,
            'reason' => $reason,
        ]);
    }

    private function isAccountBusyByPresence(ZoomAccount $account, ZoomService $zoomService): bool
    {
        $presence = $zoomService->getPresenceStatus();

        Log::info('Zoom account presence status', [
            'zoom_account_id' => $account->id,
            'presence' => $presence,
        ]);

        if ($this->isBusyPresence($presence)) {
            return true;
        }

        $busy = false;

        foreach ($this->startedMeetingsForAccount($account) as $meeting) {
            if ($this->isMeetingWithinJoinGrace($meeting)) {
                $busy = true;
                continue;
            }

            $this->closeStaleMeeting($meeting, 'Zoom presence is no longer in a meeting');
        }

        return $busy;
    }

    private function reconcileStartedMeetings(ZoomAccount $account, ZoomService $zoomService, array $liveMeetings): bool
    {
        $liveIds = $this->liveMeetingIds($liveMeetings);
        $busy = count($liveIds) > 0;

        foreach ($this->startedMeetingsForAccount($account) as $meeting) {
            if (in_array((string) $meeting->zoom_meeting_id, $liveIds, true)) {
                $busy = true;
                continue;
            }

            try {
                $remote = $zoomService->findMeeting($meeting->zoom_meeting_id);
            } catch (\Throwable $e) {
                Log::warning('Could not confirm Zoom meeting status during reconcile', [
                    'meeting_id' => $meeting->id,
                    'error' => $e->getMessage(),
                ]);

                if ($this->isMeetingWithinJoinGrace($meeting)) {
                    $busy = true;
                    continue;
                }

                $this->closeStaleMeeting($meeting, 'Meeting is not in the live Zoom list');
                continue;
            }

            if ($this->isRemoteMeetingLive($remote) || $this->isRemoteMeetingWaitingInGrace($meeting, $remote)) {
                $busy = true;
                continue;
            }

            $this->closeStaleMeeting($meeting, 'Meeting is not live on Zoom');
        }

        return $busy;
    }

    private function startedMeetingsForAccount(ZoomAccount $account)
    {
        $teacherIds = $account->teachers()->pluck('id');

        return ZoomMeeting::query()
            ->where('status', 'started')
            ->where('created_at', '>', now()->subHours(8))
            ->where(function ($query) use ($account, $teacherIds) {
                $query->where('zoom_account_id', $account->id);

                if ($teacherIds->isNotEmpty()) {
                    $query->orWhere(function ($legacy) use ($teacherIds) {
                        $legacy->whereNull('zoom_account_id')
                            ->whereIn('created_by', $teacherIds);
                    });
                }
            })
            ->get();
    }

    private function hasLocalActiveMeeting(ZoomAccount $account): bool
    {
        return $this->startedMeetingsForAccount($account)
            ->contains(fn (ZoomMeeting $meeting) => $this->isLocallyActive($meeting));
    }

    private function isLocallyActive(ZoomMeeting $meeting): bool
    {
        return ZoomMeeting::query()
            ->whereKey($meeting->id)
            ->activeAndValid()
            ->exists();
    }

    private function accountForMeeting(ZoomMeeting $meeting): ?ZoomAccount
    {
        if ($meeting->zoom_account_id) {
            return ZoomAccount::find($meeting->zoom_account_id);
        }

        $creator = $meeting->created_by ? User::find($meeting->created_by) : null;

        return $creator?->zoom_account_id
            ? ZoomAccount::find($creator->zoom_account_id)
            : null;
    }

    private function liveMeetingIds(array $liveMeetings): array
    {
        return collect($liveMeetings)
            ->pluck('id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
    }

    private function isRemoteMeetingLive(?array $remote): bool
    {
        return is_array($remote) && (($remote['status'] ?? null) === 'started');
    }

    private function isRemoteMeetingWaitingInGrace(ZoomMeeting $meeting, ?array $remote): bool
    {
        if (!is_array($remote) || (($remote['status'] ?? null) !== 'waiting')) {
            return false;
        }

        return $this->isMeetingWithinJoinGrace($meeting);
    }

    private function isMeetingWithinJoinGrace(ZoomMeeting $meeting): bool
    {
        $startedAt = $meeting->actual_start_time ?: $meeting->start_time ?: $meeting->created_at;

        return $startedAt && $startedAt->gt(now()->subMinutes(self::JOIN_GRACE_MINUTES));
    }

    private function isBusyPresence(?string $presence): bool
    {
        return in_array((string) $presence, self::BUSY_PRESENCE_STATUSES, true);
    }

    private function latestStartedMeetingForAccount(ZoomAccount $account): ?ZoomMeeting
    {
        return $this->startedMeetingsForAccount($account)
            ->sortByDesc(function (ZoomMeeting $meeting) {
                return optional($meeting->actual_start_time ?: $meeting->start_time ?: $meeting->created_at)->timestamp ?? 0;
            })
            ->first();
    }
}
