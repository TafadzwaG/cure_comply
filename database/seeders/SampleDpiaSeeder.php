<?php

namespace Database\Seeders;

use App\Models\Dpia;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DpiaFormService;
use App\Services\DpiaRiskService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample DPIAs for demos: one fully completed assessment with a risk register for
 * each active workspace, alternating between two scenarios. Safe to run again: a
 * workspace that already has the sample is skipped.
 *
 *   php artisan db:seed --class=SampleDpiaSeeder --force
 */
class SampleDpiaSeeder extends Seeder
{
    /** Seed both scenarios in every workspace instead of alternating (the full demo does this). */
    public bool $bothScenarios = false;

    public function run(): void
    {
        $tenants = Tenant::query()->where('status', 'active')->orderBy('id')->get();
        $reviewer = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->orderBy('id')->first();

        foreach ($tenants as $index => $tenant) {
            $scenarios = $this->bothScenarios
                ? [$this->biometricClocking($tenant->name), $this->clinicRecords($tenant->name)]
                : [$index % 2 === 0 ? $this->biometricClocking($tenant->name) : $this->clinicRecords($tenant->name)];

            foreach ($scenarios as $scenario) {
                if (Dpia::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('title', $scenario['title'])->exists()) {
                    $this->command?->line("Skipped {$tenant->name}: \"{$scenario['title']}\" already exists.");

                    continue;
                }

                $dpia = $this->create($tenant, $scenario, $reviewer);
                $this->command?->info("Seeded {$dpia->reference} \"{$dpia->title}\" for {$tenant->name}.");
            }
        }
    }

    protected function create(Tenant $tenant, array $scenario, ?User $reviewer): Dpia
    {
        // The workspace's company admin owns the sample, else its first user.
        $owner = User::query()->where('tenant_id', $tenant->id)->whereHas('roles', fn ($q) => $q->where('name', 'company_admin'))->orderBy('id')->first()
            ?? User::query()->where('tenant_id', $tenant->id)->orderBy('id')->first();

        return DB::transaction(function () use ($tenant, $scenario, $owner, $reviewer) {
            $sequence = Dpia::withoutGlobalScopes()->where('tenant_id', $tenant->id)->lockForUpdate()->count() + 1;
            $approved = $scenario['status'] === 'approved';
            $started = now()->subDays($approved ? 30 : 12);

            $dpia = new Dpia([
                'tenant_id' => $tenant->id,
                'created_by' => $owner?->id,
                'owner_id' => $owner?->id,
                'reference' => sprintf('DPIA-%s-%03d', now()->format('Y'), $sequence),
                'title' => $scenario['title'],
                'status' => $scenario['status'],
                'template_version' => config('dpia.template_version'),
                'screening' => app(DpiaFormService::class)->normalizeScreening($scenario['screening']),
                'screening_outcome' => 'required',
                'screening_justification' => $scenario['screening_justification'],
                'data' => app(DpiaFormService::class)->normalize($scenario['data']),
                'reviewed_by' => $approved ? $reviewer?->id : null,
                'reviewed_at' => $approved ? now()->subDays(3) : null,
                'approved_at' => $approved ? now()->subDays(3) : null,
                'next_review_at' => $approved ? now()->subDays(3)->addYear()->toDateString() : null,
            ]);
            $dpia->created_at = $started;
            $dpia->save();

            foreach ($scenario['risks'] as $order => $risk) {
                $dpia->risks()->create($risk + ['sort_order' => $order]);
            }

            app(DpiaRiskService::class)->refreshLevels($dpia);
            $dpia->save();

            $timeline = [['created', null, $started], ['screened', $scenario['screening_justification'], $started->copy()->addHour()]];
            $timeline[] = ['send_review', 'Ready for DPO review.', now()->subDays($approved ? 5 : 2)];
            if ($approved) {
                $timeline[] = ['approve', 'Approved subject to the measures in the risk register.', now()->subDays(3)];
            }

            foreach ($timeline as [$action, $notes, $at]) {
                $event = $dpia->events()->make([
                    'user_id' => in_array($action, ['approve'], true) ? $reviewer?->id : $owner?->id,
                    'action' => $action,
                    'notes' => $notes,
                ]);
                $event->created_at = $event->updated_at = $at;
                $event->save();
            }

            return $dpia;
        });
    }

