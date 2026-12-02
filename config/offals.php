<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Extended History Users
    |--------------------------------------------------------------------------
    | Usernames that can view the extended offal history window.
    */
    'extended_history_users' => array_values(array_filter(array_map(
        fn ($username) => strtolower(trim($username)),
        explode(',', (string) env('OFFALS_EXTENDED_HISTORY_USERS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Hide Grade Prices
    |--------------------------------------------------------------------------
    | BC item codes and unit prices for hide grading (BG1054).
    | Update these values here without touching controller logic.
    */
    'hide_grades' => [
        '0' => [
            'bc_code'    => 'BJ31100378',
            'unit_price' => 68.97,
        ],
        'edge' => [
            'bc_code'    => 'BJ31100379',
            'unit_price' => 43.10,
        ],
        'reject' => [
            'bc_code'    => 'BJ31100380',
            'unit_price' => 21.55,
        ],
    ],

];
