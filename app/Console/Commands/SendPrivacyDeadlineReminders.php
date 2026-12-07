<?php

namespace App\Console\Commands;

use App\Services\PrivacyDeadlineService;
use Illuminate\Console\Command;

class SendPrivacyDeadlineReminders extends Command
{
    protected $signature = 'privacy:send-deadline-reminders';

    protected $description = 'Remind owners about breach notifications, data subject request due dates and processing activity reviews.';

    public function handle(PrivacyDeadlineService $service): int
    {
        $sent = $service->sendReminders();

        $this->info(sprintf(
            'Sent %d breach, %d subject request and %d processing review reminder(s).',
            $sent['breaches'], $sent['subject_requests'], $sent['processing_activities'],
        ));

        return self::SUCCESS;
    }
}
