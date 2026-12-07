<?php

/*
|--------------------------------------------------------------------------
| White-label branding presets
|--------------------------------------------------------------------------
|
| Ready-made platform branding for client demos and installations. Apply one with
|   php artisan branding:preset tongaat
| and return to the PrivacyCure defaults with
|   php artisan branding:preset --reset
|
| Image paths are files shipped in the repository; they are copied to the public
| disk when the preset is applied. Everything can still be edited afterwards in
| Settings > Branding.
|
*/

return [

    'tongaat' => [
        'label' => 'Tongaat Hulett',
        'app_name' => 'Tongaat Hulett Compliance',
        'organisation_name' => 'Tongaat Hulett',
        // Sampled from the official Tongaat Hulett logo.
        'primary_color' => '#24337A',
        'accent_color' => '#EA1C2D',
        'logo' => resource_path('branding/tongaat/logo.png'),
        'icon' => resource_path('branding/tongaat/icon.png'),
        'hero' => resource_path('branding/tongaat/hero.jpg'),
        // Shown in the landing page footer.
        'contacts' => [
            [
                'name' => 'Triangle Limited (Zimbabwe)',
                'address' => 'Private Bag 801, Triangle, Zimbabwe',
                'email' => 'info@triangle.co.zw',
                'phone' => '+263 31 233 6221',
            ],
            [
                'name' => 'Hippo Valley Estates Limited (Zimbabwe)',
                'address' => 'P. O. Box 1, Chiredzi, Zimbabwe',
                'email' => 'info@hippo.co.zw',
                'phone' => '+263 231 231 3141',
            ],
        ],
    ],

];
