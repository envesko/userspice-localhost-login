<?php

// Run from the plugin root with python3 .github/tests/browser.py ../userspice.zip.
// See browser.Dockerfile for image builds. These checkpoints run outside the site.
require __DIR__.'/bootstrap.php';

$step = $argv[1] ?? '';
check(in_array($step, [
    'installed', 'active', 'browsed', 'switched', 'limited', 'inactive', 'reactivated', 'hidden', 'restored', 'delete-failed', 'deleted',
], true), 'Unknown lifecycle checkpoint.');
$plugins = '/site/usersc/plugins';
$init = hash_file('sha256', '/site/users/init.php');
check($init !== false, 'Missing installer configuration.');
$registrations = $db->query("SELECT id, status, updates, last_check FROM us_plugins
    WHERE plugin = 'localhostlogin'")->fetchAll();
$hooks = $db->query("SELECT id, page, position, hook, disabled FROM us_plugin_hooks
    WHERE folder = 'localhostlogin'")->fetchAll();

if ($step === 'installed') {
    check(!$registrations && !$hooks, 'Expected a fresh installation.');
    seedAccounts($db);
    check(file_put_contents(__DIR__.'/init.sha256', $init) === 64, 'Save the initial configuration digest.');
    exit;
}
check($init === file_get_contents(__DIR__.'/init.sha256'), 'Plugin lifecycle changed users/init.php.');
$ini = parse_ini_file($plugins.'/plugins.ini.php')['localhostlogin'] ?? null;
$selections = $db->query("SELECT user_id FROM logs WHERE logtype = 'Localhost Login'
    AND lognote = 'Authenticated via Localhost Dropdown' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$beforeSelection = in_array($step, ['active', 'browsed'], true);
check($selections === ($beforeSelection ? [] : [3]), 'Expected a single audited switch to the signup account.');

// Preserve the operator's ordinary login attempts. A successful switch can
// produce one rate-limit row per identifier, independently of login_attempt.
$logins = $db->query("SELECT id, success FROM us_rate_limits WHERE action = 'login_attempt' ORDER BY id")->fetchAll();
$switches = $db->query("SELECT id, success FROM us_rate_limits WHERE action = 'localhostlogin_switch' ORDER BY id")->fetchAll();
if ($step === 'active') {
    check(!empty($logins), 'Expected the operator login to be counted.');
    check(file_put_contents(__DIR__.'/logins.json', json_encode($logins)) !== false, 'Save login counters.');
}
check(json_encode($logins) === file_get_contents(__DIR__.'/logins.json'), 'Switching changed ordinary login counters.');
if ($beforeSelection) {
    check(!$switches, 'Navigation or search spent a switch attempt.');
} elseif ($step === 'switched') {
    check(array_unique(array_column($switches, 'success')) === [1], 'Expected an independent successful switch.');
    check(file_put_contents(__DIR__.'/switches.json', json_encode($switches)) !== false, 'Save switch counters.');
} else {
    $successes = array_filter($switches, static fn ($row) => $row['success'] === 1);
    check(json_encode($successes) === file_get_contents(__DIR__.'/switches.json'), 'Unexpected additional successful switch.');
}
if ($step === 'browsed') {
    check((int) $db->query('SELECT debug FROM settings WHERE id = 1')->fetchColumn() === 1, 'Expected debug mode 1.');
}
if ($step === 'limited') {
    check($db->query("SELECT COUNT(*) FROM logs WHERE logtype = 'RateLimit'
        AND lognote LIKE 'Rate limit (total attempts) exceeded for localhostlogin_switch on %'")->fetchColumn() > 0,
        'Expected UserSpice to enforce the configured total on the switch action.');
}

if ($step === 'delete-failed') {
    // The manager already wrote 0 before including delete.php.
    check($ini === '0' && is_file($plugins.'/localhostlogin/delete.php') && count($registrations) === 1
        && $registrations[0]['status'] === 'uninstalled' && count($hooks) === 1,
        'Failed cleanup must keep the inactive registration, hook and plugin files for retry.');
    $db->exec('DROP TABLE hold_registration');
    exit;
}

if ($step === 'deleted') {
    check($ini === '0' && !$registrations && !$hooks && !is_dir($plugins.'/localhostlogin'),
        'Delete must remove the registration, hook and disposable plugin directory.');
    exit;
}

$inactive = $step === 'inactive';
check(count($registrations) === 1 && count($hooks) === 1, 'Expected one registration and one hook.');
$record = $registrations[0];
$hook = $hooks[0];
check($ini === ($inactive ? '2' : '1') && $record['status'] === ($inactive ? 'uninstalled' : 'active'),
    'Plugin Manager and registration disagree.');
check(json_decode($record['updates'], true, 512, JSON_THROW_ON_ERROR) === ['00001'] && $record['last_check'],
    'Expected one migration and a last check.');
check($hook['page'] === 'login.php' && $hook['position'] === 'body' && $hook['hook'] === 'hooks/loginbody.php'
    && (int) $hook['disabled'] === (int) ($step === 'hidden'), 'Incorrect login hook or saved preference.');

$state = __DIR__.'/activation.json';
$ids = [$record['id'], $hook['id']];
if ($step === 'active') {
    check(file_put_contents($state, json_encode([$ids, $record['last_check']])) !== false, 'Save activation state.');
} else {
    [$original, $checked] = json_decode(file_get_contents($state), true, 512, JSON_THROW_ON_ERROR);
    check($ids === $original, 'Activation replaced the registration or hook.');
    check(!$inactive || $checked === $record['last_check'], 'Deactivation changed the last check.');
}

if ($step === 'restored') {
    // Reject the second DELETE after the hook has been removed in the transaction.
    $db->exec('CREATE TABLE hold_registration (id INT PRIMARY KEY, FOREIGN KEY (id) REFERENCES us_plugins(id))');
    $db->exec('INSERT INTO hold_registration VALUES ('.(int) $record['id'].')');
}

if ($step === 'reactivated') {
    // Model an administrator hiding the link before the next manager cycle.
    $hide = $db->prepare('UPDATE us_plugin_hooks SET disabled = 1 WHERE id = ? AND disabled = 0');
    $hide->execute([$hook['id']]);
    check($hide->rowCount() === 1, 'Set the hidden-link fixture.');
}
