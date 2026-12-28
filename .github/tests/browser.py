"""Run from the plugin root with Python 3.10+ and a local Linux Docker engine.

Use UserSpice 6.2.1 (latest.zip from mudmin/releases at
a8b0e18c8a2fecba9733f7b93050060b1442dd50), saved outside the plugin directory.
Build the two targets and cache MySQL as shown in browser.Dockerfile, then run

    python3 .github/tests/browser.py ../userspice.zip

The run is offline. No host ports, site mounts or existing databases are used.
"""
import argparse
import hashlib
import io
import os
import re
import secrets
import subprocess
import tarfile
import zipfile
from contextlib import ExitStack
from pathlib import Path

TESTS = Path(__file__).resolve().parent
PLUGIN = TESTS.parents[1]
STOCK = "fb09ec62c98f0a1b53c2b9981a2ac99ffe2839d8b29ae8887aa30b118b6ed108"
STEPS = ("installed", "active", "browsed", "switched", "limited",
         "inactive", "reactivated", "hidden", "restored", "delete-failed", "deleted")
RUNTIME = (
    "activate.php", "configure.php", "delete.php", "footer.php", "functions.php", "header.php",
    "info.xml", "install.php", "logo.png", "migrate.php", "plugin_info.php", "uninstall.php", "update.php",
    "hooks/loginbody.php", "hooks/loginbottom.php",
    "files/index.php", "files/picker.php", "files/picker.css", "files/picker.js",
)

