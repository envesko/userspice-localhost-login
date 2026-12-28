<?php

require_once 'init.php';
if (!in_array($user->data()->id, $master_account)) {
    return;
}

include __DIR__ . '/plugin_info.php';
$db = DB::getInstance();
$registration = $db->query('SELECT id FROM us_plugins WHERE plugin = ?', [$plugin_name]);
if ($registration->error()) {
    usError('Localhost Login could not check its registration.');
    Redirect::to($us_url_root . 'users/admin.php?view=plugins');
}
if ($registration->count()) {
    return;
}

if (!$db->insert('us_plugins', ['plugin' => $plugin_name, 'status' => 'installed'])) {
    usError('Localhost Login could not be installed.');
    Redirect::to($us_url_root . 'users/admin.php?view=plugins');
}
logger($user->data()->id, 'USPlugins', $plugin_name . ' installed');

// The manager runs migrate.php after activation, including on a fresh install.
// Register the link there so an in-place update uses exactly the same logic.
