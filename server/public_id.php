<?php
// Public order references, e.g. BST-7K3QX9PM (boosting), ACC-4HMW82TD (accounts), NUM-XB6P3N9R (numbers).
//
// The numeric id in the database (1, 2, 3 ...) is only an internal counter and is predictable, so customers never see it.
// This reference is random, 8 characters from an alphabet without look-alike letters (no 0/O, 1/I), unique per table
// (enforced by a unique index), and is what a customer quotes to support.
require_once __DIR__ . '/logger.php';

const PUBLIC_ID_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

function public_id_has_column(mysqli $c, string $table): bool {
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    try { $r = $c->query("SHOW COLUMNS FROM `$table` LIKE 'public_id'"); return $cache[$table] = ($r && $r->num_rows > 0); }
    catch (Throwable $e) { return $cache[$table] = false; }
}
function public_id_random(string $prefix): string {
    $s = '';
    for ($i = 0; $i < 8; $i++) $s .= PUBLIC_ID_ALPHABET[random_int(0, 31)];
    return $prefix . '-' . $s;
}
/** A reference that is not used yet in $table. The unique index is the real guarantee; this just avoids ever hitting it. */
function public_id_new(mysqli $c, string $table, string $prefix): string {
    for ($i = 0; $i < 10; $i++) {
        $id = public_id_random($prefix);
        $st = $c->prepare("SELECT 1 FROM `$table` WHERE public_id = ? LIMIT 1");
        $st->bind_param('s', $id); $st->execute();
        if (!$st->get_result()->fetch_row()) return $id;
    }
    return public_id_random($prefix) . random_int(0, 9);   // astronomically unlikely; still unique in practice
}
/** True if $q looks like one of our references (so a search box can match it exactly). */
function public_id_looks_like(string $q): bool { return (bool) preg_match('/^(BST|ACC|NUM)-[A-Z0-9]{4,10}$/i', trim($q)); }

function public_id_assign(mysqli $c, string $table, string $prefix, int $rowId): void {
    if (!public_id_has_column($c, $table)) return;
    try {
        $pid = public_id_new($c, $table, $prefix);
        $st = $c->prepare("UPDATE `$table` SET public_id = ? WHERE id = ? AND public_id IS NULL");
        $st->bind_param('si', $pid, $rowId); $st->execute();
    } catch (Throwable $e) { app_log_exception($e, 'orders', ['stage' => 'public id', 'row' => $rowId]); }
}
