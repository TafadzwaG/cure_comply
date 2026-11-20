<?php

// DPIA template. Question wording follows the PrivacyCure "Data Protection Impact Assessment"
// compliance framework (v1.0). Guidance is practical help, not legal advice.
$field = fn ($key, $label, $type = 'textarea', $required = true, $options = [], $help = null) => compact('key', 'label', 'type', 'required', 'options', 'help');
$ynp = ['Yes', 'Partial', 'No', 'Not applicable'];
$notNo = ['Yes', 'Partial'];
$grounds = [
    'Consent of data subject', 'Contractual necessity', 'Legal obligation', 'Vital interests of the data subject or other person',
    'Public interest', 'Performance of duties of a public entity', 'Legitimate interest', 'Research upon authorization',
];

return [
    'template_version' => 'DPIA-2026-01',

    // Any "Yes" means a full DPIA is required.
    'screening' => [
        ['key' => 'sensitive_data', 'label' => 'Will the processing involve sensitive personal data?', 'help' => 'For example health, biometric, genetic, financial, political, religious or criminal-record data.'],
        ['key' => 'large_scale', 'label' => 'Is the processing large scale?', 'help' => 'Consider the number of people, volume of records, duration and geographic reach.'],
        ['key' => 'systematic_monitoring', 'label' => 'Does it involve systematic monitoring of individuals?', 'help' => 'For example CCTV, location tracking, employee monitoring or online behaviour tracking.'],
        ['key' => 'new_technology', 'label' => 'Does it use new or innovative technology, including AI?', 'help' => 'For example AI models, facial recognition, IoT devices or a new platform.'],
        ['key' => 'cross_border', 'label' => 'Will personal data be transferred or stored outside Zimbabwe?', 'help' => 'Includes cloud hosting and support or processing by vendors abroad.'],
        ['key' => 'vulnerable_people', 'label' => 'Does it involve children or other vulnerable people?', 'help' => 'For example minors, patients, the elderly or employees in a dependent relationship.'],
        ['key' => 'automated_decisions', 'label' => 'Will automated decisions with legal or similarly significant effects be made?', 'help' => 'Decisions made by a system without meaningful human review, such as credit scoring or automatic rejection.'],
        ['key' => 'combining_datasets', 'label' => 'Will datasets from different sources be matched or combined?', 'help' => 'Especially where people would not expect their data to be combined.'],
        ['key' => 'denial_of_service', 'label' => 'Could the processing prevent people from accessing a service, right or contract?', 'help' => 'For example eligibility checks, vetting or blacklisting.'],
    ],

    'sections' => [
        [
            'key' => 'overview', 'title' => 'Processing overview',
            'description' => 'Describe the system or activity, what it does with personal data and why.',
            'fields' => [
                $field('system_name', 'Product, platform or system that collects or uses personal data', 'text', true, [], 'Internal and external stakeholders, e.g. Sage 300, Belina Payroll, Excel, internally developed apps.'),
                $field('processing_nature', 'What is the nature of the processing?', 'textarea', true, [], 'Describe the data flow: how data is collected, consent mechanisms, security at rest and in transit, processors, vendors and archiving.'),
                $field('processing_scope', 'What is the scope of the processing?', 'textarea', true, [], 'Volume and frequency, retention periods, number of people affected and their geography.'),
                $field('purpose', 'What is the purpose of processing the personal data?', 'textarea', true, [], 'E.g. required by FIU and RBZ, ZIMRA records, contractual obligation, service delivery.'),
                $field('data_subjects', 'Which categories of people are affected?', 'textarea', true, [], 'E.g. employees, directors, customers, guardians, vendors.'),
            ],
        ],
        [
            'key' => 'collection', 'title' => 'Data collection and processing',
            'description' => 'Identify the personal data involved and any sensitive data or automated decisions.',
            'fields' => [
                $field('data_types', 'What data types are collected and processed?', 'textarea', true, [], 'E.g. national ID, contact details, proof of residence, financial information, biometric data.'),
                $field('sensitive_data', 'Does the system process sensitive data?', 'select', true, $ynp, 'Sensitive data includes biometrics, health, political affiliation, associations and financial information.'),
                [...$field('sensitive_safeguards', 'What safeguards protect the sensitive data?', 'textarea', true, [], 'Technical and non-technical measures that prevent unauthorised access.'), 'when' => ['sensitive_data', $notNo]],
                $field('automated_decisions', 'Does the system make automated decisions?', 'select', true, $ynp, 'Decisions carried out by a system without human oversight.'),
                [...$field('automated_decisions_detail', 'Describe the automated decisions and any human review'), 'when' => ['automated_decisions', $notNo]],
            ],
        ],
        [
            'key' => 'legal_basis', 'title' => 'Legal basis and necessity',
            'description' => 'Show that the processing is lawful, necessary, proportionate and transparent.',
            'fields' => [
                $field('lawful_grounds', 'Lawful grounds for processing', 'multiselect', true, $grounds),
                $field('legal_mandate', 'Which law, mandate or agreement gives the organisation the right to collect this data?', 'textarea', true, [], 'E.g. the Labour Act requires employee records to be kept.'),
                $field('necessity', 'Why is the processing necessary and proportionate?', 'textarea', true, [], 'Could the purpose be achieved with less data, or without personal data?'),
                $field('transparency', 'Are people told how their data is used (privacy notice)?', 'select', true, $ynp),
                $field('consent_evidence', 'Where consent is relied on, what evidence of consent is kept?', 'textarea', false, [], 'E.g. for marketing, health data or biometric data.'),
            ],
        ],
        [
            'key' => 'storage', 'title' => 'Storage and cross-border transfers',
            'description' => 'Where the data is stored and whether it leaves Zimbabwe.',
            'fields' => [
                $field('stored_in_zimbabwe', 'Is the data stored in Zimbabwe?', 'select', true, $ynp),
                [...$field('storage_locations', 'Where else is the data stored or accessed from?'), 'when' => ['stored_in_zimbabwe', ['Partial', 'No']]],
                [...$field('transfer_mechanism', 'Is there an approved cross-border transfer mechanism under sections 28 and 29 of the CDPA?', 'select', true, $ynp), 'when' => ['stored_in_zimbabwe', ['Partial', 'No']]],
                [...$field('transfer_detail', 'Describe the transfer safeguards', 'textarea', false), 'when' => ['stored_in_zimbabwe', ['Partial', 'No']]],
            ],
        ],
        [
            'key' => 'retention', 'title' => 'Retention and deletion',
            'description' => 'How long the data is kept and how it is securely removed.',
            'fields' => [
                $field('retention_rules', 'What rules define how long the data is kept?', 'textarea', true, [], 'Cover soft-copy and hard-copy records.'),
                $field('backups', 'How are backups stored and secured?'),
                $field('deletion_methods', 'What deletion or destruction methods are authorised?'),
            ],
        ],
        [
            'key' => 'security', 'title' => 'Access and security',
            'description' => 'Who can access the data and what protects it.',
            'fields' => [
                $field('role_based_access', 'Can different user roles and permissions be set?', 'select', true, $ynp),
                $field('access_logging', 'Is user access to records logged and tracked?', 'select', true, $ynp),
                $field('technical_measures', 'What technical measures secure the data?', 'textarea', true, [], 'E.g. encryption, MFA, anomaly detection, penetration testing, secure SDLC.'),
                $field('organisational_measures', 'What organisational measures secure the data?', 'textarea', true, [], 'E.g. data protection policy, annual DPIA review, staff training, independent audits.'),
            ],
        ],
        [
            'key' => 'third_parties', 'title' => 'Third parties and contracts',
            'description' => 'Vendors and partners who receive or process the data, and the contracts in place.',
            'fields' => [
                $field('shares_with_third_parties', 'Is data shared with third parties or vendors?', 'select', true, ['Yes', 'No']),
                [...$field('third_party_list', 'List each third party, vendor or integration and what it does with the data', 'textarea', true, [], 'Include storage, hosting, support and archiving providers.'), 'when' => ['shares_with_third_parties', 'Yes']],
                [...$field('dpas_in_place', 'Are these third parties covered by contracts or data processing agreements?', 'select', true, $ynp), 'when' => ['shares_with_third_parties', 'Yes']],
                $field('controller_processor_contracts', 'Do contracts classify the organisation as data controller or data processor?', 'select', true, $ynp),
                $field('service_levels', 'Are service levels clearly defined?', 'select', true, $ynp),
                $field('potraz_authorised', 'Are the systems used for processing compliant and authorised by POTRAZ where required?', 'select', true, $ynp),
                $field('contractual_measures', 'What contractual measures protect the data?', 'textarea', false, [], 'E.g. joint controller or data sharing agreements, breach notification clauses, CDPA undertakings.'),
            ],
        ],
        [
            'key' => 'rights', 'title' => 'Data subject rights',
            'description' => 'How people can exercise their rights over this data.',
            'fields' => [
                $field('access_requests', 'Can individuals request access to their data?', 'select', true, $ynp),
                $field('correction_deletion', 'Can data be corrected or deleted on request?', 'select', true, $ynp),
                $field('dsar_channel', 'Is there a defined channel for data subject requests?', 'select', true, $ynp),
                $field('dsar_detail', 'Describe the request channel and response time', 'textarea', false),
            ],
        ],
        [
            'key' => 'incidents', 'title' => 'Incidents and breaches',
            'description' => 'How breaches are prevented, detected and handled.',
            'fields' => [
                $field('breach_plan', 'Is there a breach response plan, policy or framework?', 'select', true, $ynp),
                $field('threat_alerting', 'Can the system alert the organisation when it is under threat?', 'select', true, $ynp),
                $field('unauthorised_access_detection', 'Can the system detect unauthorised access to personal data?', 'select', true, $ynp),
                $field('breach_notification', 'Are affected people and staff notified when a breach occurs?', 'select', true, $ynp),
            ],
        ],
        [
            'key' => 'conclusion', 'title' => 'Consultation and conclusion',
            'description' => 'Record who was consulted and the overall recommendation. Add individual risks in the risk register.',
            'fields' => [
                $field('stakeholders_consulted', 'Which stakeholders were consulted?', 'textarea', false, [], 'E.g. IT, HR, legal, the vendor, representatives of the people affected.'),
                $field('dpo_advice', 'Data Protection Officer advice', 'textarea', false),
                $field('conclusion', 'Overall conclusion and recommendation', 'textarea', true, [], 'Can the processing go ahead, and under what conditions?'),
            ],
        ],
    ],
];
