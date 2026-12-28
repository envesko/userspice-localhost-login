<?php
require_once '../../../../users/init.php';
require_once __DIR__ . '/../functions.php';
if (!isLocalhost() || !localhostLoginActive()) {
  logger(1,"Localhost Login","ACCESS DENIED: request is not local or Localhost Login is inactive.");
  Redirect::to('../../../../users/login.php');
  die();
}
$llMethod = Server::get('REQUEST_METHOD');
$llPartial = $llMethod === 'GET' && Server::get('HTTP_X_LL_RESULTS') === '1';
if (!$llPartial) {
  require_once $abs_us_root.$us_url_root.'users/includes/template/prep.php';
}
?>
<?php
if($user->isLoggedIn()) {
  Redirect::to($us_url_root.'index.php');
}

$llIdOptions = ['options' => ['min_range' => 1]];
$llSwitchError = '';
if ($llMethod === 'POST' && filter_has_var(INPUT_POST, 'username')) {
    if (!localhostLoginValidToken()) {
        include '../../../../usersc/scripts/token_error.php';
        exit;
    }

    $llSelectedId = Input::get('username', false);
    if (!is_string($llSelectedId) || !ctype_digit($llSelectedId)
        || !filter_var($llSelectedId, FILTER_VALIDATE_INT, $llIdOptions)) {
        http_response_code(400);
        $llSwitchError = 'Choose a valid test account.';
    } else {
        try {
            if (!localhostLoginRecordSwitch((int) $llSelectedId)) {
                http_response_code(429);
                $llSwitchError = 'Too many account switches. Wait before trying again or use regular sign-in.';
            }
        } catch (Throwable $e) {
            http_response_code(503);
            $llSwitchError = 'Account switching is temporarily unavailable. Try again later or use regular sign-in.';
        }
    }

    if ($llSwitchError === '') {
        $_SESSION[Config::get('session/session_name')] = $llSelectedId;
        logger($llSelectedId, 'Localhost Login', 'Authenticated via Localhost Dropdown');
        Redirect::to('../../../../users/index.php');
    }
}
if(!isset($dest)){
  $dest=$us_url_root;
}

require_once __DIR__ . '/picker.php';
$llSearch = '';
$llBefore = $llAfter = 0;
if ($llMethod === 'GET') {
    // Undo exactly one Input::get() encoding pass before validating and matching.
    $llSearch = Input::get('q', false);
    if (is_string($llSearch)) {
        $llSearch = htmlspecialchars_decode($llSearch, ENT_QUOTES);
    }
    $llBefore = filter_var(Input::get('before'), FILTER_VALIDATE_INT, $llIdOptions);
    $llAfter = filter_var(Input::get('after'), FILTER_VALIDATE_INT, $llIdOptions);
}
$llError = '';
$llAccounts = [];
$llPrevious = $llNext = null;
if (!is_string($llSearch) || !preg_match('/^.{0,80}$/uD', $llSearch)) {
    $llSearch = '';
    $llError = 'Enter a search of up to 80 characters.';
} else {
    $llSearch = trim($llSearch);
    try {
        [$llAccounts, $llPrevious, $llNext] = localhostLoginAccounts($db, $llSearch, (int)$llBefore, (int)$llAfter);
    } catch (RuntimeException $e) {
        if ($llPartial) {
            http_response_code(503);
        }
        $llError = 'Could not load accounts. Try searching again.';
    }
}

