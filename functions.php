<?php

// Hook dispatch uses plugins.ini.php. A failed save can leave it out of sync
// with the registration that pluginActive() checks in us_plugins.
function localhostLoginActive(): bool
{
    global $usplugins;

    return in_array($usplugins['localhostlogin'] ?? null, ['1', 1], true)
        && pluginActive('localhostlogin', true);
}

// Input::get() falls back to the query string when a form field is absent.
function localhostLoginValidToken(): bool
{
    if (!filter_has_var(INPUT_POST, 'csrf')) {
        return false;
    }

    $token = Input::get('csrf', false);
    return is_string($token) && Token::check($token);
}

// Check and count a switch without using or clearing the normal login counters.
function localhostLoginRecordSwitch(int $id): bool
{
    global $abs_us_root, $us_url_root, $rateLimits;

    if (!isset($rateLimits)) {
        // The core loader applies usersc overrides before validating the limits.
        $configFile = $abs_us_root . $us_url_root . 'users/includes/rate_limits.php';
        if (is_file($configFile)) {
            require_once $configFile;
        }
    }
    if (!is_array($rateLimits['login_attempt'] ?? null)) {
        throw new RuntimeException('Login limits are unavailable.');
    }

    // The core wrappers cache separate snapshots. Give one fresh instance the
    // switch action and leave the site's configuration as we found it.
    $action = 'localhostlogin_switch';
    $siteLimits = $rateLimits;
    try {
        $rateLimits[$action] = $siteLimits['login_attempt'];
        $limiter = new RateLimit();
    } finally {
        $rateLimits = $siteLimits;
    }

    // RateLimit also checks and records the request IP.
    $identifiers = ['user' => $id];
    if (!$limiter->check($action, $identifiers)) {
        return false;
    }
    if ($limiter->record($action, $identifiers, true) === false) {
        throw new RuntimeException('Could not record the account switch.');
    }
    return true;
}
