<?php

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'soft_lock_threshold' => env('AUTH_SOFT_LOCK_THRESHOLD', 6),
    'alert_after_soft_cycles' => env('AUTH_ALERT_AFTER_SOFT_CYCLES', 3),
    'soft_lock_minutes' => env('AUTH_SOFT_LOCK_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Login Rate Limit Override
    |--------------------------------------------------------------------------
    |
    | When true (and only in local/testing environments), the per-session
    | login rate limiter is bypassed. Use this only for automated tests
    | or local development to avoid lockouts. NEVER enable in production.
    |
    */

    'disable_login_rate_limit' => env('DISABLE_RATE_LIMIT', false),

    /*
    |--------------------------------------------------------------------------
    | Admin Seeder Default Password
    |--------------------------------------------------------------------------
    |
    | Password assigned to the admin account created by AdminUserSeeder. If
    | unset, a random 32-character password is generated instead so the
    | seeder never ships a guessable default credential.
    |
    */

    'admin_default_password' => env('ADMIN_DEFAULT_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Panjang Minimum Password
    |--------------------------------------------------------------------------
    |
    | Satu sumber untuk seluruh aturan panjang password: Password::defaults()
    | di AppServiceProvider, form ganti password, dan form pembuatan user di
    | panel admin. Sebelumnya angkanya ditulis terpisah di ketiga tempat itu,
    | sehingga bisa berbeda tanpa ada yang menyadarinya.
    |
    */

    'password_min_length' => (int) env('PASSWORD_MIN_LENGTH', 6),

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
