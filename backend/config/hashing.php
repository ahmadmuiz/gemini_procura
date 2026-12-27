<?php

return [
    /*
    |--------------------------------------------------------------------------
    | OWASP Password Storage Cheat Sheet Compliance
    |--------------------------------------------------------------------------
    | Default to Argon2id (memory-hard KDF resistant to GPU/ASIC attacks).
    */
    'driver' => env('HASH_DRIVER', 'argon2id'),

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => env('HASH_VERIFY', true),
    ],

    'argon' => [
        'memory' => 65536,
        'threads' => 1,
        'time' => 4,
        'verify' => env('HASH_VERIFY', true),
    ],

    'rehash_on_login' => true,
];
