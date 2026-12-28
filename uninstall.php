<?php

require_once 'init.php';
if (!in_array($user->data()->id, $master_account)) {
    return;
}

include __DIR__ . '/plugin_info.php';
$db = DB::getInstance();

// The manager turns off dispatch in plugins.ini.php. Leave the hook's disabled
// flag alone so activation respects the administrator's original preference.
$db->query(
    "UPDATE us_plugins SET status = 'uninstalled' WHERE plugin = ? AND status <> 'uninstalled'",
    [$plugin_name]
);
if ($db->error()) {
    usError('Localhost Login could not be deactivated. Retry the operation.');
    Redirect::to($us_url_root . 'users/admin.php?view=plugins');
}

// write_php_ini() returns no status. The manager also calls us before deletion.
$lhlExpected = ($usplugins[$plugin_name] ?? null) === 0 ? '0' : '2';
$lhlSaved = @parse_ini_file($abs_us_root . $us_url_root . 'usersc/plugins/plugins.ini.php', true);
if (($lhlSaved[$plugin_name] ?? null) !== $lhlExpected) {
    logger($user->data()->id, 'USPlugins', 'Localhost Login deactivation failed to persist in plugins.ini.php.');
    usError('Localhost Login is inactive in the database, but the manager could not save plugins.ini.php. Make the file writable and retry.');
    Redirect::to($us_url_root . 'users/admin.php?view=plugins');
}
logger($user->data()->id, 'USPlugins', $plugin_name . ' deactivated');
