<?php

require_once 'init.php';
if (!in_array($user->data()->id, $master_account)) {
    return;
}

include __DIR__ . '/plugin_info.php';
$db = DB::getInstance();
$registration = $db->query('SELECT id FROM us_plugins WHERE plugin = ?', [$plugin_name])->first();
if (!$registration || !$db->update('us_plugins', $registration->id, ['status' => 'active'])) {
    usError('Localhost Login could not be activated.');
    Redirect::to($us_url_root . 'users/admin.php?view=plugins');
}
logger($user->data()->id, 'USPlugins', $plugin_name . ' activated');
