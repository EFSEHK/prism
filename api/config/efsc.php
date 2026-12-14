<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Login email domain
    |--------------------------------------------------------------------------
    |
    | Student and parent accounts are created as {local-part}@{domain}.
    | Users may sign in with just the local part (admission no. or CNIC).
    |
    */
    'login_email_domain' => env('EFSC_LOGIN_EMAIL_DOMAIN', 'efsc-ya.com'),

    /*
    | When false (default), staff assignment scope denials are logged only.
    | When true, teachers/section heads without staff_assignments get 403.
    */
    'staff_scope_enforce' => (bool) env('STAFF_SCOPE_ENFORCE', false),

];
