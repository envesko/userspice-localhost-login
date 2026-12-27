<?php

// Both the plugin manager and the downloader include this after bootstrapping UserSpice.
if (!isset($user, $master_account) || !in_array($user->data()->id, $master_account)) {
    return;
}

// The update checker includes multiple plugins in the same scope.
(static function ($activating, $downloading, $zipFile, $newCrc) use ($user, $abs_us_root, $us_url_root) {
    include __DIR__ . '/plugin_info.php';
    $db = DB::getInstance();
    $suggestRestore = false;
    $started = false;
    try {
        $started = $db->beginTransaction();
        if (!$started) {
            throw new RuntimeException('Could not start the migration.');
        }
        $registration = $db->query(
            "SELECT id, updates FROM us_plugins WHERE plugin = ? AND status = 'active' FOR UPDATE",
            [$plugin_name]
        );
        if ($registration->error() || $registration->count() > 1) {
            throw new RuntimeException('Could not read the active registration.');
        }
        if (!$registration->count()) {
            $db->rollBack();
            return;
        }

        $record = $registration->first();
        $history = ($record->updates ?? '') === '' ? [] : json_decode($record->updates);
        if (!is_array($history)) {
            throw new RuntimeException('Invalid migration history.');
        }

        // Keep the existing row and its manual preference. registerHooks() enables matches.
        $links = $db->query(
            "SELECT id, position, hook, disabled FROM us_plugin_hooks
             WHERE folder = ? AND page = 'login.php'
               AND ((hook = 'hooks/loginbottom.php' AND position IN ('bottom', 'body'))
                    OR (hook = 'hooks/loginbody.php' AND position = 'body'))
             ORDER BY disabled DESC, hook = 'hooks/loginbody.php' DESC, position = 'body' DESC, id FOR UPDATE",
            [$plugin_name]
        )->results();
        if ($db->error()) {
            throw new RuntimeException('Could not read the login hook.');
        }

        if (!$links) {
            registerHooks(['login.php' => ['body' => 'hooks/loginbody.php']], $plugin_name);
            if ($db->error()) {
                throw new RuntimeException('Could not register the login hook.');
            }
        } else {
            $link = array_shift($links);
            // Legacy deactivation and a manual disable leave the same flag.
            // Mention the choice only on the activation that moves the old link.
            $suggestRestore = $activating && $link->position === 'bottom' && $link->disabled == 1;
            if ($link->hook !== 'hooks/loginbody.php' && !$db->update('us_plugin_hooks', $link->id, [
                'position' => 'body',
                'hook' => 'hooks/loginbody.php',
            ])) {
                throw new RuntimeException('Could not move the login hook.');
            }
            foreach ($links as $duplicate) {
                if ($db->query('DELETE FROM us_plugin_hooks WHERE id = ?', [$duplicate->id])->error()) {
                    throw new RuntimeException('Could not remove a duplicate login hook.');
                }
            }
        }

        if (!in_array('00001', $history, true)) {
            $history[] = '00001';
            if (!$db->update('us_plugins', $record->id, [
                'updates' => json_encode($history),
                'last_check' => date('Y-m-d H:i:s'),
            ])) {
                throw new RuntimeException('Could not save the migration history.');
            }
        }
        if (!$db->commit()) {
            throw new RuntimeException('Could not commit the migration.');
        }
    } catch (RuntimeException $error) {
        if ($started && $db->inTransaction()) {
            $db->rollBack();
        }
        logger($user->data()->id, 'Migrations', 'Localhost Login migration failed. ' . $error->getMessage());
        $message = 'Localhost Login could not update its login hook. Check the log and retry the update.';
        if ($downloading) {
            // Exiting here skips the stock downloader's cleanup and success response.
            // Only remove its own verified archive, including the parsers fallback.
            $dirs = [realpath(sys_get_temp_dir()), realpath($abs_us_root . $us_url_root . 'users/parsers')];
            if (is_string($zipFile) && is_file($zipFile) && !is_link($zipFile)
                && in_array(realpath(dirname($zipFile)), $dirs, true)
                && preg_match('/^(?:userspice_[a-z0-9]+|use[0-9a-f]+\.tmp)(?:\.zip)?$/iD', basename($zipFile))
                && $newCrc === base64_encode(hash_file('sha256', $zipFile))) {
                @unlink($zipFile);
            }
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['success' => false, 'error' => $message]));
        }
        usError($message);
        Redirect::to($us_url_root . 'users/admin.php?view=plugins');
    }
    if ($suggestRestore) {
        usMessage('Localhost Login kept the link hidden. To show it, open Configure and choose Restore login link.');
    }
})(
    !empty($activate),
    function_exists('usOpenTempZipFile') && isset($mig) && is_string($mig) && realpath($mig) === __FILE__,
    $zipFile ?? null,
    $newCrc ?? null
);
