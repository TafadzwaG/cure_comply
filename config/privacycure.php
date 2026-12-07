<?php

/*
|--------------------------------------------------------------------------
| PrivacyCure (platform vendor) details
|--------------------------------------------------------------------------
|
| Shown as "Platform support" on white-label installations, where the client's
| own contacts handle everything else. Source: https://privacycure.com/contact-us.html
|
*/

return [

    'support' => [
        'name' => 'PrivacyCure',
        'description' => 'Help with signing in or using this portal.',
        'email' => env('PRIVACYCURE_SUPPORT_EMAIL', 'dpo@privacycure.com'),
        'phones' => ['+263 773 766 038', '+263 715 539 423'],
        'whatsapp' => '+263 790 367 591',
        'address' => '1 Manzil Road, Mt Pleasant, Harare',
        'website' => 'https://privacycure.com',
    ],

];