if (!$llPartial) {
?>
<link rel="stylesheet" href="picker.css">
<section class="ll-picker mx-auto" id="page-wrapper" aria-labelledby="ll-title">
  <div class="d-flex align-items-center gap-2 text-body-secondary small mb-1">
    <i class="fas fa-laptop-code" aria-hidden="true"></i> Localhost Login
  </div>
  <h1 class="h3 mb-3" id="ll-title">Choose a test account</h1>
  <?php if ($llSwitchError !== '') { ?>
    <div class="alert alert-warning" role="alert">
      <?=safeReturn($llSwitchError)?>
      <a class="alert-link" href="../../../../users/login.php">Return to sign in</a>
    </div>
  <?php } ?>
  <form role="search" method="get" action="index.php" id="ll-filter">
    <label class="visually-hidden" for="ll-search">Search by username, name or ID</label>
    <div class="input-group">
      <input type="search" class="form-control" id="ll-search" name="q" value="<?=safeReturn($llSearch)?>"
             placeholder="Username, name, ID" maxlength="80" autocomplete="off" autocapitalize="none" spellcheck="false"
             aria-controls="ll-results" aria-describedby="ll-help" autofocus>
      <button class="btn btn-primary" type="submit">Search</button>
    </div>
    <div class="form-text" id="ll-help">Enter a name prefix or exact ID. Use @123 for a numeric username.</div>
  </form>
  <div id="ll-status" class="visually-hidden" role="status"></div>
  <form name="login" id="login-form" action="index.php" method="post">
    <input type="hidden" name="dest" value="<?=safeReturn($dest)?>">
    <input type="hidden" name="csrf" value="<?=Token::generate(); ?>">
    <div id="ll-results" class="mt-3">
<?php } ?>
      <div id="ll-page" tabindex="-1">
        <?php if (!$llAccounts) { ?>
          <div class="text-center rounded border p-4">
            <p class="mb-1 fw-semibold"><?= $llError ?: ($llSearch !== '' || $llAfter || $llBefore
              ? 'No matching accounts' : 'No test accounts available') ?></p>
            <?php if ($llSearch !== '' || $llAfter || $llBefore) { ?>
              <a href="index.php" class="ll-clear btn btn-link">Show all accounts</a>
            <?php } elseif (!$llError) { ?>
              <span class="text-body-secondary">Create a test account on this local site to get started.</span>
            <?php } ?>
          </div>
        <?php } else { ?>
          <ul class="list-group">
            <?php foreach ($llAccounts as $llAccount) {
              $llId = (int)$llAccount->id;
              $llName = trim($llAccount->fname . ' ' . $llAccount->lname);
            ?>
              <li class="list-group-item d-flex align-items-center gap-3">
                <div class="ll-identity flex-grow-1">
                  <div class="fw-semibold"><bdi><?=safeReturn($llAccount->username, true)?></bdi></div>
                  <div class="small text-body-secondary">
                    <?php if ($llName !== '') { ?><bdi><?=safeReturn($llName, true)?></bdi> · <?php } ?>ID <?=$llId?>
                  </div>
                </div>
                <button class="btn btn-outline-primary ll-action" type="submit" name="username" value="<?=$llId?>">
                  Log in<span class="visually-hidden"> as <?=safeReturn($llAccount->username, true)?>, ID <?=$llId?></span>
                  <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i>
                </button>
              </li>
            <?php } ?>
          </ul>
          <?php if ($llPrevious || $llNext) { ?>
            <nav class="mt-3 d-flex justify-content-between" aria-label="Account pages">
              <?php if ($llPrevious) { ?>
                <a class="btn btn-outline-secondary" href="?q=<?=rawurlencode($llSearch)?>&amp;before=<?=$llPrevious?>">
                  <i class="fas fa-chevron-left me-1" aria-hidden="true"></i> Previous
                </a>
              <?php } ?>
              <?php if ($llNext) { ?>
                <a class="btn btn-outline-secondary ms-auto" href="?q=<?=rawurlencode($llSearch)?>&amp;after=<?=$llNext?>">
                  Next <i class="fas fa-chevron-right ms-1" aria-hidden="true"></i>
                </a>
              <?php } ?>
            </nav>
          <?php } ?>
        <?php } ?>
      </div>
<?php if ($llPartial) {
    exit;
} ?>
    </div>
  </form>
  <p class="ll-shortcuts small text-body-secondary text-center mt-3" hidden>
    <kbd>↑</kbd> <kbd>↓</kbd> Move between accounts
    <kbd class="ms-2">Esc</kbd> Clear search
  </p>
</section>
<script src="picker.js" nonce="<?=safeReturn($userspice_nonce ?? '')?>" defer></script>
<?php require_once $abs_us_root . $us_url_root . 'users/includes/html_footer.php'; ?>
