<?php

namespace Database\Seeders;

use App\Models\DataBreach;
use App\Models\DataSubjectRequest;
use App\Models\ProcessingActivity;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Sample data for the breach register, data subject requests and processing register, so the pages
 * can be seen with realistic content in every status and deadline state.
 *
 *   php artisan db:seed --class=PrivacyRegistersDemoSeeder
 *
 * Seeds one organisation: PRIVACY_DEMO_TENANT_ID if set, otherwise the organisation that already has
 * a processing activity, otherwise the first active organisation with users. Each register is skipped
 * when the organisation already has records in it, so running this twice does not duplicate anything.
 */
class PrivacyRegistersDemoSeeder extends Seeder
{
    private Tenant $tenant;

    private ?User $admin = null;

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Refusing to seed demo data in production.');

            return;
        }

        $this->tenant = $this->chooseTenant();
        $this->admin = User::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->role('company_admin')->first()
            ?? User::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->first();

        $this->command?->info(sprintf('Seeding privacy registers for "%s" (tenant %d).', $this->tenant->name, $this->tenant->id));

        $this->breaches();
        $this->subjectRequests();
        $this->processingActivities();
    }

    private function chooseTenant(): Tenant
    {
        $id = env('PRIVACY_DEMO_TENANT_ID') ?: ProcessingActivity::withoutGlobalScopes()->latest('id')->value('tenant_id');
        $tenant = $id ? Tenant::withoutGlobalScopes()->find($id) : null;

        return $tenant ?? Tenant::withoutGlobalScopes()->whereHas('users')->orderBy('id')->firstOrFail();
    }

    private function reference(string $model, string $prefix): string
    {
        $count = $model::withoutGlobalScopes()->withTrashed()->where('tenant_id', $this->tenant->id)->count();

        return sprintf('%s-%s-%03d', $prefix, now()->format('Y'), $count + 1);
    }

    /** @param  array<int, array{0: CarbonInterface, 1: string, 2: ?string}>  $events */
    private function events(Model $record, array $events): void
    {
        foreach ($events as [$at, $action, $notes]) {
            $record->events()->create([
                'user_id' => $this->admin?->id,
                'action' => $action,
                'notes' => $notes,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }

    /* ---------------- Breaches ---------------- */

    private function breaches(): void
    {
        if (DataBreach::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->exists()) {
            $this->command?->line('  Breaches: already has records, skipped.');

            return;
        }

        $rows = [
            // Open, regulator clock still running (about 4 hours left).
            [
                'title' => 'Payroll spreadsheet emailed to the wrong supplier',
                'discovered' => now()->subHours(20), 'status' => 'open', 'cause' => 'misdirected',
                'types' => ['confidentiality'], 'data' => ['Identity details', 'Financial details', 'National ID or passport'],
                'special' => false, 'affected' => 142, 'risk' => 'high',
                'description' => "The March payroll export was attached to an email meant for the auditors and sent to a supplier with a similar address. The supplier replied at 14:10 to say they had received it.",
                'containment' => "Recall request sent. Supplier asked in writing to delete the email and attachment and confirm. IT is checking the mail logs for earlier misdirected messages.",
                'owner' => true,
                'extra' => [],
                'events' => [
                    [now()->subHours(20), 'logged', 'Discovered '.now()->subHours(20)->toDayDateTimeString()],
                    [now()->subHours(18), 'updated', null],
                ],
            ],
            // Open and past the deadline.
            [
                'title' => 'Ransomware on the Bulawayo branch file server',
                'discovered' => now()->subHours(31), 'status' => 'open', 'cause' => 'cyber_attack',
                'types' => ['confidentiality', 'availability'], 'data' => ['Identity details', 'Contact details', 'Health'],
                'special' => true, 'affected' => 1280, 'risk' => 'high',
                'description' => 'Files on the branch server were encrypted overnight and a ransom note was left. Customer appointment and prescription records were stored on that server.',
                'containment' => 'Server isolated from the network. Restoring from the previous night\'s backup. Forensic review requested from the IT provider.',
                'owner' => false,
                'extra' => ['regulator_notification_required' => true],
                'events' => [
                    [now()->subHours(31), 'logged', 'Discovered '.now()->subHours(31)->toDayDateTimeString()],
                    [now()->subHours(29), 'updated', null],
                ],
            ],
            // Contained, regulator and customers told.
            [
                'title' => 'Laptop with HR files stolen from a staff vehicle',
                'discovered' => now()->subDays(6), 'status' => 'contained', 'cause' => 'lost_device',
                'types' => ['confidentiality'], 'data' => ['Identity details', 'Employment details', 'Contact details'],
                'special' => false, 'affected' => 38, 'risk' => 'medium',
                'description' => 'An HR officer\'s laptop was taken from a parked car in Avondale. The device had full-disk encryption, but a spreadsheet of staff contact details was also in the synced downloads folder.',
                'containment' => 'Police report filed (RRB 4417823). Remote wipe issued and confirmed. Passwords reset for the officer\'s accounts.',
                'owner' => true,
                'extra' => [
                    'regulator_notification_required' => true, 'regulator_notified_at' => now()->subDays(5)->setTime(9, 30),
                    'regulator_reference' => 'POTRAZ/DP/2026/0412', 'subjects_notification_required' => true,
                    'subjects_notified_at' => now()->subDays(4)->setTime(11, 0), 'contained_at' => now()->subDays(5)->setTime(16, 0),
                ],
                'events' => [
                    [now()->subDays(6), 'logged', 'Discovered '.now()->subDays(6)->toDayDateTimeString()],
                    [now()->subDays(5)->setTime(9, 30), 'regulator_notified', 'Notified '.now()->subDays(5)->setTime(9, 30)->toDayDateTimeString().' · Ref POTRAZ/DP/2026/0412'],
                    [now()->subDays(5)->setTime(16, 0), 'contain', null],
                ],
            ],
            // Open; regulator ruled out, people to be told.
            [
                'title' => 'Newsletter sent with every recipient visible in CC',
                'discovered' => now()->subDays(1)->subHours(3), 'status' => 'open', 'cause' => 'misdirected',
                'types' => ['confidentiality'], 'data' => ['Contact details'],
                'special' => false, 'affected' => 63, 'risk' => 'low',
                'description' => 'A promotional email went out using CC instead of BCC. Only names and email addresses were exposed.',
                'containment' => 'Apology sent to all recipients. Marketing staff retrained on BCC and the mailing tool.',
                'owner' => true,
                'extra' => [
                    'regulator_notification_required' => false,
                    'notification_decision_reason' => 'Email addresses only, no sensitive data, 63 people, low risk of harm. Recorded in the internal log.',
                    'subjects_notification_required' => true,
                ],
                'events' => [
                    [now()->subDays(1)->subHours(3), 'logged', 'Discovered '.now()->subDays(1)->subHours(3)->toDayDateTimeString()],
                    [now()->subDays(1), 'updated', null],
                ],
            ],
            // Closed.
            [
                'title' => 'Patient appointment list left on the reception counter',
                'discovered' => now()->subDays(32), 'status' => 'closed', 'cause' => 'unauthorised_access',
                'types' => ['confidentiality'], 'data' => ['Identity details', 'Health'],
                'special' => true, 'affected' => 11, 'risk' => 'low',
                'description' => 'A printed list of next-day appointments was left on the counter and seen by a walk-in customer before it was collected.',
                'containment' => 'List retrieved within minutes. Customer confirmed they had not copied it.',
                'owner' => true,
                'extra' => [
                    'regulator_notification_required' => false,
                    'notification_decision_reason' => 'Contained within minutes, one unrelated viewer, no copy made. No realistic risk to the 11 patients listed.',
                    'subjects_notification_required' => false,
                    'contained_at' => now()->subDays(32)->setTime(10, 15), 'closed_at' => now()->subDays(30)->setTime(15, 0),
                    'closure_notes' => 'Appointment lists are now shown on screen only. Reception staff briefed and the clean-desk rule added to the induction.',
                ],
                'events' => [
                    [now()->subDays(32), 'logged', 'Discovered '.now()->subDays(32)->toDayDateTimeString()],
                    [now()->subDays(32)->setTime(10, 15), 'contain', null],
                    [now()->subDays(30)->setTime(15, 0), 'close', 'Appointment lists are now shown on screen only. Reception staff briefed and the clean-desk rule added to the induction.'],
                ],
            ],
        ];

        foreach ($rows as $row) {
            $breach = DataBreach::create([
                'tenant_id' => $this->tenant->id,
                'created_by' => $this->admin?->id,
                'owner_id' => $row['owner'] ? $this->admin?->id : null,
                'reference' => $this->reference(DataBreach::class, 'BR'),
                'title' => $row['title'],
                'status' => $row['status'],
                'discovered_at' => $row['discovered'],
                'occurred_at' => $row['discovered']->copy()->subHours(2),
                'description' => $row['description'],
                'cause' => $row['cause'],
                'breach_types' => $row['types'],
                'data_categories' => $row['data'],
                'special_categories' => $row['special'],
                'individuals_affected' => $row['affected'],
                'risk_level' => $row['risk'],
                'containment_actions' => $row['containment'],
                'created_at' => $row['discovered'],
                'updated_at' => $row['discovered'],
                ...$row['extra'],
            ]);
            $this->events($breach, $row['events']);
        }

        $this->command?->line('  Breaches: 5 added.');
    }

    /* ---------------- Data subject requests ---------------- */

    private function subjectRequests(): void
    {
        if (DataSubjectRequest::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->exists()) {
            $this->command?->line('  Subject requests: already has records, skipped.');

            return;
        }

        $days = (int) config('privacy_registers.subject_requests.response_days');
        $rows = [
            // Just arrived.
            [
                'name' => 'Tendai Moyo', 'email' => 'tendai.moyo@example.co.zw', 'phone' => '+263 77 412 8830', 'type' => 'access', 'channel' => 'email',
                'received' => now()->subDays(2), 'status' => 'received', 'owner' => true,
                'details' => 'Asked for a copy of all the personal data held about them, including eye test results from 2024 and 2025.',
            ],
            // In progress, due this week.
            [
                'name' => 'Rudo Chikore', 'email' => 'rudo.chikore@example.co.zw', 'phone' => null, 'type' => 'correction', 'channel' => 'in_person',
                'received' => now()->subDays($days - 6), 'status' => 'in_progress', 'owner' => true, 'verified' => 'National ID checked at the Westgate branch',
                'details' => 'Her surname and date of birth are wrong on the customer record, which has caused insurance claims to be rejected.',
            ],
            // In progress and overdue.
            [
                'name' => 'Farai Ncube', 'email' => 'farai.ncube@example.com', 'phone' => '+263 71 990 2204', 'type' => 'deletion', 'channel' => 'website',
                'received' => now()->subDays($days + 10), 'status' => 'in_progress', 'owner' => false, 'verified' => 'Matched to the email address on the customer account',
                'details' => 'Wants their account, purchase history and marketing profile deleted. Says they have not shopped with the company for three years.',
            ],
            // Made on behalf of a child.
            [
                'name' => 'Nyasha Dube (parent of Kuda Dube)', 'email' => 'nyasha.dube@example.co.zw', 'phone' => '+263 78 220 1145', 'type' => 'access', 'channel' => 'letter',
                'received' => now()->subDays(9), 'status' => 'in_progress', 'owner' => true, 'verified' => 'Parent\'s ID and the child\'s birth certificate checked', 'behalf' => true,
                'details' => 'Requested the records held for their 9-year-old son, including the school screening results shared with the clinic.',
            ],
            // Completed.
            [
                'name' => 'Blessing Mutasa', 'email' => 'blessing.mutasa@example.co.zw', 'phone' => null, 'type' => 'access', 'channel' => 'email',
                'received' => now()->subDays(24), 'status' => 'completed', 'owner' => true, 'verified' => 'National ID checked in person',
                'responded' => now()->subDays(11), 'outcome' => 'Sent a copy of the customer file and eye test history by encrypted email on the due date minus 11 days. Explained who the data is shared with and how long each record is kept.',
                'details' => 'Wanted to know what data is held and who it is shared with.',
            ],
            // Refused.
            [
                'name' => 'Simba Marufu', 'email' => 'simba.marufu@example.com', 'phone' => null, 'type' => 'deletion', 'channel' => 'email',
                'received' => now()->subDays(36), 'status' => 'refused', 'owner' => true, 'verified' => 'Matched to the email address on the customer account',
                'responded' => now()->subDays(22),
                'refusal' => 'Prescription and dispensing records must be kept for at least 7 years under the optical practice regulations. The customer was told which records were kept and why, that marketing data was deleted, and that they can complain to the Data Protection Authority.',
                'details' => 'Asked for everything to be deleted after moving abroad.',
            ],
            // Withdrawn.
            [
                'name' => 'Tapiwa Gumbo', 'email' => null, 'phone' => '+263 77 301 5567', 'type' => 'objection', 'channel' => 'phone',
                'received' => now()->subDays(15), 'status' => 'withdrawn', 'owner' => false,
                'details' => 'Objected to promotional SMS messages, then phoned back to say it was sorted after the number was removed from the list.',
            ],
        ];

        foreach ($rows as $row) {
            $received = $row['received']->copy()->startOfDay();
            $verified = isset($row['verified']);
            $dsr = DataSubjectRequest::create([
                'tenant_id' => $this->tenant->id,
                'created_by' => $this->admin?->id,
                'owner_id' => $row['owner'] ? $this->admin?->id : null,
                'reference' => $this->reference(DataSubjectRequest::class, 'DSR'),
                'status' => $row['status'],
                'request_type' => $row['type'],
                'channel' => $row['channel'],
                'requester_name' => $row['name'],
                'requester_email' => $row['email'],
                'requester_phone' => $row['phone'],
                'on_behalf_of_someone' => $row['behalf'] ?? false,
                'details' => $row['details'],
                'received_at' => $received->toDateString(),
                'due_at' => $received->copy()->addDays($days)->toDateString(),
                'identity_verified_at' => $verified ? $received->copy()->addDays(1)->setTime(10, 0) : null,
                'identity_method' => $row['verified'] ?? null,
                'outcome' => $row['outcome'] ?? null,
                'refusal_reason' => $row['refusal'] ?? null,
                'responded_at' => $row['responded'] ?? null,
                'created_at' => $received->copy()->setTime(9, 0),
                'updated_at' => $received->copy()->setTime(9, 0),
            ]);

            $events = [[$received->copy()->setTime(9, 0), 'logged', 'Response due '.$dsr->due_at->toFormattedDateString()]];
            if ($verified) {
                $events[] = [$received->copy()->addDays(1)->setTime(10, 0), 'verify_identity', $row['verified']];
            }
            if ($row['status'] === 'completed') {
                $events[] = [$row['responded'], 'complete', $row['outcome']];
            } elseif ($row['status'] === 'refused') {
                $events[] = [$row['responded'], 'refuse', $row['refusal']];
            } elseif ($row['status'] === 'withdrawn') {
                $events[] = [$received->copy()->addDays(3)->setTime(14, 0), 'withdraw', 'Customer phoned to say the issue was resolved.'];
            }
            $this->events($dsr, $events);
        }

        $this->command?->line('  Subject requests: 7 added.');
    }

    /* ---------------- Processing activities ---------------- */

    private function processingActivities(): void
    {
        if (ProcessingActivity::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count() >= 3) {
            $this->command?->line('  Processing activities: already has several records, skipped.');

            return;
        }

        $review = (int) config('privacy_registers.processing.review_months');
        $rows = [
            [
                'name' => 'Patient eye test records', 'status' => 'active', 'reviewed' => now()->subMonths(3),
                'purpose' => 'Recording eye test results and prescriptions so each patient receives the correct lenses and follow-up care.',
                'basis' => 'contract', 'subjects' => ['Patients', 'Children'],
                'data' => ['Identity details', 'Contact details', 'National ID or passport'], 'special' => ['Health'],
                'systems' => 'Practice management system (cloud), paper backup cards at each branch.',
                'recipients' => 'Treating optometrists, dispensing staff, referring doctors with the patient\'s consent.',
                'processors' => 'Practice management software vendor (data processing agreement signed).',
                'retention' => '7 years after the last visit (children: until age 25)',
                'disposal' => 'Electronic records deleted by the vendor on request; paper cards shredded on site.',
                'security' => 'Role-based access, encrypted at rest, two-factor sign-in, branch lockable cabinets.',
                'transfer' => ['countries' => 'Ireland', 'safeguards' => 'Standard contractual clauses in the vendor agreement; data hosted in an EU region.'],
            ],
            [
                'name' => 'Customer orders and dispensing', 'status' => 'active', 'reviewed' => now()->subMonths(5),
                'purpose' => 'Taking and fulfilling orders for glasses and contact lenses, and handling warranty claims.',
                'basis' => 'contract', 'subjects' => ['Customers'],
                'data' => ['Identity details', 'Contact details', 'Financial details'], 'special' => [],
                'systems' => 'Point-of-sale system, supplier ordering portals.',
                'recipients' => 'Lens laboratories, courier companies.',
                'processors' => 'POS provider, two lens laboratories (agreements in place).',
                'retention' => '7 years for tax reasons', 'disposal' => 'Annual purge of records past retention.',
                'security' => 'Role-based access, daily encrypted backups.', 'transfer' => null,
            ],
            [
                'name' => 'Staff recruitment', 'status' => 'active', 'reviewed' => now()->subMonths($review + 1), 'overdue' => true,
                'purpose' => 'Receiving and assessing job applications, and hiring staff.',
                'basis' => 'legitimate_interests', 'subjects' => ['Job applicants'],
                'data' => ['Identity details', 'Contact details', 'Employment details'], 'special' => [],
                'systems' => 'HR mailbox and a shared drive folder per vacancy.',
                'recipients' => 'Hiring managers and the HR officer.', 'processors' => 'None',
                'retention' => '6 months after the vacancy closes unless the applicant agrees to be kept on file',
                'disposal' => 'HR deletes the folder and mailbox messages every quarter.',
                'security' => 'Restricted shared folder, mailbox permissions reviewed twice a year.', 'transfer' => null,
            ],
            [
                'name' => 'Store CCTV', 'status' => 'active', 'reviewed' => now()->subMonths(2),
                'purpose' => 'Preventing and investigating theft and keeping staff and customers safe.',
                'basis' => 'legitimate_interests', 'subjects' => ['Customers', 'Employees', 'Members of the public'],
                'data' => ['Images or CCTV'], 'special' => [],
                'systems' => 'On-site recorders at each branch.', 'recipients' => 'Security manager; the police when requested with a valid request.',
                'processors' => 'Security installer (maintenance access only).',
                'retention' => '30 days', 'disposal' => 'Automatic overwrite after 30 days.',
                'security' => 'Recorders in a locked room, access logged.', 'transfer' => null,
            ],
            [
                'name' => 'Website and online appointment booking', 'status' => 'active', 'reviewed' => now()->subMonths(8),
                'purpose' => 'Letting customers book eye tests online and manage their appointments.',
                'basis' => 'consent', 'subjects' => ['Customers', 'Website visitors'],
                'data' => ['Identity details', 'Contact details', 'Online identifiers'], 'special' => [],
                'systems' => 'Website hosted by a cloud provider; booking plug-in.',
                'recipients' => 'Reception staff at the chosen branch.', 'processors' => 'Hosting provider and booking plug-in vendor.',
                'retention' => '2 years after the last booking', 'disposal' => 'Booking plug-in purge job each January.',
                'security' => 'HTTPS everywhere, web application firewall, monthly patching.',
                'transfer' => ['countries' => 'South Africa, Ireland', 'safeguards' => 'Hosting agreement with data protection clauses; transfers disclosed in the privacy notice.'],
            ],
            [
                'name' => 'Marketing newsletter', 'status' => 'active', 'reviewed' => now()->subMonths($review)->addDays(20),
                'purpose' => 'Sending offers and eye-health tips to customers who asked for them.',
                'basis' => 'consent', 'subjects' => ['Customers', 'Prospective customers'],
                'data' => ['Contact details', 'Online identifiers'], 'special' => [],
                'systems' => 'Email marketing platform.', 'recipients' => 'Marketing team.',
                'processors' => 'Email marketing platform vendor.',
                'retention' => 'Until the person unsubscribes, or 3 years of no engagement',
                'disposal' => 'Platform removes unsubscribed contacts after 30 days.',
                'security' => 'Two-factor sign-in, export rights limited to marketing lead.',
                'transfer' => ['countries' => 'United States', 'safeguards' => 'Vendor is certified under a recognised transfer framework; contract includes data protection terms.'],
            ],
            [
                'name' => 'Medical aid claims', 'status' => 'active', 'reviewed' => now()->subMonths(4),
                'purpose' => 'Submitting claims to medical aid societies for patients who choose to claim.',
                'basis' => 'consent', 'subjects' => ['Patients'],
                'data' => ['Identity details', 'Financial details'], 'special' => ['Health'],
                'systems' => 'Practice management system and the aid societies\' claim portals.',
                'recipients' => 'Medical aid societies and claims clearing houses.', 'processors' => 'Claims clearing house.',
                'retention' => '7 years', 'disposal' => 'Deleted with the patient file after 7 years.',
                'security' => 'Claims staff only, portal logins held in a password manager.', 'transfer' => null,
            ],
            // Draft, still being written up.
            [
                'name' => 'Loyalty programme', 'status' => 'draft',
                'purpose' => 'Rewarding repeat customers with discounts.', 'basis' => null, 'subjects' => ['Customers'],
                'data' => ['Identity details', 'Contact details'], 'special' => [],
                'systems' => 'To be confirmed with the vendor.', 'recipients' => null, 'processors' => null,
                'retention' => null, 'disposal' => null, 'security' => null, 'transfer' => null,
            ],
            // Retired.
            [
                'name' => 'Paper customer cards (legacy)', 'status' => 'retired',
                'purpose' => 'Handwritten customer record cards used before the practice management system.',
                'basis' => 'contract', 'subjects' => ['Customers'],
                'data' => ['Identity details', 'Contact details'], 'special' => ['Health'],
                'systems' => 'Filing cabinets at the head office.', 'recipients' => 'None', 'processors' => 'None',
                'retention' => 'Until digitised and verified', 'disposal' => 'Shredded after digitising in March.',
                'security' => 'Locked cabinets.', 'transfer' => null,
            ],
        ];

        foreach ($rows as $row) {
            $active = $row['status'] === 'active';
            $reviewed = $row['reviewed'] ?? null;
            $activity = ProcessingActivity::create([
                'tenant_id' => $this->tenant->id,
                'created_by' => $this->admin?->id,
                'owner_id' => $this->admin?->id,
                'reference' => $this->reference(ProcessingActivity::class, 'PA'),
                'name' => $row['name'],
                'status' => $row['status'],
                'purpose' => $row['purpose'],
                'lawful_bases' => [$row['basis']],
                'subject_categories' => $row['subjects'],
                'data_categories' => $row['data'],
                'special_categories' => $row['special'] ?: null,
                'systems' => $row['systems'],
                'recipients' => $row['recipients'],
                'processors' => $row['processors'],
                'cross_border_transfer' => (bool) $row['transfer'],
                'transfer_countries' => $row['transfer']['countries'] ?? null,
                'transfer_safeguards' => $row['transfer']['safeguards'] ?? null,
                'retention_period' => $row['retention'],
                'disposal_method' => $row['disposal'],
                'security_measures' => $row['security'],
                'last_reviewed_at' => $active ? $reviewed->toDateString() : null,
                'next_review_at' => $active ? $reviewed->copy()->addMonths($review)->toDateString() : null,
                'created_at' => ($reviewed ?? now()->subDays(3))->copy()->subMonths($active ? 1 : 0),
                'updated_at' => $reviewed ?? now()->subDays(3),
            ]);

            $events = [[$activity->created_at, 'created', null]];
            if ($active) {
                $events[] = [$activity->created_at->copy()->addDay(), 'activate', null];
            } elseif ($row['status'] === 'retired') {
                $events[] = [now()->subMonths(2), 'retire', 'Digitised and verified; the paper cards were shredded.'];
            }
            $this->events($activity, $events);
        }

        $this->command?->line('  Processing activities: 9 added.');
    }
}