    /** Approved: biometric time and attendance for estate and mill staff. */
    protected function biometricClocking(string $organisation): array
    {
        return [
            'title' => 'Biometric clock-in for estate and mill workers',
            'status' => 'approved',
            'screening' => ['sensitive_data' => 'yes', 'large_scale' => 'yes', 'systematic_monitoring' => 'yes', 'new_technology' => 'yes', 'cross_border' => 'yes', 'vulnerable_people' => 'yes'],
            'screening_justification' => 'Fingerprint templates are biometric (sensitive) data, collected from several thousand employees in a dependent relationship, with attendance monitored daily and the vendor platform hosted outside Zimbabwe.',
            'data' => [
                'system_name' => 'TimeTrack Pro biometric terminals with the vendor cloud portal, integrated with the payroll system',
                'processing_nature' => "Employees enrol a fingerprint at HR in person after reading the biometric notice. Terminals at the mill, workshops and field sections convert the fingerprint into an encrypted template; no fingerprint images are kept. Clock events (employee number, terminal, time) sync every 15 minutes over a private APN to the vendor portal and are exported nightly to payroll. {$organisation} HR and the vendor's support team are the only parties with portal access.",
                'processing_scope' => 'About 6,500 permanent and seasonal employees across the estates and the mill, with up to four clock events per shift. Templates are deleted within 30 days of exit; attendance records are kept for 6 years for payroll and labour purposes.',
                'purpose' => 'Accurate attendance and overtime for payroll, removal of buddy-clocking, and site head-counts for emergency evacuation.',
                'data_subjects' => 'Permanent, contract and seasonal employees, and supervisors who approve timesheets.',
                'data_types' => 'Name, employee number, department, section, shift pattern, fingerprint template, clock-in and clock-out times, terminal location.',
                'sensitive_data' => 'Yes',
                'sensitive_safeguards' => 'Templates are hashed on the terminal and encrypted (AES-256) at rest; they cannot be reverse-engineered into a fingerprint. A PIN-plus-card fallback is offered to anyone who objects or cannot enrol.',
                'automated_decisions' => 'No',
                'lawful_grounds' => ['Contractual necessity', 'Legal obligation', 'Consent of data subject'],
                'legal_mandate' => 'Labour Act [Chapter 28:01] record-keeping duties and the employment contract (hours of work and remuneration). Biometric processing relies on written consent under the CDPA.',
                'necessity' => 'Card systems were abused through buddy-clocking at remote sections. Templates (not images) are the least intrusive biometric option, and the PIN fallback keeps the system voluntary.',
                'transparency' => 'Yes',
                'consent_evidence' => 'Signed biometric consent forms are scanned to each employee file; withdrawals are logged by HR and the template is deleted the same week.',
                'stored_in_zimbabwe' => 'Partial',
                'storage_locations' => 'Terminals and the payroll export stay on site in Zimbabwe; the vendor portal is hosted in a Johannesburg data centre.',
                'transfer_mechanism' => 'Yes',
                'transfer_detail' => 'South Africa has comparable protection (POPIA). The vendor DPA includes CDPA transfer clauses, encryption in transit and at rest, and audit rights.',
                'retention_rules' => 'Templates: deleted within 30 days of exit or consent withdrawal. Attendance records: 6 years, then purged by a scheduled job. Paper timesheets: 6 years in the HR archive, then shredded.',
                'backups' => 'Vendor backups are encrypted and kept for 35 days; deleted templates age out of backups within that period.',
                'deletion_methods' => 'Automated purge in the portal with a deletion log; certified shredding for paper records.',
                'role_based_access' => 'Yes',
                'access_logging' => 'Yes',
                'technical_measures' => 'TLS 1.2+ in transit, AES-256 at rest, MFA on the admin portal, terminals on an isolated VLAN, quarterly vendor penetration-test reports.',
                'organisational_measures' => 'Biometric data policy, annual privacy training for HR and supervisors, quarterly access reviews, DPIA review every year.',
                'shares_with_third_parties' => 'Yes',
                'third_party_list' => 'TimeTrack Pro (Pty) Ltd: hosting and support of the portal. Payroll bureau: receives clock totals only, never templates.',
                'dpas_in_place' => 'Yes',
                'controller_processor_contracts' => 'Yes',
                'service_levels' => 'Yes',
                'potraz_authorised' => 'Yes',
                'contractual_measures' => 'DPA with 24-hour breach notification, sub-processor approval and deletion on termination; CDPA compliance undertaking from the vendor.',
                'access_requests' => 'Yes',
                'correction_deletion' => 'Yes',
                'dsar_channel' => 'Yes',
                'dsar_detail' => 'Requests go to the Data Protection Officer by email or through HR; acknowledged within 3 days and answered within 30 days.',
                'breach_plan' => 'Yes',
                'threat_alerting' => 'Yes',
                'unauthorised_access_detection' => 'Yes',
                'breach_notification' => 'Yes',
                'stakeholders_consulted' => 'HR, IT, payroll, the vendor, the workers committee and the Data Protection Officer.',
                'dpo_advice' => 'Proceed with the PIN fallback available to everyone and the 30-day template deletion enforced and tested.',
                'conclusion' => 'The processing can go ahead. With the safeguards above the residual risk is Medium, which is acceptable. Review after twelve months or if the vendor or hosting changes.',
            ],
            'risks' => [
                ['title' => 'Biometric templates exposed through the vendor cloud', 'impact_on_individuals' => 'Fingerprints cannot be changed; exposure could enable impersonation and permanent loss of control.', 'likelihood' => 3, 'severity' => 5, 'mitigation' => 'Hash-only templates, AES-256 at rest, vendor DPA with 24-hour breach notice, PIN fallback for objectors.', 'owner' => 'IT Security Manager', 'residual_likelihood' => 2, 'residual_severity' => 4, 'status' => 'mitigated'],
                ['title' => 'Consent not freely given by employees', 'impact_on_individuals' => 'Employees may feel pressured to enrol, undermining the lawful basis.', 'likelihood' => 3, 'severity' => 3, 'mitigation' => 'Card-and-PIN alternative offered to all, no penalty for opting out, consent recorded per employee.', 'owner' => 'HR Manager', 'residual_likelihood' => 1, 'residual_severity' => 3, 'status' => 'mitigated'],
                ['title' => 'Templates kept after employees leave', 'impact_on_individuals' => 'Former employees remain identifiable in a system with no purpose for them.', 'likelihood' => 3, 'severity' => 3, 'mitigation' => 'Exit checklist triggers deletion; monthly report of templates without an active employee.', 'owner' => 'HR Systems Administrator', 'residual_likelihood' => 1, 'residual_severity' => 3, 'status' => 'mitigated'],
            ],
        ];
    }

