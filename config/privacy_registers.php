<?php

/*
 * Settings for the breach register, data subject requests and the processing register (ROPA).
 *
 * The deadlines below drive the countdowns on screen and the reminder command
 * (privacy:send-deadline-reminders). Confirm them against the Cyber and Data Protection Act
 * [Chapter 12:07] and any POTRAZ guidance before relying on them.
 */

return [
    'breaches' => [
        // Hours after discovery by which the Data Protection Authority must be notified.
        'notification_hours' => (int) env('PRIVACY_BREACH_NOTIFICATION_HOURS', 24),
        // Remind again at most this often while a notification is still outstanding.
        'reminder_interval_hours' => 6,
        'causes' => [
            'cyber_attack' => 'Cyber attack or malware',
            'lost_device' => 'Lost or stolen device or paperwork',
            'misdirected' => 'Sent to the wrong recipient',
            'unauthorised_access' => 'Unauthorised access by staff',
            'system_failure' => 'System failure or misconfiguration',
            'vendor' => 'Incident at a vendor or processor',
            'other' => 'Other',
        ],
        'types' => [
            'confidentiality' => 'Confidentiality: data seen or taken by someone who should not have it',
            'integrity' => 'Integrity: data changed or corrupted',
            'availability' => 'Availability: data lost or inaccessible',
        ],
        'risk_levels' => [
            'low' => 'Low',
            'medium' => 'Medium',
            'high' => 'High',
        ],
    ],

    'subject_requests' => [
        // Calendar days to respond, counted from the date the request was received.
        'response_days' => (int) env('PRIVACY_DSR_RESPONSE_DAYS', 30),
        // Start reminding the owner this many days before the due date.
        'reminder_days_before' => 7,
        'types' => [
            'access' => 'Access to their personal data',
            'correction' => 'Correction of inaccurate data',
            'deletion' => 'Deletion of their data',
            'objection' => 'Objection to processing',
            'automated_decision' => 'Review of an automated decision',
            'consent_withdrawal' => 'Withdrawal of consent',
            'other' => 'Other',
        ],
        'channels' => [
            'email' => 'Email',
            'letter' => 'Letter',
            'in_person' => 'In person',
            'phone' => 'Phone',
            'website' => 'Website form',
        ],
    ],

    'processing' => [
        // Months between reviews once an activity is active.
        'review_months' => 12,
        'lawful_bases' => [
            'consent' => 'Consent of the data subject',
            'contract' => 'Performance of a contract',
            'legal_obligation' => 'Compliance with a legal obligation',
            'vital_interests' => 'Protection of vital interests',
            'public_interest' => 'Public interest or official authority',
            'legitimate_interests' => 'Legitimate interests',
            'explicit_consent' => 'Explicit consent (sensitive data)',
            'employment_law' => 'Employment, social security or social protection law',
            'legal_claims' => 'Establishing, exercising or defending legal claims',
            'health_care' => 'Health care, medical diagnosis or public health',
            'research_statistics' => 'Archiving, scientific or historical research, or statistics',
            'made_public' => 'Data manifestly made public by the data subject',
            'not_for_profit' => 'Legitimate activities of a not-for-profit body',
        ],
        'subject_categories' => ['Employees', 'Job applicants', 'Customers', 'Prospective customers', 'Suppliers', 'Website visitors', 'Students', 'Patients', 'Children', 'Members of the public'],
        'data_categories' => ['Identity details', 'Contact details', 'National ID or passport', 'Financial details', 'Employment details', 'Location data', 'Online identifiers', 'Images or CCTV', 'Communications'],
        'special_categories' => ['Health', 'Biometric', 'Genetic', 'Race or ethnic origin', 'Religious or philosophical beliefs', 'Political opinions', 'Trade union membership', 'Sex life or orientation', 'Criminal records', "Children's data"],
    ],
];
