<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Grading settings editors
    |--------------------------------------------------------------------------
    | Usernames (login name, without the FARMERSCHOICE\ prefix) allowed to open
    | QA > Settings and change grading parameters. Comma separated in .env:
    |   GRADING_SETTINGS_USERS=jdoe,asmith
    | Empty means nobody can edit. Run `php artisan config:clear` after
    | changing it if config is cached.
    */
    'settings_users' => array_values(array_filter(array_map(
        fn ($u) => strtolower(trim($u)),
        explode(',', (string) env('GRADING_SETTINGS_USERS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Grading lock
    |--------------------------------------------------------------------------
    | A carcass's grade can be changed for edit_minutes after it is first
    | graded. After that it is locked; approvers and IT users can reopen it for
    | another edit_minutes. When an IT user (not also an approver) reopens one,
    | every approver gets an email. Usernames, comma separated in .env:
    |   GRADING_APPROVERS=jdoe,mercy
    |   GRADING_IT_USERS=itadmin
    */
    'edit_minutes' => (int) env('GRADING_EDIT_MINUTES', 60),

    'approvers' => array_values(array_filter(array_map(
        fn ($u) => strtolower(trim($u)),
        explode(',', (string) env('GRADING_APPROVERS', ''))
    ))),

    'it_users' => array_values(array_filter(array_map(
        fn ($u) => strtolower(trim($u)),
        explode(',', (string) env('GRADING_IT_USERS', ''))
    ))),

];
