<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kitchen Receiver Administrators
    |--------------------------------------------------------------------------
    | Usernames allowed to create, update, and deactivate kitchen receivers.
    | Configure multiple usernames as a comma-separated list in .env.
    */
    'receiver_admin_users' => array_values(array_filter(array_map(
        fn ($username) => strtolower(trim($username)),
        explode(',', (string) env('KITCHEN_RECEIVER_ADMIN_USERS', ''))
    ))),

];
