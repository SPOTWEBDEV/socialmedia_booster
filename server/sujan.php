<?php
class SujanException extends RuntimeException {
    /** true = supplier definitely rejected it (safe to refund). false = outcome unknown (timeout / 5xx / unreadable answer). */
    public bool $definite;
    public int $http;          // HTTP status from the supplier (0 = no answer)
    public string $detail;     // first part of the supplier's raw answer, for admins and the error log
    public function __construct(string $m, bool $definite, int $http = 0, string $detail = '') {
        parent::__construct($m); $this->definite = $definite; $this->http = $http; $this->detail = $detail;
    }
}
class SujanClient {
    private string $base; private string $key;
    public function __construct() {
        $this->base = rtrim($_ENV['SUJAN_BASE_URL'] ?? 'https://api.sujanlogsmarketplace.com/v1', '/');
        $this->key  = $_ENV['SUJAN_API_KEY'] ?? '';
    }
    /** @return array{0:int,1:string,2:string} [http status, body, curl error] */
    private function send(string $method, string $path, ?array $body, int $timeout): array {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key, 'Content-Type: application/json', 'Accept: application/json'],
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        $res = curl_exec($ch);
        $out = [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $res === false ? '' : (string) $res, curl_error($ch)];
        curl_close($ch);
        return $out;
    }
    private function call(string $method, string $path, ?array $body = null, int $timeout = 30): array {
        [$code, $res, $err] = $this->send($method, $path, $body, $timeout);
        if ($code === 0) { error_log("Sujan $method $path unreachable: $err"); throw new SujanException('Supplier unreachable: ' . $err, false, 0, $err); }
        $json = json_decode($res, true);
        $snip = substr($res, 0, 300);
        if ($code >= 500 || !is_array($json)) {
            error_log("Sujan $method $path -> HTTP $code, unreadable/5xx body: $snip");
            throw new SujanException('Supplier error (HTTP ' . $code . ')', false, $code, $snip);
        }
        if ($code >= 400) {
            $msg = $json['message'] ?? $json['error'] ?? ('Supplier rejected the request (HTTP ' . $code . ')');
            error_log("Sujan $method $path -> HTTP $code: $snip");
            throw new SujanException(is_string($msg) ? $msg : json_encode($msg), true, $code, $snip);
        }
        return $json;
    }
    /** Raw answer for the admin debug view. Never throws. */
    public function probe(string $path): array {
        [$code, $res, $err] = $this->send('GET', $path, null, 15);
        return ['path' => $path, 'http' => $code, 'curl_error' => $err, 'body' => json_decode($res, true) ?? substr($res, 0, 600)];
    }
    public function balance(): array         { return $this->call('GET', '/balance', null, 6); }
    public function products(): array        { return $this->call('GET', '/products'); }
    public function stock(int $id): array    { return $this->call('GET', "/products/$id/stock"); }
    public function pricing(int $id): array  { return $this->call('GET', "/products/$id/pricing"); }
    public function order(array $payload): array { return $this->call('POST', '/orders', $payload); }
    public function getOrder(string $id): array  { return $this->call('GET', '/orders/' . rawurlencode($id)); }
}
