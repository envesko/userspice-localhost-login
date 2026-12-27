<?php

require_once 'init.php';
if (!in_array($user->data()->id, $master_account)) {
    return;
}

include __DIR__ . '/plugin_info.php';
$db = DB::getInstance();

// Only explicit deletion removes the registration and its managed login hook.
$lhlStarted = false;
try {
    $lhlStarted = $db->beginTransaction();
    if ($lhlStarted) {
        $db->query(
            "DELETE FROM us_plugin_hooks WHERE folder = ? AND page = 'login.php'
               AND ((hook = 'hooks/loginbottom.php' AND position IN ('bottom', 'body'))
                    OR (hook = 'hooks/loginbody.php' AND position = 'body'))",
            [$plugin_name]
        );
        if (!$db->error()
            && !$db->query('DELETE FROM us_plugins WHERE plugin = ?', [$plugin_name])->error()
            && $db->commit()) {
            return;
        }
    }
} catch (PDOException $error) {
    // A driver exception and a false result both mean cleanup was not confirmed.
}

try {
    if ($lhlStarted && $db->inTransaction()) {
        $db->rollBack();
    }
} finally {
    // Returning here would let Plugin Manager remove the files and report success.
    usError('Localhost Login could not be deleted. Retry the operation.');
    Redirect::to($us_url_root . 'users/admin.php?view=plugins');
}
