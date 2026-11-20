<?php

// Field wording follows the supplied DP1. Choices describe declarations, not legal advice.
$grounds = ['Consent of data subject', 'Contractual necessity', 'Legal obligation', 'Vital interests of the data subject or other person', 'Public interest', 'Performance of duties of a public entity', 'Legitimate interest', 'Research upon authorization'];
$sensitiveGrounds = ['Consent of data subject', 'Obligations of the data controller / data processor or exercising specific rights of the data subject', 'Vital interests of the data subject or other person', 'Preventive or occupational medicine, public health', 'Archiving, scientific, and historical research or statistical purposes'];
$field = fn ($key, $label, $type = 'text', $required = true, $options = []) => compact('key', 'label', 'type', 'required', 'options');
$yesNo = ['Yes', 'No'];

return [
    'template_version' => 'DP1-2025-02',
    'source_url' => 'https://www.potraz.gov.zw/wp-content/uploads/2025/02/DP1-Data-Controller-License-Application-Form__250218_085559.pdf',
    'sections' => [
        [
            'title' => 'Applicant details', 'description' => 'Check the prefilled details, then add the DPO and any local representative.',
            'fields' => [
                $field('entity_name', 'Entity name'), $field('registration_number', 'Registration number (if applicable)', 'text', false),
                $field('license_number', 'Existing licence number (required for renewal)', 'text', false),
                $field('tier', 'Data controller category / class tier', 'select', true, ['Tier 1', 'Tier 2', 'Tier 3', 'Tier 4']),
                $field('entity_type', 'Nature of entity', 'select', true, ['Public / Government department', 'Private', 'NGO', 'Faith based organisation', 'Political organisation', 'Other']),
                [...$field('entity_type_other', 'Other entity type'), 'when' => ['entity_type', 'Other']],
                $field('sector', 'Entity sector'), $field('address', 'Entity address', 'textarea'),
                $field('phone', 'Phone number'), $field('email', 'Email address', 'email'), $field('website', 'Website', 'url', false),
                $field('dpo_name', 'Designated DPO name'), $field('dpo_phone', 'DPO phone number'), $field('dpo_email', 'DPO email address', 'email'),
                $field('outside_zimbabwe', 'Is the applicant established outside Zimbabwe?', 'select', true, $yesNo),
                ...array_map(fn ($f) => [...$f, 'when' => ['outside_zimbabwe', 'Yes']], [
                    $field('representative_name', 'Zimbabwe representative name'), $field('representative_phone', 'Representative phone'),
                    $field('representative_address', 'Representative address', 'textarea'), $field('representative_email', 'Representative email', 'email'),
                    $field('representative_website', 'Representative website', 'url', false),
                ]),
            ],
        ],
        [
            'title' => 'Personal data', 'description' => 'Add each processing activity. Describe categories of information, rather than individual personal records.',
            'fields' => [], 'repeat' => ['key' => 'processing', 'label' => 'Processing activity', 'fields' => [
                $field('subjects', 'Category of data subjects'), $field('data', 'Description of personal data', 'textarea'),
                $field('purpose', 'Purpose of processing', 'textarea'), $field('recipients', 'Categories of recipients (or None)', 'textarea'),
                $field('grounds', 'Grounds for processing', 'multiselect', true, $grounds),
            ]],
        ],
        [
            'title' => 'Sensitive personal data', 'description' => 'Declare whether you process sensitive personal data and explain each applicable category.',
            'fields' => [$field('sensitive_applicable', 'Do you process sensitive personal data?', 'select', true, $yesNo)],
            'repeat' => ['key' => 'sensitive', 'label' => 'Sensitive data category', 'when' => ['sensitive_applicable', 'Yes'], 'fields' => [
                $field('category', 'Type of sensitive personal data', 'select', true, ['Person’s race', 'Social origin', 'Genetic or biometric information', 'Political opinion', 'Health status', 'Criminal records', 'Religious or philosophical beliefs', 'Sexual life or family details', 'Medical records']),
                $field('purpose', 'Purpose of processing', 'textarea'), $field('grounds', 'Grounds for processing', 'multiselect', true, $sensitiveGrounds),
            ]],
        ],
        [
            'title' => 'Data processors', 'description' => 'List processors involved and declare whether a written processing contract exists for each.',
            'fields' => [$field('processors_applicable', 'Do you use data processors?', 'select', true, $yesNo)],
            'repeat' => ['key' => 'processors', 'label' => 'Data processor', 'when' => ['processors_applicable', 'Yes'], 'fields' => [
                $field('name', 'Data processor name'), $field('contract', 'Written processing contract?', 'select', true, $yesNo),
            ]],
        ],
        [
            'title' => 'International transfers', 'description' => 'The DP1 notes that transfers outside Zimbabwe require separate authorization and data sharing agreements. This application does not grant that authorization.',
            'fields' => [$field('transfers_applicable', 'Do you transfer personal data outside Zimbabwe?', 'select', true, $yesNo)],
            'repeat' => ['key' => 'countries', 'label' => 'Destination country', 'when' => ['transfers_applicable', 'Yes'], 'fields' => [$field('name', 'Country')]],
        ],
        [
            'title' => 'Protection measures', 'description' => 'Describe safeguards already implemented. The DP1 also calls for separate authorization for overseas storage.',
            'fields' => [$field('overseas_storage', 'Do you store personal data outside Zimbabwe?', 'select', true, $yesNo)],
            'repeat' => ['key' => 'safeguards', 'label' => 'Risk and safeguard', 'fields' => [
                $field('risk', 'Risk to personal data', 'textarea'), $field('measure', 'Implemented safeguards, security measures and mechanisms', 'textarea'),
            ]],
        ],
        [
            'title' => 'Documents and declaration', 'description' => 'Attach the supporting document where applicable. The exported application has a blank signature line for the authorised signatory.',
            'fields' => [
                $field('incorporation_applicable', 'Is a certificate of incorporation applicable?', 'select', true, $yesNo),
                [...$field('incorporation_reason', 'Reason the certificate is not applicable', 'textarea'), 'when' => ['incorporation_applicable', 'No']],
                $field('signatory_name', 'Applicant / authorised signatory name'),
                $field('declaration_confirmed', 'I have checked that this application is correct and complete for internal review.', 'checkbox'),
            ],
        ],
    ],
];
