<?php
// SMS-Man API v2 client (https://sms-man.com/api). Base: https://api.sms-man.com/control/  (token = your API key)
// Model: you pick a country + a service, SMS-Man gives you a number, you poll for the code. There is no webhook.
require_once __DIR__ . '/logger.php';

class SmsManException extends RuntimeException {
    public ?string $errorCode;
    /** true = SMS-Man definitely refused (safe to refund). false = outcome unknown (timeout / 5xx). */
    public bool $definite;
    public int $http;        // HTTP status of SMS-Man's answer (0 = no answer)
    public string $detail;   // the start of SMS-Man's raw answer, for admins and the log
    public function __construct(string $m, bool $definite, ?string $errorCode = null, int $http = 0, string $detail = '') {
        parent::__construct($m); $this->definite = $definite; $this->errorCode = $errorCode; $this->http = $http; $this->detail = $detail;
    }
}

class SmsManClient {
    private string $token;
    private string $base = 'https://api.sms-man.com/control/';

    public function __construct() {
        $this->token = $_ENV['SMSMAN_API_KEY'] ?? '';
        if (!empty($_ENV['SMSMAN_BASE_URL'])) $this->base = rtrim($_ENV['SMSMAN_BASE_URL'], '/') . '/';   // normally unset
    }
    public static function configured(): bool { return ($_ENV['SMSMAN_API_KEY'] ?? '') !== ''; }

    /** Raw call: returns decoded JSON (array). Throws only on transport / 5xx / non-JSON problems. */
    private function raw(string $path, array $params = [], int $timeout = 20): array {
        $logParams = $params;                       // what we log never contains the token
        $params['token'] = $this->token;
        $t0 = microtime(true);
        $ch = curl_init($this->base . $path . '?' . http_build_query($params));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $res  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        $ctx = ['supplier' => 'SMS-Man', 'endpoint' => $path, 'params' => $logParams, 'http' => $code, 'ms' => (int) round((microtime(true) - $t0) * 1000)];
        if ($res === false) {
            app_log('error', 'smsman', "$path: no answer from SMS-Man", $ctx + ['curl_error' => $err]);
            throw new SmsManException('SMS-Man unreachable: ' . $err, false, null, 0, $err);
        }
        $json = json_decode($res, true);
        $text = trim($res, " \t\r\n\"'");
        if (!is_array($json) && $code < 500 && $text !== '' && strlen($text) <= 200 && strpos(ltrim($res), '<') !== 0) {
            // A short plain-text answer such as NO_NUMBERS is a refusal, not a glitch.
            app_log('warning', 'smsman', "$path answered with plain text: $text", $ctx + ['body' => $text]);
            throw new SmsManException($text, true, strtolower(trim(preg_replace('/\W+/', '_', $text), '_')), $code, $text);
        }
        if ($code >= 500 || !is_array($json)) {
            app_log('error', 'smsman', "$path: HTTP $code, " . (is_array($json) ? 'server error' : 'answer is not JSON'), $ctx + ['body' => substr($res, 0, 1500)]);
            throw new SmsManException('SMS-Man error (' . $code . ')', false, null, $code, substr($res, 0, 300));
        }
        app_log('debug', 'smsman', "$path -> HTTP $code", $ctx);
        return $json;
    }
    /** Call and convert {"success":false,"error_code":..} into an exception. */
    private function call(string $path, array $params = [], int $timeout = 20): array {
        $j = $this->raw($path, $params, $timeout);
        if (($j['success'] ?? true) === false || isset($j['error_code'])) {
            $msg = $j['error_msg'] ?? ($j['error_code'] ?? 'SMS-Man refused the request');
            if (is_array($msg)) $msg = implode(', ', array_map('strval', array_filter($msg, 'is_scalar')));
            app_log('warning', 'smsman', "$path refused: " . (string) $msg, ['supplier' => 'SMS-Man', 'endpoint' => $path, 'params' => $params, 'error_code' => $j['error_code'] ?? null, 'raw_answer' => json_encode($j)]);
            throw new SmsManException((string) $msg, true, isset($j['error_code']) ? (string) $j['error_code'] : null, 200, substr(json_encode($j), 0, 300));
        }
        return $j;
    }

    public function balance(): float { return (float) ($this->call('get-balance', [], 6)['balance'] ?? 0); }

