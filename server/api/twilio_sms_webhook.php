<?php
// Twilio posts every inbound SMS here. Set automatically when a number is bought.
require_once '../connection.php';
require_once '../twilio.php';

$url = rtrim($domain, '/') . '/server/api/twilio_sms_webhook.php';
$sig = $_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? '';
if (!TwilioClient::validate($_ENV['TWILIO_AUTH_TOKEN'] ?? '', $url, $_POST, $sig)) { http_response_code(403); exit('forbidden'); }

$to = $_POST['To'] ?? ''; $from = $_POST['From'] ?? ''; $body = $_POST['Body'] ?? ''; $sid = $_POST['MessageSid'] ?? '';
if ($to && $sid) {
    $st = $connection->prepare("SELECT id FROM virtual_numbers WHERE phone_number=? AND status='active' ORDER BY id DESC LIMIT 1");
    $st->bind_param('s', $to); $st->execute();
    if ($row = $st->get_result()->fetch_assoc()) {
        $ins = $connection->prepare('INSERT IGNORE INTO number_sms (number_id, from_number, body, message_sid) VALUES (?,?,?,?)');
        $ins->bind_param('isss', $row['id'], $from, $body, $sid); $ins->execute();
    }
}
header('Content-Type: text/xml');
echo '<Response></Response>';
