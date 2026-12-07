<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\DataBreach;
use App\Models\DataSubjectRequest;
use App\Models\ProcessingActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Reminds owners (or the organisation's company admins when nobody owns the record) about
 * privacy deadlines: breach notifications to the regulator, data subject request due dates and
 * processing activity reviews. Each record is reminded at most once per interval.
 */
class PrivacyDeadlineService
{
    public function __construct(private AppNotificationService $notifications) {}

    /** @return array{breaches: int, subject_requests: int, processing_activities: int} */
    public function sendReminders(): array
    {
        return [
            'breaches' => $this->breaches(),
            'subject_requests' => $this->subjectRequests(),
            'processing_activities' => $this->processingActivities(),
        ];
    }

    private function breaches(): int
    {
        $interval = (int) config('privacy_registers.breaches.reminder_interval_hours');
        $sent = 0;

        DataBreach::withoutGlobalScopes()->whereNull('deleted_at')->notificationOutstanding()
            ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<=', now()->subHours($interval)))
            ->get()
            ->each(function (DataBreach $breach) use (&$sent) {
                $deadline = $breach->notificationDeadline();
                $message = $deadline->isPast()
                    ? sprintf('%s: the regulator notification deadline passed %s. Notify the Data Protection Authority or record why it is not required.', $breach->reference, $deadline->diffForHumans())
                    : sprintf('%s: notify the Data Protection Authority %s (%s), or record why it is not required.', $breach->reference, $deadline->diffForHumans(), $deadline->toDayDateTimeString().' UTC');

                $sent += $this->notify($breach, 'breach_notification_due', 'Breach notification due', $message, '/breaches/'.$breach->id, true);
            });

        return $sent;
    }

    private function subjectRequests(): int
    {
        $soon = now()->addDays((int) config('privacy_registers.subject_requests.reminder_days_before'))->toDateString();
        $sent = 0;

        DataSubjectRequest::withoutGlobalScopes()->whereNull('deleted_at')->open()
            ->whereDate('due_at', '<=', $soon)
            ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhereDate('last_reminded_at', '<', today()))
            ->get()
            ->each(function (DataSubjectRequest $request) use (&$sent) {
                $overdue = $request->overdue();
                $message = $overdue
                    ? sprintf('%s from %s was due on %s and is still open.', $request->reference, $request->requester_name, $request->due_at->toFormattedDateString())
                    : sprintf('%s from %s is due on %s.', $request->reference, $request->requester_name, $request->due_at->toFormattedDateString());

                $sent += $this->notify($request, 'subject_request_due', $overdue ? 'Data subject request overdue' : 'Data subject request due soon', $message, '/subject-requests/'.$request->id, $overdue);
            });

        return $sent;
    }

    private function processingActivities(): int
    {
        $sent = 0;

        ProcessingActivity::withoutGlobalScopes()->whereNull('deleted_at')->where('status', 'active')
            ->whereDate('next_review_at', '<=', today())
            ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<=', now()->subDays(7)))
            ->get()
            ->each(function (ProcessingActivity $activity) use (&$sent) {
                $message = sprintf('%s %s was due for review on %s. Check the details are still accurate and record the review.', $activity->reference, $activity->name, $activity->next_review_at->toFormattedDateString());

                $sent += $this->notify($activity, 'processing_review_due', 'Processing activity review due', $message, '/processing-activities/'.$activity->id, false);
            });

        return $sent;
    }

    private function notify(Model $record, string $type, string $title, string $message, string $url, bool $mail): int
    {
        $recipients = $this->recipients($record);
        foreach ($recipients as $user) {
            $this->notifications->sendToUser($user, $type, $title, $message, $url, ['record' => $record->reference], $mail, null, 'Open record');
        }
        // Mark as reminded even with nobody to notify, so the command does not retry every run.
        $record->forceFill(['last_reminded_at' => now()])->saveQuietly();

        return $recipients->count();
    }

    /** The owner if they are active, otherwise the organisation's active company admins. */
    private function recipients(Model $record): Collection
    {
        $owner = $record->owner_id ? User::query()->find($record->owner_id) : null;
        if ($owner && $owner->status === UserStatus::Active) {
            return collect([$owner]);
        }

        return User::role('company_admin')
            ->where('tenant_id', $record->tenant_id)
            ->where('status', UserStatus::Active->value)
            ->get();
    }
}