# Playwright runs beside PHP in the isolated network. Each checkpoint waits for
# the CLI assertions before the browser changes the fixture again.
CHECKS = r"""
const { chromium } = require('playwright-core');
const { randomBytes } = require('node:crypto');
const { createInterface } = require('node:readline');
const input = createInterface({ input: process.stdin })[Symbol.asyncIterator]();
const origin = 'http://localhost:8080';
const login = '/users/login.php';
const picker = '/usersc/plugins/localhostlogin/files/index.php';
const localLink = 'a[href$="' + picker + '"]';
const password = () => 'Zq8!' + randomBytes(16).toString('hex');
let stage = 'starting Chromium';
let posts = 0;
const errors = [];

class CheckFailed extends Error {}

function check(ok, reason) {
    if (!ok) throw new CheckFailed(reason);
}

async function checkpoint(name) {
    check(!errors.length, 'uncaught browser error or local HTTP failure');
    console.log(name);
    check((await input.next()).value === 'ok', 'PHP checkpoint failed');
}

async function pageFor(browser) {
    const page = await browser.newPage({serviceWorkers: 'block', reducedMotion: 'reduce'});
    page.setDefaultTimeout(15000);
    await page.route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    page.on('pageerror', error => errors.push(error.name));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(response.status());
    });
    page.on('request', request => {
        if (request.method() === 'POST' && request.url() === origin + picker) posts++;
    });
    return page;
}

async function visit(page, path) {
    const response = await page.goto(origin + path);
    check(response.ok(), 'navigation failed');
}

async function fill(page, fields) {
    for (const [id, value] of Object.entries(fields)) await page.locator('#' + id).fill(value);
}

async function install(admin, guest) {
    stage = 'installing UserSpice';
    const operator = password();
    await visit(admin, '/install/index.php?step=2');
    await admin.locator('#timezone').selectOption('Europe/London');
    await fill(admin, {dbh: '127.0.0.1', dbu: 'lhl', dbn: process.env.MYSQL_DATABASE,
        dbp: process.env.MYSQL_PASSWORD});
    await admin.locator('#btnInstall').click();
    await fill(admin, {site_name: 'Loopback Fixture', admin_username: 'fixtureoperator',
        admin_email: 'operator@example.invalid', admin_password: operator,
        admin_confirm_password: operator, admin_fname: 'Fixture', admin_lname: 'Operator'});
    await admin.locator('#btnFinalize').click();
    await admin.locator('#btnCleanup').click();
    await admin.waitForURL(origin + login);

    stage = 'creating the test account';
    await visit(guest, '/users/join.php');
    const signup = password();
    await fill(guest, {username: 'cobaltfixture', fname: 'Cobalt', lname: 'Fixture',
        email: 'cobaltfixture@example.invalid', password: signup, confirm: signup.slice(0, -1)});
    // Stock signup validates the confirmation on keyup.
    await guest.locator('#confirm').pressSequentially(signup.slice(-1));
    await guest.locator('#password_match_met_icon').waitFor();
    await guest.locator('#score_met_icon').waitFor();
    await guest.locator('#payment-form button[type=submit]').click();
    await guest.waitForURL(url => url.pathname === '/users/complete.php');
    await checkpoint('installed');

    stage = 'signing in the fixture operator';
    await fill(admin, {username: 'fixtureoperator', password: operator});
    await admin.locator('#login-form button[type=submit]').click();
    await admin.waitForURL(url => url.pathname === '/users/admin.php');
}

async function manage(admin, action, expectFailure = false) {
    stage = 'Plugin Manager ' + action;
    await visit(admin, '/users/admin.php?view=plugins');
    const row = admin.locator('tr[data-plugin-name]:has(input[name=plugin][value=localhostlogin])');
    if (action === 'delete') {
        admin.once('dialog', dialog => dialog.type() === 'confirm' &&
            dialog.message().includes('plugin files will be deleted') ? dialog.accept() : dialog.dismiss());
    }
    await row.locator('button[name=' + action + ']').click();
    if (expectFailure) {
        await admin.locator('.us-toast').filter({hasText: 'Localhost Login could not be deleted'}).waitFor();
        check(await row.locator('button[name=delete]').isVisible(), 'delete must be retryable');
        check(!await admin.locator('.us-toast').filter({hasText: 'has been deleted'}).count(), 'false delete success');
        return;
    }
    if (action === 'delete') {
        await row.waitFor({state: 'detached'});
    } else {
        const next = action === 'activate' ? 'deactivate' : 'activate';
        await row.locator('button[name=' + next + ']').waitFor();
    }
    check(!await admin.locator('.us-bar-danger, .alert-danger:visible').count(), 'manager error');
}

async function setting(admin, name, value) {
    stage = 'setting ' + name;
    await visit(admin, '/users/admin.php?view=general');
    const select = admin.locator('select#' + name);
    if (await select.inputValue() !== value) {
        const saved = admin.waitForResponse(r => r.url() === origin + '/users/parsers/admin_settings.php'
            && r.request().method() === 'POST' && r.ok());
        await select.selectOption(value);
        await saved;
        await admin.reload();
    }
    check(await select.inputValue() === value, 'setting did not persist');
}

async function setLoginLimit(admin) {
    stage = 'saving the site login threshold';
    await visit(admin, '/users/admin.php?view=rate_limits');
    const total = admin.locator('input[name="limits[login_attempt][total_max]"]');
    await total.fill('1');
    await admin.locator('button[name=update_rate_limits]').click();
    await admin.waitForURL(url => url.searchParams.has('cb'));
    check(await total.inputValue() === '1', 'site login threshold did not persist');
}

async function openPicker(page, layout) {
    stage = 'checking login layout ' + layout;
    await visit(page, login);
    await page.waitForFunction(() => document.activeElement.id === 'username');
    const link = page.getByRole('link', {name: 'Localhost Login', exact: true});
    check(await page.locator(localLink).count() === 1 && await link.isVisible(), 'expected one local link');
    const form = page.locator('#loginModal #login-form');
    const email = page.locator('#loginModal a[href$="/users/passwordless.php"]');
    const register = page.locator('#loginModal a[href$="/users/join.php"]');
    const order = layout === '0' ? [email, form, link, register] : [form, email, link, register];
    let bottom = 0;
    for (const control of order) {
        const box = await control.boundingBox();
        check(box && box.y + 1 >= bottom, 'sign-in options must precede Localhost Login and Register');
        bottom = box.y + box.height;
    }
    await register.focus();
    await page.keyboard.press('Shift+Tab');
    check(await link.evaluate(el => el.matches(':focus-visible')), 'link is out of keyboard order');
    await page.keyboard.press('Enter');
    await page.waitForURL(origin + picker);
    await page.locator('#ll-search:focus').waitFor();
    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'picker overflow');
}

async function results(page, expected) {
    await page.locator('#ll-results:not([aria-busy]) #ll-page').waitFor();
    const ids = await page.locator('#ll-page .ll-action').evaluateAll(nodes => nodes.map(n => n.value));
    check(ids.join() === expected, 'expected IDs [' + expected + '], got [' + ids.join() + ']');
}

async function search(page, query, expected) {
    stage = 'searching for ' + query;
    await page.locator('#ll-search').fill(query);
    await page.keyboard.press('Enter');
    await results(page, expected);
}

function pickerPost(page) {
    return page.waitForResponse(r => r.url() === origin + picker && r.request().method() === 'POST');
}

async function choose(page) {
    stage = 'checking paging and keyboard selection';
    const first = '1,3,5,6,7,8';
    await results(page, first);
    await page.keyboard.press('Tab');
    check(await page.locator('#ll-filter button:focus-visible').count(), 'Tab to Search');
    await page.keyboard.press('Tab');
    check(await page.locator('.ll-action[value="1"]:focus-visible').count(), 'Tab to first result');
    await page.keyboard.press('ArrowUp');
    check(await page.locator('#ll-search:focus').count(), 'Up returns to search');

    await search(page, 'dev', '13,14,15,16,17,18');
    await page.getByRole('link', {name: 'Next'}).click();
    await results(page, '19,20,99993');
    check(!await page.locator('#ll-page a[href*="after="]').count(), 'unexpected next page');
    await page.getByRole('link', {name: 'Previous'}).click();
    await results(page, '13,14,15,16,17,18');
    check(await page.locator('#ll-search').inputValue() === 'dev', 'paging lost the search');
    await search(page, 'excluded', '');
    await page.getByText('No matching accounts', {exact: true}).waitFor();
    await page.keyboard.press('Escape');
    await results(page, first);
    check(await page.locator('#ll-search').inputValue() === '', 'Escape did not clear search');
    for (const term of ['aurora.q', 'Quarr', 'Aurora Q', '99997', '#99997']) {
        await search(page, term, '99997');
    }
    await search(page, '12345', '');
    await search(page, '@123', '9');
    await search(page, "O'B", '10');
    await search(page, "L'O", '99993');
    const literal = 'Spring <Test> & Demo';
    await search(page, literal, '12');
    // A GET may filter the list but must never select an account.
    await visit(page, picker + '?' + new URLSearchParams({q: literal, username: '3'}));
    await results(page, '12');
    check(await page.locator('#ll-search').inputValue() === literal, 'search did not round-trip literally');
    check(await page.locator('#ll-page bdi').last().innerText() === 'Avery ' + literal, 'escaped display name');
    check(await page.locator('#login-form').getAttribute('method') === 'post', 'selection must use POST');
    await search(page, '%', '');
    await search(page, '_', '');
    await search(page, 'test_%', '8');
    await search(page, 'cobalt', '3,5');
    check(posts === 0, 'search submitted a login');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('ArrowDown');
    check(await page.locator('.ll-action[value="5"]:focus-visible').count(), 'Down missed the second row');
    await page.keyboard.press('ArrowUp');
    const choice = page.getByRole('button', {name: 'Log in as cobaltfixture, ID 3', exact: true});
    check(await choice.evaluate(el => el.matches(':focus-visible')), 'wrong selected action');
    await checkpoint('browsed');
    stage = 'checking the debug mode 1 switch redirect';
    const submitted = pickerPost(page);
    await page.keyboard.press('Enter');
    const response = await submitted;
    check(response.status() === 302, 'expected a redirect, received HTTP ' + response.status());
    check(new URL(response.headers().location, origin + picker).pathname === '/users/index.php',
        'wrong switch destination');
    stage = 'checking the selected identity';
    await page.waitForURL(url => !url.pathname.endsWith(picker));
    if (new URL(page.url()).pathname !== '/users/account.php') {
        stage = 'following the stock account link';
        await page.locator('main a[href$="users/account.php"]').click();
    }
    await page.waitForURL(origin + '/users/account.php');
    const identity = page.locator('span.idd');
    check((await identity.innerText()).trim() === '@cobaltfixture', 'wrong account');
    await page.reload();
    check((await identity.innerText()).trim() === '@cobaltfixture' && posts === 1, 'account reload or duplicate POST');
    await visit(page, '/users/logout.php');
}

async function checkLimit(page) {
    await visit(page, picker);
    await search(page, 'cobaltfixture', '3');
    stage = 'checking the second switch at the site limit';
    const submitted = pickerPost(page);
    await page.getByRole('button', {name: 'Log in as cobaltfixture, ID 3', exact: true}).click();
    const response = await submitted;
    check(posts === 2 && response.status() < 500, 'expected a handled second POST');
    check(new URL(response.headers().location || picker, origin + picker).pathname !== '/users/index.php',
        'limited switch returned the success redirect');
    await visit(page, login);
    await page.locator('#loginModal.show #login-form').waitFor();
    await checkpoint('limited');
}

async function noLink(page) {
    await visit(page, login);
    await page.locator('#loginModal.show #login-form').waitFor();
    check(!await page.locator(localLink).count(), 'unexpected login link');
}

async function denied(page, headers = {}) {
    const response = await page.request.get(origin + picker, {headers, maxRedirects: 0});
    check(response.status() === 302 && new URL(response.headers().location, origin + picker).href === origin + login,
        'direct picker access must return to login');
}

async function run(browser) {
    const admin = await pageFor(browser);
    const guest = await pageFor(browser);
    await install(admin, guest);
    await manage(admin, 'activate');
    await checkpoint('active');
    await setting(admin, 'email_login', '1');
    await setting(admin, 'social_login_location', '0');
    await setLoginLimit(admin);
    await setting(admin, 'debug', '1');
    await openPicker(guest, '0');
    await choose(guest);
    await checkpoint('switched');
    await checkLimit(guest);

    stage = 'checking the local-only restriction';
    // A forwarded request must stay ineligible, even on our private loopback.
    const forwarded = {Via: '1.1 fixture'};
    await guest.setExtraHTTPHeaders(forwarded);
    await noLink(guest);
    await denied(guest, forwarded);
    await guest.setExtraHTTPHeaders({});

    await setting(admin, 'social_login_location', '1');
    await guest.setViewportSize({width: 390, height: 844});
    await openPicker(guest, '1');
    await manage(admin, 'deactivate');
    await checkpoint('inactive');
    stage = 'checking an open picker after deactivation';
    await guest.locator('#ll-search').fill('cobalt');
    await guest.locator('#ll-results').getByText(/Could not load accounts/).waitFor();
    check(!await guest.locator('.ll-action').count(), 'stale actions after deactivation');
    await noLink(guest);
    await denied(guest);

    await manage(admin, 'activate');
    await openPicker(guest, '1');
    await search(guest, 'cobaltfixture', '3');
    await checkpoint('reactivated');
    await manage(admin, 'deactivate');
    await manage(admin, 'activate');
    await checkpoint('hidden');
    stage = 'restoring the hidden login link';
    await noLink(guest);
    await visit(guest, picker);
    await search(guest, 'cobaltfixture', '3');
    await visit(admin, '/users/admin.php?view=plugins_config&plugin=localhostlogin');
    await admin.getByRole('button', {name: 'Restore login link'}).click();
    await admin.locator('.us-toast').filter({hasText: 'Login link restored'}).waitFor();
    await openPicker(guest, '1');
    await checkpoint('restored');

    await manage(admin, 'deactivate');
    await manage(admin, 'delete', true);
    await checkpoint('delete-failed');
    await manage(admin, 'delete');
    await noLink(guest);
    check(posts === 2, 'expected one accepted and one limited POST');
    await checkpoint('deleted');
}

(async () => {
    const browser = await chromium.launch({executablePath: '/usr/bin/chromium-headless-shell',
        args: ['--disable-background-networking', '--disable-dev-shm-usage']});
    try {
        await run(browser);
    } finally {
        await browser.close();
        process.stdin.destroy();
    }
})().catch(error => {
    // Playwright call logs can contain installer fields. Report the stage only.
    process.stdin.destroy();
    console.error(stage + ': ' + (error instanceof CheckFailed ? error.message : error.name));
    process.exitCode = 1;
});
"""


