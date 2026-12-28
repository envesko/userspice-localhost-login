<?php

// includeHook() has its own scope. Only the normal UserSpice login view sets this to false.
if (($GLOBALS['awaitingTOTP'] ?? null) === false) {
    require_once __DIR__ . '/loginbottom.php';
}
