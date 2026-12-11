<?php
// Encrypts account credentials at rest (libsodium). Generate a key once with:
//   php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
// and put it in .env as DATA_ENC_KEY. Losing this key = losing access to stored credentials.
function data_key(): string {
    $raw = base64_decode($_ENV['DATA_ENC_KEY'] ?? '', true);
    if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
        throw new RuntimeException('DATA_ENC_KEY must be base64 of 32 random bytes.');
    }
    return $raw;
}
function enc_data(string $plain): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, data_key()));
}
function dec_data(?string $blob): ?string {
    if (!$blob) return null;
    $raw = base64_decode($blob, true);
    $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    if ($raw === false || strlen($raw) <= $n) return null;
    $plain = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), data_key());
    return $plain === false ? null : $plain;
}
