<?php

return [
    // Registration captcha (Pennant flag "captcha"). On by default everywhere except local/testing.
    'captcha' => filter_var(
        env('FEATURE_FLAG_CAPTCHA', ! in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
        FILTER_VALIDATE_BOOLEAN
    ),

    // Off by default everywhere except local/testing.
    'flash_cards' => filter_var(
        env('FEATURE_FLAG_FLASH_CARDS', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
        FILTER_VALIDATE_BOOLEAN
    ),
    'mage_upgrade' => filter_var(
        env('FEATURE_FLAG_MAGE_UPGRADE', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
        FILTER_VALIDATE_BOOLEAN
    ),
    'insight_conversations' => filter_var(
        env('FEATURE_FLAG_INSIGHT_CONVERSATIONS', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
        FILTER_VALIDATE_BOOLEAN
    ),

    // Asks unverified users to verify their email before using their account. Read in routes/web.php.
    'email_verification' => filter_var(env('FEATURE_FLAG_EMAIL_VERIFICATION', false), FILTER_VALIDATE_BOOLEAN),
];
