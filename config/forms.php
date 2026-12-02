<?php

return [
    // The public domain form links use (formsandpages.com). Can be overridden under Admin > Settings.
    'public_domain' => env('FORMS_PUBLIC_DOMAIN'),
    // The admin's own address (admin.formsandpages.com). Public form routes answer on any host.
    'admin_domain' => env('FORMS_ADMIN_DOMAIN'),
    // Forms not (yet) in this service are sent here, same path, so old Leads links keep working.
    'legacy_url' => env('FORMS_LEGACY_URL'),
    // Reminder emails only go out between these hours, UK time.
    'quiet_before' => 8,
    'quiet_after' => 20,
];
