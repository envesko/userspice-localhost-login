<?php
if (!isset($user, $master_account)) {
    return;
}
if (!in_array($user->data()->id, $master_account)) {
    Redirect::to($us_url_root . 'users/admin.php');
}

include __DIR__ . '/plugin_info.php';
require_once __DIR__ . '/functions.php';
if (!localhostLoginActive()) {
    usError('Localhost Login is inactive. Check activation in the Plugin Manager.');
    Redirect::to($us_url_root . 'users/admin.php?view=plugins');
    return;
}

$lhlFilter = "folder = ? AND page = 'login.php' AND position = 'body' AND hook = 'hooks/loginbody.php'";
$lhlHooks = $db->query("SELECT id, disabled FROM us_plugin_hooks WHERE $lhlFilter", [$plugin_name]);
$lhlHook = $lhlHooks->count() === 1 ? $lhlHooks->first() : null;
$lhlHidden = $lhlHook && $lhlHook->disabled == 1;

if (Server::get('REQUEST_METHOD') === 'POST' && filter_has_var(INPUT_POST, 'restore_login_link')) {
    if (!localhostLoginValidToken()) {
        usError('The request could not be verified. Please try again.');
    } elseif (!$lhlHidden || Input::get('restore_login_link', false) !== (string) $lhlHook->id) {
        usError('The login link has changed. Check its current status.');
    } else {
        $db->query(
            "UPDATE us_plugin_hooks SET disabled = 0 WHERE $lhlFilter AND id = ? AND disabled = 1",
            [$plugin_name, $lhlHook->id]
        );
        if ($db->error() || $db->count() !== 1) {
            usError('The login link could not be restored. Check its status and try again.');
        } else {
            logger($user->data()->id, 'USPlugins', 'Localhost Login link restored');
            usSuccess('Login link restored. It appears only on local sign-in pages while the plugin is active.');
        }
    }
    Redirect::to($us_url_root . 'users/admin.php?view=plugins_config&plugin=localhostlogin');
}
?>
<div class="content mt-3">
  <div class="row">
    <div class="col-sm-12">
      <a href="<?=$us_url_root?>users/admin.php?view=plugins">Return to the Plugin Manager</a>
      <h1>Localhost Login</h1>

      <div class="alert alert-warning" role="alert">
        <h5><i class="fas fa-exclamation-triangle"></i> Development Tool Only</h5>
        <p class="mb-0">Use only on an <strong>isolated local copy</strong>. This tool switches test accounts without a password or two-factor authentication. Never use it in production.</p>
      </div>

      <?php $lhlLocal = isLocalhost(); ?>
      <div class="card mb-4">
        <div class="card-header">
          <h5>Status on this request</h5>
        </div>
        <div class="card-body">
          <ul class="mb-3">
            <li>Plugin Manager status: <strong>active</strong></li>
            <li>UserSpice recognizes this request as local: <strong><?= $lhlLocal ? 'yes' : 'no' ?></strong></li>
            <li>Account picker: <strong><?= $lhlLocal ? 'available' : 'off' ?></strong></li>
            <li>Login link preference: <strong><?= !$lhlHook ? 'unavailable' : ($lhlHidden ? 'hidden' : 'enabled') ?></strong></li>
          </ul>
          <?php if ($lhlHidden) { ?>
            <form method="post" class="mb-3">
              <p id="lhl-restore-help" class="mb-2">Earlier versions hid this link on deactivation. If you hid it on purpose, leave it off. Hiding the link does not disable the account picker.</p>
              <input type="hidden" name="csrf" value="<?= Token::generate() ?>">
              <button type="submit" class="btn btn-primary" name="restore_login_link" value="<?= (int) $lhlHook->id ?>" aria-describedby="lhl-restore-help">Restore login link</button>
            </form>
          <?php } ?>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header">
          <h5>What This Plugin Does</h5>
        </div>
        <div class="card-body">
          <p>The Localhost Login plugin provides a convenient way to quickly switch between user accounts during local development without needing to remember passwords or go through the normal authentication flow.</p>

          <h6>Features:</h6>
          <ul>
            <li>Adds a <strong>Localhost Login</strong> link below the sign-in form</li>
            <li>Provides a searchable list of test accounts</li>
            <li>Lets you switch between test accounts</li>
            <li>Bypasses password requirements and 2FA</li>
            <li>All login attempts are logged for auditing</li>
          </ul>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header">
          <h5>Security</h5>
        </div>
        <div class="card-body">
          <p>The login link and account picker require an active plugin and a local request as determined by UserSpice <code>isLocalhost()</code>.</p>
          <ul>
            <li>Deactivate Localhost Login in the Plugin Manager to turn off both the link and direct access to the picker.</li>
            <li>Hiding the login link only changes the sign-in page.</li>
            <li>UserSpice checks the form token and logs login attempts and denied access to the picker.</li>
          </ul>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header">
          <h5>How to Use</h5>
        </div>
        <div class="card-body">
          <ol>
            <li>Activate <strong>Localhost Login</strong> in the Plugin Manager on your isolated development copy</li>
            <li>Open your site on <strong>localhost</strong></li>
            <li>Navigate to the login page</li>
            <li>Choose <strong>Localhost Login</strong> below the sign-in form</li>
            <li>Find the test account in the searchable list and sign in</li>
          </ol>
        </div>
      </div>
    </div> <!-- /.col -->
  </div> <!-- /.row -->
</div>
