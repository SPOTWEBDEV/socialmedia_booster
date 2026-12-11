<?php
class TwilioClient {
    private string $sid; private string $token;
    public function __construct() {
        $this->sid   = $_ENV['TWILIO_ACCOUNT_SID'] ?? '';
        $this->token = $_ENV['TWILIO_AUTH_TOKEN'] ?? '';
    }
    private function call(string $method, string $path, array $params = [], int $timeout = 25): array {
        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . $this->sid . $path;
        if ($method === 'GET' && $params) $url .= '?' . http_build_query($params);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => $this->sid . ':' . $this->token,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout,
        ]);
        if ($method === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($res === false) throw new RuntimeException('Twilio unreachable: ' . $err);
        return [$code, json_decode($res, true) ?: []];
    }
    /** Account balance (USD). Short timeout: used on the admin dashboard. */
    public function balance(): array {
        [$code, $j] = $this->call('GET', '/Balance.json', [], 6);
        if ($code !== 200) throw new RuntimeException($j['message'] ?? 'Twilio balance unavailable.');
        return ['balance' => (float)($j['balance'] ?? 0), 'currency' => $j['currency'] ?? 'USD'];
    }
    /** $type: Local | Mobile | TollFree */
    public function search(string $iso, string $type, ?string $areaCode = null): array {
        $p = ['SmsEnabled' => 'true', 'PageSize' => 20];
        if ($areaCode && ctype_digit($areaCode)) $p['AreaCode'] = $areaCode;
        [$code, $j] = $this->call('GET', "/AvailablePhoneNumbers/$iso/$type.json", $p);
        if ($code !== 200) throw new RuntimeException($j['message'] ?? 'No numbers available for that search.');
        return array_map(fn($n) => [
            'phone_number' => $n['phone_number'],
            'label'        => trim(($n['locality'] ?? '') . ' ' . ($n['region'] ?? '')) ?: ($n['friendly_name'] ?? ''),
        ], $j['available_phone_numbers'] ?? []);
    }
    public function buy(string $e164, string $smsUrl): array {
        [$code, $j] = $this->call('POST', '/IncomingPhoneNumbers.json', [
            'PhoneNumber' => $e164, 'SmsUrl' => $smsUrl, 'SmsMethod' => 'POST', 'FriendlyName' => 'BoostYard rental',
        ]);
        if ($code >= 300 || empty($j['sid'])) throw new RuntimeException($j['message'] ?? 'Could not provision that number.');
        return $j;
    }
    public function release(string $pnSid): bool {
        [$code] = $this->call('DELETE', '/IncomingPhoneNumbers/' . rawurlencode($pnSid) . '.json');
        return $code === 204 || $code === 404;
    }
    /** Verifies X-Twilio-Signature (HMAC-SHA1 of full URL + sorted POST params). */
    public static function validate(string $authToken, string $url, array $post, string $sig): bool {
        ksort($post);
        $data = $url;
        foreach ($post as $k => $v) $data .= $k . (is_array($v) ? '' : $v);
        return hash_equals(base64_encode(hash_hmac('sha1', $data, $authToken, true)), $sig);
    }
}
