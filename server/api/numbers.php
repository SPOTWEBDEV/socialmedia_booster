<?php
// JSON API for "Virtual Numbers" (Twilio). Session-authenticated, CSRF-protected.
require_once '../connection.php';
require_once '../marketplace.php';
require_once '../twilio.php';

$uid    = require_user_json($connection);
$action = $_GET['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];
$tw     = new TwilioClient();

$allowed = array_filter(array_map('trim', explode(',', strtoupper($_ENV['NUMBER_COUNTRIES'] ?? 'US,CA,GB'))));
$price   = round(env_num('NUMBER_PRICE_USD', 2.00), 2);
$hours   = max(1, (int)env_num('NUMBER_RENTAL_HOURS', 24));

try {
    switch ($action) {

    case 'config':
        json_out(['success' => true, 'countries' => array_values($allowed), 'price_usd' => $price, 'hours' => $hours,
                  'balance' => user_balance($connection, $uid)]);

    case 'search': {
        $iso  = strtoupper($_GET['country'] ?? '');
        $type = ['Local' => 'Local', 'Mobile' => 'Mobile', 'TollFree' => 'TollFree'][$_GET['type'] ?? 'Local'] ?? 'Local';
        if (!in_array($iso, $allowed, true)) json_out(['success' => false, 'message' => 'Country not available.'], 422);
        json_out(['success' => true, 'data' => $tw->search($iso, $type, $_GET['area_code'] ?? null)]);
    }

    case 'buy': {
        csrf_check();
        $num = trim($in['phone_number'] ?? '');
        $iso = strtoupper($in['country'] ?? '');
        if (!preg_match('/^\+\d{8,15}$/', $num) || !in_array($iso, $allowed, true)) json_out(['success' => false, 'message' => 'Invalid number.'], 422);

        // Cap simultaneous rentals per user so one account can't drain your Twilio balance.
        $cap = (int)env_num('NUMBER_MAX_ACTIVE', 5);
        $c = $connection->prepare("SELECT COUNT(*) n FROM virtual_numbers WHERE user_id=? AND status='active'");
        $c->bind_param('i', $uid); $c->execute();
        if ((int)$c->get_result()->fetch_assoc()['n'] >= $cap) json_out(['success' => false, 'message' => "You can hold $cap active numbers at a time."], 422);

        if (!wallet_debit($connection, $uid, $price)) json_out(['success' => false, 'message' => 'Insufficient balance. Fund your wallet first.'], 402);
        try {
            $webhook = rtrim($domain, '/') . '/server/api/twilio_sms_webhook.php';
            $pn = $tw->buy($num, $webhook);
        } catch (Throwable $e) {
            wallet_credit($connection, $uid, $price);
            json_out(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $exp = date('Y-m-d H:i:s', time() + $hours * 3600);
        $st = $connection->prepare('INSERT INTO virtual_numbers (user_id, phone_number, twilio_sid, country, price_usd, expires_at) VALUES (?,?,?,?,?,?)');
        $st->bind_param('isssds', $uid, $pn['phone_number'], $pn['sid'], $iso, $price, $exp);
        $st->execute();
        json_out(['success' => true, 'id' => $st->insert_id]);
    }

    case 'mine': {
        $st = $connection->prepare("SELECT id, phone_number, country, status, expires_at FROM virtual_numbers WHERE user_id=? AND (status='active' OR expires_at > NOW() - INTERVAL 1 DAY) ORDER BY id DESC LIMIT 30");
        $st->bind_param('i', $uid); $st->execute();
        json_out(['success' => true, 'data' => $st->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    case 'messages': {
        $nid = (int)($_GET['number_id'] ?? 0);
        $st = $connection->prepare('SELECT m.from_number, m.body, m.received_at FROM number_sms m JOIN virtual_numbers v ON v.id = m.number_id WHERE v.id = ? AND v.user_id = ? ORDER BY m.id DESC LIMIT 30');
        $st->bind_param('ii', $nid, $uid); $st->execute();
        json_out(['success' => true, 'data' => $st->get_result()->fetch_all(MYSQLI_ASSOC)]);
    }

    case 'release': {
        csrf_check();
        $nid = (int)($in['id'] ?? 0);
        $st = $connection->prepare("SELECT twilio_sid FROM virtual_numbers WHERE id=? AND user_id=? AND status='active'");
        $st->bind_param('ii', $nid, $uid); $st->execute();
        $row = $st->get_result()->fetch_assoc();
        if (!$row) json_out(['success' => false, 'message' => 'Number not found.'], 404);
        $tw->release($row['twilio_sid']);
        $connection->query("UPDATE virtual_numbers SET status='released' WHERE id=$nid");   // no refund: rental is time-boxed
        json_out(['success' => true]);
    }

    default: json_out(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    error_log('numbers api: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
