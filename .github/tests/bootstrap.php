<?php

// CLI helper for python3 .github/tests/browser.py ../userspice.zip (see browser.Dockerfile).
// Only the runner's private MySQL instance and in-memory installation are used.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$schema = (string) getenv('MYSQL_DATABASE');
$password = (string) getenv('MYSQL_PASSWORD');
check(__DIR__ === '/tmp/checks' && preg_match('/^ll_test_[a-f0-9]{16}$/D', $schema)
    && preg_match('/^[a-f0-9]{48}$/D', $password), 'Run inside the disposable test fixture.');
$db = new PDO("mysql:host=127.0.0.1;dbname=$schema;charset=utf8mb4", 'lhl', $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
check($db->query("SELECT id FROM users WHERE (id = 1 AND username = 'fixtureoperator')
    OR (id = 3 AND username = 'cobaltfixture') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) === [1, 3],
    'Expected the synthetic installer and signup accounts.');

function seedAccounts(PDO $db): void
{
    // The browser selects only the account created by stock signup.
    $rows = [
        [5, 'cobalt.qa', 'Cobalt', 'Fixture'],
        [6, 'violet', 'Violet', 'Demo'],
        [7, 'cedar', 'Cedar', 'Sample'],
        [8, 'test_%pilot', 'River', 'Pilot'],
        [9, '12345', '', ''],
        [10, 'sandstone', 'Sage', "O'Brien"],
        [11, 'excluded', 'Out', 'Fixture'],
        [12, 'a-long-test-username-without-any-spaces-for-wrapping', 'Avery', 'Spring <Test> & Demo'],
        [99993, 'dev099993', 'Copper', 'L&#039;Ocean'],
        [99997, 'aurora.qa', 'Aurora', 'Quarry'],
    ];
    $names = ['Sienna', 'Coral', 'Olive', 'Azure', 'Copper', 'Ivy', 'Indigo', 'Ash'];
    foreach ($names as $offset => $name) {
        $id = 13 + $offset;
        $rows[] = [$id, sprintf('dev%06d', $id), $name, $id < 16 ? 'Sample' : 'Example'];
    }
    $insert = $db->prepare('INSERT INTO users
        (id, permissions, username, fname, lname, email, created, email_verified)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), 1)');
    foreach ($rows as [$id, $username, $first, $last]) {
        $insert->execute([$id, $id === 11 ? 0 : 1, $username, $first, $last, "dev$id@example.invalid"]);
    }
}
