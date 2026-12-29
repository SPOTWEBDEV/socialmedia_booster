<?php
// Support buttons shown to customers. Saved in app_settings; the defaults are the original links.
function support_links(mysqli $c): array {
    $out = [
        'whatsapp' => ['label' => 'WhatsApp', 'url' => 'https://wa.me/+2349164687839', 'on' => true, 'class' => 'whatsapp', 'tip' => 'Send us a message on WhatsApp'],
        'telegram' => ['label' => 'Telegram', 'url' => 'https://t.me/Boostyard01', 'on' => true, 'class' => 'telegram', 'tip' => 'Join Telegram Community'],
        'facebook' => ['label' => 'Facebook', 'url' => 'https://www.facebook.com/share/1DJZ3Ppiwv/?mibextid=wwXIfr', 'on' => true, 'class' => 'telegram', 'tip' => 'Join Facebook Group'],
    ];
    try {
        $r = $c->query("SELECT k, v FROM app_settings WHERE k LIKE 'support\\_%'");
        while ($r && ($row = $r->fetch_assoc())) {
            if (preg_match('/^support_(whatsapp|telegram|facebook)_(url|on)$/', $row['k'], $m)) $out[$m[1]][$m[2]] = $m[2] === 'on' ? $row['v'] === '1' : (string) $row['v'];
        }
    } catch (Throwable $e) { /* table missing: defaults */ }
    return $out;
}