    /** @return array<int,array{id:int,title:string}> */
    public function countries(): array {
        $out = [];
        // The docs say get-number with country_id=0 picks a RANDOM country, so 0 is never offered: a customer who paid for a
        // specific country must not receive a random one.
        foreach ($this->call('countries') as $c) if (is_array($c) && isset($c['id']) && (int) $c['id'] !== 0) $out[] = ['id' => (int) $c['id'], 'title' => (string) ($c['title'] ?? $c['name'] ?? $c['id'])];
        return $out;
    }
    /**
     * All services. The docs show a `name` field, but the real answer may use another one, so several are tried.
     * `name` is '' when none is present (the caller then learns it from the price rows, which carry the service name).
     * @return array<int,array{id:int,name:string,code:string}>
     */
    public function applications(): array {
        $out = [];
        foreach ($this->call('applications') as $key => $a) {
            if (!is_array($a)) continue;
            $id = $a['id'] ?? (is_numeric($key) ? $key : null);
            if ($id === null || !is_numeric($id)) continue;
            $name = '';
            foreach (['name', 'title', 'application', 'label'] as $k) if (isset($a[$k]) && is_scalar($a[$k]) && trim((string) $a[$k]) !== '') { $name = trim((string) $a[$k]); break; }
            $out[] = ['id' => (int) $id, 'name' => $name, 'code' => (string) ($a['code'] ?? '')];
        }
        return $out;
    }
    /** @return array<int,array{cost:float,count:int,name?:string}> keyed by application id, for one country */
    public function prices(int $countryId): array {
        return self::parsePrices($this->call('get-prices', ['country_id' => $countryId]), $countryId);
    }
    /**
     * What get-prices?country_id=N really returns is a map keyed by SERVICE id whose values are price rows:
     *   {"1":{"cost":"0.0800","count":2242163,"application_id":"1","country_id":"5","country":"US","application":"VKontakte"}, ...}
     * (the docs show it keyed by country instead). The shape is decided by CONTENT, never by whether a key equals the country id,
     * because service ids and country ids overlap (country 5 and service 5 both exist) and that mix-up emptied the whole list.
     */
    public static function parsePrices($j, int $countryId): array {
        if (!is_array($j) || !$j) return [];
        $out = [];
        $isRow = fn($r) => is_array($r) && (isset($r['cost']) || isset($r['price']));
        $add = function ($appId, $row) use (&$out, $countryId) {
            if (!is_array($row)) return;
            if (isset($row['country_id']) && is_numeric($row['country_id']) && (int) $row['country_id'] !== $countryId) return;   // a row for another country
            $cost  = $row['cost'] ?? $row['price'] ?? null;
            $count = $row['count'] ?? $row['numbers'] ?? $row['quantity'] ?? null;
            if (is_string($cost)) $cost = str_replace(',', '.', trim($cost));   // tolerate "1,5"
            if (!is_numeric($cost) || !is_numeric($count)) return;
            $id   = (isset($row['application_id']) && is_numeric($row['application_id'])) ? (int) $row['application_id'] : (int) $appId;
            $name = trim((string) ($row['application'] ?? $row['application_name'] ?? ''));
            $out[$id] = ['cost' => (float) $cost, 'count' => (int) $count] + ($name !== '' ? ['name' => $name] : []);
        };
        $first = reset($j);
        if ($isRow($first)) { foreach ($j as $aid => $row) $add($aid, $row); return $out; }                      // keyed by service, values are price rows (real answer)
        if (array_keys($j) === range(0, count($j) - 1) && is_array($first) && isset($first['application_id'])) { // a plain list of rows
            foreach ($j as $r) $add($r['application_id'] ?? 0, $r);
            return $out;
        }
        $block = $j[$countryId] ?? null;                                                                          // documented: country -> service -> row
        if (is_array($block) && $isRow(reset($block))) { foreach ($block as $aid => $row) $add($aid, $row); return $out; }
        if (count($j) === 1 && is_array($first) && $isRow(reset($first))) foreach ($first as $aid => $row) $add($aid, $row);   // one lone block
        return $out;
    }
    /** Raw answer for the admin debug view (token never included). */
    public function probe(string $path, array $params = []): array {
        $params['token'] = $this->token;
        $ch = curl_init($this->base . $path . '?' . http_build_query($params));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 25]);
        $res = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        return ['http' => $code, 'curl_error' => $err, 'json' => json_decode((string) $res, true), 'head' => substr((string) $res, 0, 700), 'bytes' => strlen((string) $res)];
    }
    /** @return array{request_id:int,number:string} */
    public function getNumber(int $countryId, int $applicationId): array {
        $j = $this->call('get-number', ['country_id' => $countryId, 'application_id' => $applicationId]);
        // The docs say request_id + number; accept the other names such APIs use, so a purchase SMS-Man has already billed is never thrown away.
        $id  = $j['request_id'] ?? $j['id'] ?? $j['requestId'] ?? null;
        $num = $j['number'] ?? $j['phone'] ?? $j['phone_number'] ?? $j['msisdn'] ?? null;
        if (is_numeric($id) && (int) $id > 0 && is_scalar($num) && trim((string) $num) !== '') return ['request_id' => (int) $id, 'number' => trim((string) $num)];
        $raw = substr(json_encode($j), 0, 400);
        app_log('error', 'smsman', 'get-number answered, but without a usable request id and number: ' . $raw, ['supplier' => 'SMS-Man', 'raw_answer' => $raw]);
        if (is_numeric($id) && (int) $id > 0) { try { $this->setStatus((int) $id, 'reject'); } catch (Throwable $e) { /* logged by the client */ } }   // an allocation we cannot hand over: cancel it so we are not billed
        throw new SmsManException('SMS-Man answered without a number', false, null, 200, $raw);
    }
    /** @return array{code:?string,waiting:bool} */
    public function getSms(int $requestId): array {
        $j = $this->raw('get-sms', ['request_id' => $requestId]);
        if (!empty($j['sms_code'])) return ['code' => (string) $j['sms_code'], 'waiting' => false];
        if (($j['error_code'] ?? '') === 'wait_sms') return ['code' => null, 'waiting' => true];
        $msg = $j['error_msg'] ?? ($j['error_code'] ?? 'Unknown status');
        app_log('warning', 'smsman', 'get-sms returned an unexpected status: ' . (is_array($msg) ? json_encode($msg) : (string) $msg), ['supplier' => 'SMS-Man', 'request_id' => $requestId, 'raw_answer' => json_encode($j)]);
        throw new SmsManException(is_array($msg) ? json_encode($msg) : (string) $msg, true, isset($j['error_code']) ? (string) $j['error_code'] : null);
    }
    /** $status: ready | close | reject | used.  reject = cancel before a code arrives (SMS-Man refunds you). */
    public function setStatus(int $requestId, string $status): void { $this->call('set-status', ['request_id' => $requestId, 'status' => $status]); }
}
