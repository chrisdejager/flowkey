<?php

declare(strict_types=1);

namespace App\Account\Infrastructure;

/**
 * Seals her tokens before they reach the database (Chris, 2026-12-10): libsodium XChaCha20-Poly1305, a random nonce
 * per value, and the id of the key in front, so a key can be rotated (one-way door 2): a new current key seals from
 * then on, the older keys still open what they sealed. The key id is authenticated with the ciphertext.
 *
 * Sealed: key id length (1 byte) . key id . nonce (24 bytes) . ciphertext with its tag. The keys come from
 * TOKEN_ENCRYPTION_KEYS (key id → 32 bytes, base64) and TOKEN_ENCRYPTION_CURRENT_KEY_ID, never from the database.
 */
final readonly class TokenCipher
{
    private const int NONCE_BYTES = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

    /** @var array<array-key, string> key id → 32 raw bytes; PHP makes a key id of only digits an int */
    private array $keys;
    /** What every value sealed now starts with: the current key id and its length. */
    private string $header;

    /** @param array<array-key, string> $keys key id → 32-byte key, base64 */
    public function __construct(#[\SensitiveParameter] array $keys, private string $currentKeyId)
    {
        $decoded = [];
        foreach ($keys as $id => $key) {
            $decoded[$id] = self::decodedKey((string) $id, $key);
        }
        if (!\array_key_exists($currentKeyId, $decoded)) {
            throw new \InvalidArgumentException(\sprintf('TOKEN_ENCRYPTION_CURRENT_KEY_ID "%s" is not one of TOKEN_ENCRYPTION_KEYS.', $currentKeyId));
        }
        $this->keys = $decoded;
        $this->header = pack('C', \strlen($currentKeyId)).$currentKeyId;
    }

    public function encrypt(#[\SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(self::NONCE_BYTES);

        return $this->header.$nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $this->header, $nonce, $this->keys[$this->currentKeyId]);
    }

    /** @throws TokenNotDecryptable */
    public function decrypt(string $sealed): string
    {
        $idLength = \ord($sealed[0] ?? "\0");
        $header = substr($sealed, 0, 1 + $idLength);
        $key = $this->keys[substr($header, 1)] ?? throw new TokenNotDecryptable('A stored token was sealed with a key id that is not configured.');
        $nonce = substr($sealed, 1 + $idLength, self::NONCE_BYTES);
        $plain = self::NONCE_BYTES === \strlen($nonce)
            ? sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($sealed, 1 + $idLength + self::NONCE_BYTES), $header, $nonce, $key)
            : false;

        return false === $plain ? throw new TokenNotDecryptable('A stored token does not open with its key: changed or cut off.') : $plain;
    }

    private static function decodedKey(string $id, #[\SensitiveParameter] string $key): string
    {
        if ('' === $id || \strlen($id) > 255) {
            throw new \InvalidArgumentException('A key id in TOKEN_ENCRYPTION_KEYS is 1 to 255 characters.');
        }
        $raw = base64_decode($key, true);
        if (false === $raw || SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES !== \strlen($raw)) {
            throw new \InvalidArgumentException(\sprintf('The key "%s" in TOKEN_ENCRYPTION_KEYS is not 32 bytes in base64.', $id));
        }

        return $raw;
    }
}
