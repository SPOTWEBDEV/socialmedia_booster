<?php
// SMS-Man API v2 client (https://sms-man.com/api). Base: https://api.sms-man.com/control/  (token = your API key)
// Model: you pick a country + a service, SMS-Man gives you a number, you poll for the code. There is no webhook.
class SmsManException extends RuntimeException {
    public ?string $errorCode;
    /** true = SMS-Man definitely refused (safe to refund). false = outcome unknown (timeout / 5xx). */
    public bool $definite;
    public function __construct(string $m, bool $definite, ?string $errorCode = null) { parent::__construct($m); $this->definite = $definite; $this->errorCode = $errorCode; }
}

class SmsManClient {
    private string $token;
    private string $base = 'https://api.sms-man.com/control/';

    public function __construct() { $this->token = $_ENV['SMSMAN_API_KEY'] ?? ''; }
    public static function configured(): bool { return ($_ENV['SMSMAN_API_KEY'] ?? '') !== ''; }

    /** Raw call: returns decoded JSON (array). Throws only on transport / 5xx / non-JSON problems. */
    private function raw(string $path, array $params = [], int $timeout = 20): array {
        $params['token'] = $this->token;
        $ch = curl_init($this->base . $path . '?' . http_build_query($params));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $res  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($res === false) throw new SmsManException('SMS-Man unreachable: ' . $err, false);
        $json = json_decode($res, true);
        if ($code >= 500 || !is_array($json)) throw new SmsManException('SMS-Man error (' . $code . ')', false);
        return $json;
    }
    /** Call and convert {"success":false,"error_code":..} into an exception. */
    private function call(string $path, array $params = [], int $timeout = 20): array {
        $j = $this->raw($path, $params, $timeout);
        if (($j['success'] ?? true) === false || isset($j['error_code'])) {
            $msg = $j['error_msg'] ?? ($j['error_code'] ?? 'SMS-Man refused the request');
            if (is_array($msg)) $msg = implode(', ', array_map('strval', array_filter($msg, 'is_scalar')));
            throw new SmsManException((string) $msg, true, isset($j['error_code']) ? (string) $j['error_code'] : null);
        }
        return $j;
    }

    public function balance(): float { return (float) ($this->call('get-balance', [], 6)['balance'] ?? 0); }

    /** @return array<int,array{id:int,title:string}> */
    public function countries(): array {
        $out = [];
        foreach ($this->call('countries') as $c) if (is_array($c) && isset($c['id'])) $out[] = ['id' => (int) $c['id'], 'title' => (string) ($c['title'] ?? $c['name'] ?? $c['id'])];
        return $out;
    }
    /** @return array<int,array{id:int,name:string,code:string}> */
    public function applications(): array {
        $out = [];
        foreach ($this->call('applications') as $a) if (is_array($a) && isset($a['id'])) $out[] = ['id' => (int) $a['id'], 'name' => (string) ($a['name'] ?? $a['id']), 'code' => (string) ($a['code'] ?? '')];
        return $out;
    }
    /** @return array<int,array{cost:float,count:int}> keyed by application id, for one country */
    public function prices(int $countryId): array {
        $j = $this->call('get-prices', ['country_id' => $countryId]);
        // Use the requested country's block. Only fall back to a lone block; never guess among several (that would mis-price).
        $map = $j[$countryId] ?? ((count($j) === 1 && is_array(reset($j))) ? reset($j) : []);
        $out = [];
        foreach ((array) $map as $appId => $row) if (is_array($row)) $out[(int) $appId] = ['cost' => (float) ($row['cost'] ?? 0), 'count' => (int) ($row['count'] ?? 0)];
        return $out;
    }
    /** @return array{request_id:int,number:string} */
    public function getNumber(int $countryId, int $applicationId): array {
        $j = $this->call('get-number', ['country_id' => $countryId, 'application_id' => $applicationId]);
        if (empty($j['request_id']) || empty($j['number'])) throw new SmsManException('SMS-Man returned no number.', false);
        return ['request_id' => (int) $j['request_id'], 'number' => (string) $j['number']];
    }
    /** @return array{code:?string,waiting:bool} */
    public function getSms(int $requestId): array {
        $j = $this->raw('get-sms', ['request_id' => $requestId]);
        if (!empty($j['sms_code'])) return ['code' => (string) $j['sms_code'], 'waiting' => false];
        if (($j['error_code'] ?? '') === 'wait_sms') return ['code' => null, 'waiting' => true];
        $msg = $j['error_msg'] ?? ($j['error_code'] ?? 'Unknown status');
        throw new SmsManException(is_array($msg) ? json_encode($msg) : (string) $msg, true, isset($j['error_code']) ? (string) $j['error_code'] : null);
    }
    /** $status: ready | close | reject | used.  reject = cancel before a code arrives (SMS-Man refunds you). */
    public function setStatus(int $requestId, string $status): void { $this->call('set-status', ['request_id' => $requestId, 'status' => $status]); }
}
