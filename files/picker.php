<?php

// Same eligibility as stock fetchAllUsers(). Read one extra row to decide
// whether to offer another page, then put backward pages back in ID order.
function localhostLoginAccounts($db, string $search, int $before, int $after): array
{
    $size = 6;
    $sql = 'SELECT id, username, fname, lname FROM users WHERE permissions = 1';
    $params = [];

    if (preg_match('/^#?[0-9]+$/D', $search)) {
        $sql .= ' AND id = ?';
        $params[] = ltrim($search, '#');
    } elseif ($search !== '') {
        // Stock 6.2.1 has no name or username index. Match literal prefixes,
        // with @ for usernames that would otherwise be read as IDs.
        $usernameOnly = str_starts_with($search, '@');
        $term = $usernameOnly ? substr($search, 1) : $search;
        $fields = $usernameOnly ? ['username'] : ['username', 'fname', 'lname'];
        if (!$usernameOnly && str_contains($term, ' ')) {
            $fields[] = "CONCAT_WS(' ', fname, lname)";
        }

        // Signup stores Input::get() values. Imported fixtures may be raw.
        $matches = [];
        foreach (array_unique([$term, safeReturn($term)]) as $value) {
            $prefix = strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            foreach ($fields as $field) {
                $matches[] = "$field LIKE ? ESCAPE '!'";
                $params[] = $prefix;
            }
        }
        $sql .= ' AND (' . implode(' OR ', $matches) . ')';
    }

    if ($before || $after) {
        $sql .= $before ? ' AND id < ?' : ' AND id > ?';
        $params[] = $before ?: $after;
    }
    $sql .= $before ? ' ORDER BY id DESC' : ' ORDER BY id ASC';
    $query = $db->query($sql . ' LIMIT ' . ($size + 1), $params);
    if ($query->error()) {
        throw new RuntimeException('Account list unavailable');
    }

    $rows = $query->results();
    $more = count($rows) > $size;
    if ($more) {
        array_pop($rows);
    }
    if ($before) {
        $rows = array_reverse($rows);
    }

    $hasPrevious = $before ? $more : $after > 0;
    $hasNext = $before > 0 || $more;
    $previous = $rows && $hasPrevious ? $rows[0]->id : null;
    $next = $rows && $hasNext ? end($rows)->id : null;
    return [$rows, $previous, $next];
}
