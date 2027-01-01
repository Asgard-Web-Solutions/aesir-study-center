<?php

return [
    // Registration captcha (Pennant flag "captcha"). On by default everywhere except local/testing.
    'captcha' => filter_var(
        env('FEATURE_FLAG_CAPTCHA', ! in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
        FILTER_VALIDATE_BOOLEAN
    ),
];