    /** In review: patient records at the estate clinics. */
    protected function clinicRecords(string $organisation): array
    {
        return [
            'title' => 'Estate clinic patient records system',
            'status' => 'in_review',
            'screening' => ['sensitive_data' => 'yes', 'large_scale' => 'yes', 'new_technology' => 'yes', 'vulnerable_people' => 'yes', 'combining_datasets' => 'yes'],
            'screening_justification' => 'Health records of employees, their dependants (including children) and community patients are sensitive data processed at scale, and clinic data will be linked to HR records for medical-aid and injury-on-duty claims.',
            'data' => [
                'system_name' => 'ClinicCare electronic medical records, hosted on the company data centre, used at the estate clinics and hospital',
                'processing_nature' => "Nurses and doctors register patients at reception, record consultations, prescriptions and test results, and share referral letters with external hospitals. Employee injury-on-duty cases are flagged to {$organisation} Occupational Health. Records are encrypted at rest and accessed over the internal network only.",
                'processing_scope' => 'Around 40,000 patient records (employees, dependants and community members) with roughly 300 consultations a day across the clinics. Records are kept for at least 10 years after the last visit, longer for minors.',
                'purpose' => 'Provide continuity of medical care, dispense medicines safely, process medical-aid and injury-on-duty claims, and meet health-records obligations.',
                'data_subjects' => 'Employees, their spouses and children, retirees, and members of the surrounding community who use the clinics.',
                'data_types' => 'Name, national ID, date of birth, contact details, employee number, medical-aid number, diagnoses, prescriptions, laboratory results, vaccination history, next of kin.',
                'sensitive_data' => 'Yes',
                'sensitive_safeguards' => 'Clinical notes are visible only to clinical staff; HR sees injury-on-duty outcomes and fitness-for-work status, never diagnoses. All access is logged and reviewed monthly.',
                'automated_decisions' => 'No',
                'lawful_grounds' => ['Vital interests of the data subject or other person', 'Legal obligation', 'Consent of data subject'],
                'legal_mandate' => 'Public Health Act [Chapter 15:17], Medical Services Act, Labour Act provisions on occupational health, and patient consent for treatment.',
                'necessity' => 'An electronic record replaces paper files that were lost between clinics. Only the data needed for treatment and claims is captured; HR integration is limited to work-fitness outcomes.',
                'transparency' => 'Partial',
                'consent_evidence' => 'Consent to treatment is recorded at registration; a patient privacy notice is being printed for every clinic reception.',
                'stored_in_zimbabwe' => 'Yes',
                'retention_rules' => 'Adult records: 10 years after the last visit. Children: until age 25 or 10 years after the last visit, whichever is later. Paper archives follow the same schedule.',
                'backups' => 'Nightly encrypted backups to a second site on the estate; monthly restore test.',
                'deletion_methods' => 'Scheduled anonymisation of expired records after clinical sign-off; certified destruction of paper files.',
                'role_based_access' => 'Yes',
                'access_logging' => 'Yes',
                'technical_measures' => 'Encryption at rest, MFA for remote access, network segmentation of clinic terminals, automatic screen lock, nightly encrypted backups.',
                'organisational_measures' => 'Patient confidentiality agreements for all clinic staff, annual privacy training, monthly access-log review by the Medical Officer.',
                'shares_with_third_parties' => 'Yes',
                'third_party_list' => 'ClinicCare vendor: application support under supervision. Medical-aid societies: claim details. Referral hospitals: referral letters and results.',
                'dpas_in_place' => 'Partial',
                'controller_processor_contracts' => 'Partial',
                'service_levels' => 'Yes',
                'potraz_authorised' => 'Yes',
                'contractual_measures' => 'Vendor support agreement includes confidentiality; a full DPA with the vendor and data sharing agreements with referral hospitals are being finalised.',
                'access_requests' => 'Yes',
                'correction_deletion' => 'Partial',
                'dsar_channel' => 'Yes',
                'dsar_detail' => 'Patients ask at any clinic reception or email the Data Protection Officer; copies of records are provided within 30 days after identity checks.',
                'breach_plan' => 'Yes',
                'threat_alerting' => 'Partial',
                'unauthorised_access_detection' => 'Yes',
                'breach_notification' => 'Yes',
                'stakeholders_consulted' => 'Medical Officer, clinic nursing managers, Occupational Health, IT, HR and the Data Protection Officer.',
                'dpo_advice' => 'Finalise the vendor DPA and hospital data sharing agreements, and put the privacy notice up at every clinic before go-live.',
                'conclusion' => 'Recommended for approval once the vendor DPA is signed and the patient privacy notice is displayed. Residual risk is Medium with these conditions met.',
            ],
            'risks' => [
                ['title' => 'Diagnoses visible to HR or line managers', 'impact_on_individuals' => 'Disclosure of health conditions could lead to stigma or unfair treatment at work.', 'likelihood' => 3, 'severity' => 4, 'mitigation' => 'Role-based access: HR sees fitness-for-work outcomes only; monthly access-log review.', 'owner' => 'Medical Officer', 'residual_likelihood' => 1, 'residual_severity' => 4, 'status' => 'mitigated'],
                ['title' => 'Vendor support access without a signed DPA', 'impact_on_individuals' => 'Patient data could be copied or misused by support staff without contractual recourse.', 'likelihood' => 3, 'severity' => 4, 'mitigation' => 'Supervised remote sessions only until the DPA is signed; sessions recorded and closed after use.', 'owner' => 'IT Manager', 'residual_likelihood' => 2, 'residual_severity' => 4, 'status' => 'open'],
                ['title' => "Children's records kept longer than necessary", 'impact_on_individuals' => 'Unnecessary retention increases exposure of minors in any breach.', 'likelihood' => 2, 'severity' => 3, 'mitigation' => 'Retention rule for minors configured in ClinicCare with annual anonymisation run.', 'owner' => 'Health Records Officer', 'residual_likelihood' => 1, 'residual_severity' => 3, 'status' => 'open'],
            ],
        ];
    }
}
