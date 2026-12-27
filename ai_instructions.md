# Localhost Login

Keep `localhostlogin` confined to isolated local development with synthetic accounts. Both the link and every request to `files/index.php` require stock `isLocalhost()` and `localhostLoginActive()` before any account data or submissions are processed. UserSpice reads `plugins.ini.php` into `$usplugins` for dispatch. Require both the active value `1` there and `pluginActive('localhostlogin', true)` for the active database registration. If either is missing or inactive, keep both entry points off. Preserve the picker's signed-in redirect, token check, test account switch and audit log.

On UserSpice 6.2.1, `hooks/loginbody.php` loads `hooks/loginbottom.php` once during normal sign-in. A disabled hook hides only the link. The renderer uses JavaScript to place the link below the sign-in options in both layouts.

`files/picker.php` keeps the stock `permissions = 1` filter and pages by ID. It fetches up to seven rows to display six and detect another page. Stock names and usernames lack indexes, so a text prefix search can scan the entire users table. There are no schema changes.

The manager runs `install.php`, `activate.php` and `migrate.php` in order. Active updates can run migration alone. Migration `00001` moves the hook to `body` and records success in `us_plugins.updates`. Legacy deactivation and manual hiding set the same flag. Preserve it in both cases. Show the restore notice only when activation moves a disabled hook from `bottom`.

Migration failures roll back hook and history changes. Spice Shaker receives a JSON error and admin pages show an error after redirect. `uninstall.php` preserves registration, history and link preference and reports a failed INI save. Only `delete.php` removes the registration and managed hook. UserSpice manages the plugin directory and the INI entry.
