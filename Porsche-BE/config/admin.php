<?php

$environment = env('APP_ENV', 'production');
$enforceTwoFactorByDefault = !in_array($environment, ['local', 'development'], true);

return [
    'two_factor_required' => (bool) env('ADMIN_2FA_REQUIRED', $enforceTwoFactorByDefault),
];
