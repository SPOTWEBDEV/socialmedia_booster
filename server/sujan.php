<?php
class SujanException extends RuntimeException {
    /** true = supplier definitely rejected it (safe to refund). false = outcome unknown (timeout / 5xx). */
    public bool $definite;
    public function __construct(string $m, bool $definite) { parent::__construct($m); $this->definite = $definite; }
}
class SujanClient {
    private string $base; private string $key;
    public function __construct() {
        $this->base = rtrim($_ENV['SUJAN_BASE_URL'] ?? 'https://api.sujanlogsmarketplace.com/v1', '/');
        $this->key  = $_ENV['SUJAN_API_KEY'] ?? '';
    }
    private function call(string $method, string $path, ?array $body = null, int $timeout = 30): array {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key, 'Content-Type: application/json', 'Accept: application/json'],
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($res === false) throw new SujanException('Supplier unreachable: ' . $err, false);
        $json = json_decode($res, true);
        if ($code >= 500 || !is_array($json)) throw new SujanException('Supplier error (' . $code . ')', false);
        if ($code >= 400) throw new SujanException($json['message'] ?? ('Supplier rejected the request (' . $code . ')'), true);
        return $json;
    }
    public function balance(): array         { return $this->call('GET', '/balance', null, 6); }
    public function products(): array        { return $this->call('GET', '/products'); }
    public function stock(int $id): array    { return $this->call('GET', "/products/$id/stock"); }
    public function pricing(int $id): array  { return $this->call('GET', "/products/$id/pricing"); }
    public function order(array $payload): array { return $this->call('POST', '/orders', $payload); }
    public function getOrder(string $id): array  { return $this->call('GET', '/orders/' . rawurlencode($id)); }
}
