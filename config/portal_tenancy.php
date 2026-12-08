<?php

return [
    'enabled' => env('PORTAL_TENANCY_ENABLED', false),
    // One canonical host; school selection requires a separately verified account.
    'central' => env('PORTAL_CENTRAL_LOGIN', false),
    // Use 0 for the neutral platform landing page; otherwise a released school ID.
    'default_school_id' => env('PORTAL_CENTRAL_DEFAULT_SCHOOL', 1),
    'legacy_activity_school1_verified' => env('PORTAL_LEGACY_ACTIVITY_SCHOOL1_VERIFIED', false),
    'central_name' => env('PORTAL_CENTRAL_NAME', 'Schoolportaal'),
    'primary_slug' => env('PORTAL_CENTRAL_PRIMARY_SLUG','speelhof'),
    'local_demo' => env('PORTAL_LOCAL_DEMO', false),
    'legacy_library_school_verified' => env('PORTAL_LEGACY_LIBRARY_SCHOOL_VERIFIED',false),
    'legacy_lvs_school_verified' => env('PORTAL_LEGACY_LVS_SCHOOL_VERIFIED',false),
    // Server-maintained JSON object mapping exact hostnames to school IDs.
    'hosts_json' => env('PORTAL_TENANCY_HOSTS', '{}'),
    // Numeric local staff IDs; an ICT role alone never grants platform-wide access.
    'platform_admin_ids' => env('PORTAL_PLATFORM_ADMIN_IDS', ''),
    'name' => env('PORTAL_BRAND_NAME', 'Atheneum Portaal'),
    'school_name' => env('PORTAL_SCHOOL_NAME', 'GO! Atheneum Sint-Truiden'),
    'campus' => env('PORTAL_SCHOOL_CAMPUS', 'Campus Speelhof'),
    'city' => env('PORTAL_SCHOOL_CITY', 'Sint-Truiden'),
    'logo' => env('PORTAL_SCHOOL_LOGO', 'images/logo.jpg'),
];