def fixture(archive):
    """Stream only stock files, plugin runtime files and separate CLI checks."""
    stock = archive.read_bytes()
    if hashlib.sha256(stock).hexdigest() != STOCK:
        raise ValueError("Expected the unmodified UserSpice 6.2.1 release ZIP")
    bundle = io.BytesIO()
    with zipfile.ZipFile(io.BytesIO(stock)) as source, tarfile.open(fileobj=bundle, mode="w") as tar:
        def add(name, data):
            entry = tarfile.TarInfo(name)
            entry.size = len(data)
            tar.addfile(entry, io.BytesIO(data))

        for entry in source.infolist():
            if not entry.is_dir():
                add("site/" + entry.filename, source.read(entry))
        for name in RUNTIME:
            path = PLUGIN / name
            if path.resolve() != path or not path.is_file():
                raise ValueError(f"Expected a regular plugin file at {name}")
            add("site/usersc/plugins/localhostlogin/" + name, path.read_bytes())
        for name in ("bootstrap.php", "localhostlogin.php"):
            add("tmp/checks/" + name, (TESTS / name).read_bytes())
    return bundle.getvalue()


def docker(*args, data=None, env=None):
    result = subprocess.run(["docker", *args], input=data, capture_output=True, env=env, timeout=60)
    if result.returncode:
        # Surface our assertion messages, never raw page, database or installer output.
        message = re.search(rb"Uncaught RuntimeException: ([^\r\n]+) in /tmp/checks/", result.stderr)
        if message:
            raise RuntimeError(message[1].decode())
        raise RuntimeError(f"Docker {args[0]} failed (exit {result.returncode})")
    return result.stdout.decode().strip()


