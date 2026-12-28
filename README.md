# UserSpice Localhost Login Plugin

**For isolated local development only.** This plugin lets you sign in as a test user without a password or two-factor code. Keep it off shared and production sites.

## Changes in 1.0.4

**Released December 27, 2026.** The account switcher was tested with UserSpice 6.2.1 on PHP 8.3 and 8.4.

- Activate the plugin on localhost. No additional configuration is needed.
- The **Localhost Login** button appears below the sign-in options in both login layouts.
- Search for a test account by name, username or ID. The picker shows up to six accounts per page.
- Deactivating the plugin turns off the button, the picker and search.

**Upgrading from 1.0.2 or 1.0.3?** [Read the upgrade steps](#upgrading-from-102-or-103) before replacing the files.

## About

Localhost Login lets you switch between test accounts while you build a UserSpice site. Choose an account on the login page to see the site with that user's permissions.

Download UserSpice from [userspice.com](https://userspice.com/).

## Setting Up

### Recommended (via Spice Shaker)

1. Open **Spice Shaker** in the UserSpice Admin Dashboard.
2. Search for **Localhost Login** and select **1.0.4** when shown. Otherwise, [install it manually](#manually).
3. Choose **Download**, then **Check it Out!**.
4. In **Plugin Manager**, install **Localhost Login** if prompted and activate it.

### Manually

1. Download and extract [localhostlogin.zip](https://github.com/envesko/userspice-localhost-login/releases/download/v1.0.4/localhostlogin.zip) attached to the 1.0.4 GitHub release.
2. Copy the `localhostlogin` folder into `usersc/plugins/`. The manifest should be at `usersc/plugins/localhostlogin/info.xml`.
3. In **Plugin Manager**, install **Localhost Login** and activate it.

### First visit

When signed out, open the login page on localhost. Choose **Localhost Login** below the usual sign-in options. Select **Log in** beside a test account to sign in as that user.

## Upgrading from 1.0.2 or 1.0.3

An active installation makes the picker available on local requests as soon as you upgrade, even if it was previously unavailable. Deactivate the plugin first if it should stay off.

- **Active installation.** Select **1.0.4** in Spice Shaker when shown. For a manual update, extract [localhostlogin.zip](https://github.com/envesko/userspice-localhost-login/releases/download/v1.0.4/localhostlogin.zip), replace the files in place and open the UserSpice update checker once the last check is more than three hours old.
- **Previously hidden button.** Older versions hid the button on deactivation. The upgrade preserves that preference. To show it again, open **Configure** and choose **Restore login link**.
- **Deactivation.** Hiding the button only changes the login page. Deactivate the plugin to turn off the picker as well. Reactivating preserves the link preference.

If the button is missing, open **Configure** to check whether UserSpice recognizes the request as local and whether the login link is enabled.

If Plugin Manager cannot save `plugins.ini.php`, it may still display **Active** after deactivation. The picker stays off while the activation records disagree. Make the file writable and retry deactivation.

### Rolling back an active installation to 1.0.3

Before upgrading, save the 1.0.3 plugin folder, its local opt-in setting, the `localhostlogin` entry in `plugins.ini.php` and the matching rows in `us_plugins` and `us_plugin_hooks`.

1. Pause local requests. Replace the entire `usersc/plugins/localhostlogin/` directory with the saved 1.0.3 folder. Extracting over 1.0.4 leaves nine extra files, including `migrate.php`, which can undo the hook repair. Keep the registration and INI entry active. Deactivating and reactivating 1.0.3 can make a hidden link visible.
2. In `us_plugin_hooks`, find the single row for `folder = 'localhostlogin'`, `page = 'login.php'`, `position = 'body'` and `hook = 'hooks/loginbody.php'`. Check its ID and `disabled` value against the backup. If the row is missing, duplicated or different, reconcile it with the backup before proceeding.
3. On that same ID, change only `position` to `bottom` and `hook` to `hooks/loginbottom.php`. Verify that exactly one row changed and `disabled` stayed the same (`0` for visible, `1` for hidden).
4. For an exact rollback, restore the saved `updates` and `last_check` values on the `us_plugins` row for `plugin = 'localhostlogin'`. Preserve earlier history. If you keep migration `00001` recorded, the next 1.0.4 upgrade still repairs the mapping without adding a second marker.
5. Restore the original 1.0.3 local opt-in setting and resume requests. With that opt-in enabled, check the signed-out login page on localhost in **Bottom of Forms**. Expect one link below the form when visible and none when hidden. Check ordinary sign-in too.

## Switching accounts

Search by the start of a username, first name, last name or full name. Enter `123` or `#123` for an exact user ID. Enter `@123` to find usernames starting with those digits.

**Previous** and **Next** keep your search. On large sites, an exact ID is usually fastest because a name search can scan the users table.

With JavaScript enabled, press **Enter** in the search field to search. Use **Up** and **Down** to move through the results. Press **Enter** on **Log in** to select the focused account. **Escape** clears the search. Search and paging also work without JavaScript.

## Local regression test

1. On a local test site, activate the plugin and open the login page while signed out. Check both sign-in layouts. Each should show one **Localhost Login** button below the sign-in options.
2. Choose a test account, reload the account page and confirm the selected identity. Check that the UserSpice log recorded one selection.
3. Sign out and reopen the picker. In a separate admin browser, deactivate the plugin. Check that the button disappears when you reload the login page and that the open picker clears its results on the next search.
4. Reactivate the plugin and repeat the search. The matching test account should return.

## Questions or Issues

Open a GitHub issue for a bug or feature request. Include the plugin, UserSpice and PHP versions when reporting a bug. Please discuss new features in an issue before opening a pull request.

Check PHP changes with PHP CS Fixer using the included `.php-cs-fixer.php` configuration.

```text
@PSR2, @Symfony, -phpdoc_annotation_without_dot, -phpdoc_no_alias_tag, -phpdoc_separation, -yoda_style
```

For general UserSpice help, visit the [UserSpice Discord](https://discord.gg/j25FeHu).

---

© 2026 **Envesko**. [Envesko](https://envesko.com/) develops and maintains this plugin under the [MIT License](LICENSE).
