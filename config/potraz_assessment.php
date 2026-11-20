<?php

/*
 * POTRAZ — Data Protection Authority Implementation Guidelines on the Cyber and Data Protection Act
 * [Chapter 12:07], Annexure A: Data Protection Compliance Assessment Checklist.
 *
 * Wording is reproduced from the published checklist. Each item appears twice in the document:
 * as a question in the checklist (part 1) and as a requirement in the scoring checklist (part 2);
 * one answer drives both. Scoring: Yes = 2, Partial = 1, No = 0, N/A excluded.
 */
return [
    'template_version' => 'POTRAZ-DPA-ANNEX-A',

    'document' => [
        'header_line_1' => 'Data Protection Authority Implementation Guidelines on the',
        'header_line_2' => 'Cyber and Data Protection Act [Chapter 12:07]',
        'title' => 'Annexure A: Data Protection Compliance Assessment Checklist',
        'scoring_title' => 'Data Protection Compliance Assessment Scoring Checklist',
    ],

    'answers' => [
        'yes' => ['label' => 'Yes', 'points' => 2],
        'partial' => ['label' => 'Partial', 'points' => 1],
        'no' => ['label' => 'No', 'points' => 0],
        'na' => ['label' => 'N/A', 'points' => null],
    ],

    // Status legend applied to the overall compliance percentage.
    'legend' => [
        ['min' => 90, 'label' => 'Fully Compliant', 'range' => '90–100%'],
        ['min' => 70, 'label' => 'Substantially Compliant (Minor Improvements Needed)', 'range' => '70–89%'],
        ['min' => 50, 'label' => 'Partially Compliant (Significant Improvements Needed)', 'range' => '50–69%'],
        ['min' => 0, 'label' => 'Non-Compliant (Urgent Action Required)', 'range' => 'Below 50%'],
    ],

    'sections' => [
        [
            'key' => 'governance',
            'letter' => 'A.',
            'title' => 'Governance & Accountability',
            'items' => [
                ['key' => 'gov_dpo', 'question' => 'Has the organisation appointed a qualified Data Protection Officer (DPO)?', 'requirement' => 'Appointment of qualified DPO'],
                ['key' => 'gov_licensed', 'question' => 'Is the organisation registered and licensed by the Authority?', 'requirement' => 'DPO registered with DPA (if applicable)'],
                ['key' => 'gov_roles', 'question' => 'Are data protection roles and responsibilities clearly defined and documented?', 'requirement' => 'Clear roles & responsibilities documented'],
                ['key' => 'gov_policy', 'question' => 'Is there an approved Data Protection Policy?', 'requirement' => 'Approved Data Protection Policy in place'],
                ['key' => 'gov_management', 'question' => 'Is there evidence of senior management commitment to the protection compliance?', 'requirement' => 'Senior management commitment evidenced'],
            ],
        ],
        [
            'key' => 'lawful_basis',
            'letter' => null,
            'title' => 'Lawful Basis for Processing',
            'items' => [
                ['key' => 'law_basis', 'question' => 'Has the organisation identified a lawful basis for each category of processing?', 'requirement' => 'Lawful basis identified for all processing'],
                ['key' => 'law_consent', 'question' => 'Is consent obtained where required, and is it specific, informed, and freely given?', 'requirement' => 'Consent obtained where required'],
                ['key' => 'law_consent_records', 'question' => 'Is there a system to record and manage consents?', 'requirement' => 'Consent records maintained'],
                ['key' => 'law_purpose', 'question' => 'Is data processing limited to the stated purposes?', 'requirement' => 'Processing limited to stated purposes'],
                ['key' => 'law_dpas', 'question' => 'Are Data Processing Agreements in place with third parties?', 'requirement' => 'Valid Data Processing Agreements in place'],
            ],
        ],
        [
            'key' => 'rights',
            'letter' => 'B.',
            'title' => 'Data Subject Rights',
            'items' => [
                ['key' => 'rights_procedures', 'question' => 'Are there documented procedures for handling data subject rights requests (access, rectification, deletion, objection, etc.)?', 'requirement' => 'Procedures for handling rights requests'],
                ['key' => 'rights_timelines', 'question' => 'Are requests responded to within 30 Days?', 'requirement' => 'Requests responded to within timelines'],
                ['key' => 'rights_records', 'question' => 'Is there a record of all rights requests received and actions taken?', 'requirement' => 'Record of rights requests maintained'],
            ],
        ],
        [
            'key' => 'security',
            'letter' => 'C.',
            'title' => 'Data Security & Breach Management',
            'items' => [
                ['key' => 'sec_measures', 'question' => 'Are appropriate technical and organisational security measures in place?', 'requirement' => 'Adequate technical & organisational measures'],
                ['key' => 'sec_incident', 'question' => 'Is there an incident response and breach notification procedure?', 'requirement' => 'Incident response & breach procedure'],
                ['key' => 'sec_training', 'question' => 'Have staff been trained on breach reporting obligations?', 'requirement' => 'Staff trained on breach obligations'],
                ['key' => 'sec_reporting', 'question' => 'Are breaches reported to the DPA and affected individuals in line with CDPA requirements?', 'requirement' => 'Breaches reported as required by CDPA'],
            ],
        ],
        [
            'key' => 'cross_border',
            'letter' => 'D.',
            'title' => 'Cross-Border Data Transfers',
            'items' => [
                ['key' => 'xb_authorisation', 'question' => 'Are cross-border transfers conducted only with the prior Authority’s authorisation were required?', 'requirement' => 'DPA authorisation obtained where required'],
                ['key' => 'xb_safeguards', 'question' => 'Are adequate safeguards (e.g., Standard Contractual Clauses, IDTAs) in place?', 'requirement' => 'Adequate safeguards in place'],
                ['key' => 'xb_informed', 'question' => 'Are data subjects informed of cross-border transfers?', 'requirement' => 'Data subjects informed of transfers'],
            ],
        ],
        [
            'key' => 'minimisation',
            'letter' => 'E.',
            'title' => 'Data Minimisation & Retention',
            'items' => [
                ['key' => 'min_minimum', 'question' => 'Is only the minimum necessary data collected for each purpose?', 'requirement' => 'Only minimum data collected'],
                ['key' => 'min_retention', 'question' => 'Are retention periods defined and documented?', 'requirement' => 'Retention periods defined'],
                ['key' => 'min_disposal', 'question' => 'Is there a process for the secure disposal of personal data?', 'requirement' => 'Secure disposal process in place'],
            ],
        ],
        [
            'key' => 'training',
            'letter' => 'F.',
            'title' => 'Training & Awareness',
            'items' => [
                ['key' => 'train_staff', 'question' => 'Have staff received initial and refresher data protection training?', 'requirement' => 'Staff receive training'],
                ['key' => 'train_records', 'question' => 'Is there evidence of training completion records?', 'requirement' => 'Training records maintained'],
                ['key' => 'train_induction', 'question' => 'Is data protection awareness included in induction programmes?', 'requirement' => 'Induction includes data protection'],
            ],
        ],
        [
            'key' => 'risk',
            'letter' => 'G.',
            'title' => 'Risk Management & DPIAs',
            'items' => [
                ['key' => 'risk_dpias', 'question' => 'Are Data Protection Impact Assessments (DPIAs) conducted for high-risk processing activities?', 'requirement' => 'DPIAs conducted for high-risk processing'],
                ['key' => 'risk_reviewed', 'question' => 'Are DPIAs reviewed and updated when necessary?', 'requirement' => 'DPIAs reviewed/updated when necessary'],
                ['key' => 'risk_mitigated', 'question' => 'Are risks to personal data identified, assessed, and mitigated?', 'requirement' => 'Risks identified and mitigated'],
            ],
        ],
    ],
];