def test(archive):
    bundle = fixture(archive)
    env = dict(os.environ, MYSQL_DATABASE="ll_test_" + secrets.token_hex(8), MYSQL_PASSWORD=secrets.token_hex(24))
    mysql_env = ["-e", "MYSQL_DATABASE", "-e", "MYSQL_PASSWORD"]
    with ExitStack() as stack:
        def create(*args):
            cid = docker("create", "--pull=never", "--log-driver=none", *args, env=env)
            stack.callback(docker, "rm", "-fv", cid)
            return cid

        db = create("--network", "none", "--tmpfs", "/var/lib/mysql:size=640m", *mysql_env,
                    "-e", "MYSQL_USER=lhl", "-e", "MYSQL_RANDOM_ROOT_PASSWORD=yes", "mysql:8.4",
                    "--bind-address=127.0.0.1", "--mysqlx=0", "--innodb-buffer-pool-size=64M")
        docker("start", db)
        network = ["--network", "container:" + db]
        web = create(*network, "--user", "33:33", "--read-only", "--tmpfs", "/site:uid=33,gid=33,size=128m",
                     "--tmpfs", "/tmp:mode=1777,size=64m",
                     os.getenv("LOCALHOSTLOGIN_PHP_IMAGE", "localhostlogin-tests:php"),
                     "php", "-d", "sendmail_path=/bin/false", "-d", "display_errors=0",
                     "-d", "log_errors=1", "-d", "error_log=/tmp/php.log", "-d", "output_buffering=4096",
                     "-S", "127.0.0.1:8080", "-t", "/site")
        docker("start", web)
        docker("exec", "-i", web, "tar", "--no-same-owner", "-xf", "-", "-C", "/", data=bundle)
        docker("exec", db, "sh", "-ec",
               'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqladmin -ulhl --protocol=tcp -h127.0.0.1 --wait=40 ping')
        ui = create(*network, "-i", "--read-only", "--tmpfs", "/tmp:mode=1777", *mysql_env,
                    os.getenv("LOCALHOSTLOGIN_BROWSER_IMAGE", "localhostlogin-tests:browser"), "-e", CHECKS)
        with subprocess.Popen(["docker", "start", "-ai", ui], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                              text=True) as browser:
            for step in STEPS:
                if browser.stdout.readline().strip() != step:
                    raise RuntimeError(f"Browser stopped before {step}")
                docker("exec", *mysql_env, web, "php", "-d", "display_errors=stderr",
                       "/tmp/checks/localhostlogin.php", step, env=env)
                print("PASS", step, flush=True)
                print("ok", file=browser.stdin, flush=True)
            if browser.wait(timeout=20):
                raise RuntimeError("Browser failed")
        if docker("exec", web, "sh", "-c", "test ! -s /tmp/php.log || echo diagnostics"):
            raise RuntimeError("Unexpected PHP diagnostics")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path, help="stock UserSpice 6.2.1 ZIP")
    test(parser.parse_args().archive)
