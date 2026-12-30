<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Infrastructure;

use App\Account\Infrastructure\TokenCipher;
use App\Account\Infrastructure\TokenNotDecryptable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TokenCipherTest extends TestCase
{
    private const string OLD_KEY = 'AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=';
    private const string NEW_KEY = 'ICEiIyQlJicoKSorLC0uLzAxMjM0NTY3ODk6Ozw9Pj8=';

    #[Test]
    public function a_value_comes_back_as_it_went_in_and_is_not_stored_plain(): void
    {
        $cipher = new TokenCipher(['k1' => self::OLD_KEY], 'k1');

        $sealed = $cipher->encrypt('BQD-her-access-token');

        self::assertStringNotContainsString('her-access-token', $sealed);
        self::assertSame('BQD-her-access-token', $cipher->decrypt($sealed));
    }

    #[Test]
    public function the_sealed_value_starts_with_its_key_id_then_a_nonce(): void
    {
        $sealed = new TokenCipher(['k1' => self::OLD_KEY], 'k1')->encrypt('token');

        self::assertSame("\x02k1", substr($sealed, 0, 3));
        self::assertSame(3 + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES + \strlen('token') + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES, \strlen($sealed));
    }

    #[Test]
    public function two_encryptions_of_one_value_differ(): void
    {
        $cipher = new TokenCipher(['k1' => self::OLD_KEY], 'k1');

        self::assertNotSame($cipher->encrypt('token'), $cipher->encrypt('token'));
    }

    #[Test]
    public function a_value_sealed_with_an_older_key_still_opens_after_a_rotation(): void
    {
        $sealed = new TokenCipher(['k1' => self::OLD_KEY], 'k1')->encrypt('token');
        $rotated = new TokenCipher(['k1' => self::OLD_KEY, 'k2' => self::NEW_KEY], 'k2');

        self::assertSame('token', $rotated->decrypt($sealed));
        self::assertSame("\x02k2", substr($rotated->encrypt('token'), 0, 3));
    }

    /** PHP turns the array key '1' into the number 1; the key id stays text. */
    #[Test]
    public function a_key_id_of_digits_only_seals_and_opens(): void
    {
        $cipher = new TokenCipher(['1' => self::OLD_KEY], '1');

        $sealed = $cipher->encrypt('token');

        self::assertSame("\x011", substr($sealed, 0, 2));
        self::assertSame('token', $cipher->decrypt($sealed));
    }

    /** @return iterable<string, array{\Closure(string): string}> */
    public static function spoiled(): iterable
    {
        yield 'a flipped byte in the ciphertext' => [static fn (string $sealed): string => substr($sealed, 0, -1).(substr($sealed, -1) ^ "\x01")];
        yield 'another key id with the same key' => [static fn (string $sealed): string => "\x02k3".substr($sealed, 3)];
        yield 'an unknown key id' => [static fn (string $sealed): string => "\x02k9".substr($sealed, 3)];
        yield 'a key id longer than the value' => [static fn (string $sealed): string => "\xFFk1"];
        yield 'cut off inside the nonce' => [static fn (string $sealed): string => substr($sealed, 0, 20)];
        yield 'nothing' => [static fn (string $sealed): string => ''];
    }

    /** @param \Closure(string): string $spoil */
    #[Test]
    #[DataProvider('spoiled')]
    public function a_spoiled_value_is_refused(\Closure $spoil): void
    {
        $cipher = new TokenCipher(['k1' => self::OLD_KEY, 'k3' => self::OLD_KEY], 'k1');

        $this->expectException(TokenNotDecryptable::class);

        $cipher->decrypt($spoil($cipher->encrypt('token')));
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function badKeys(): iterable
    {
        yield 'no keys' => [[], 'k1'];
        yield 'the current key id unknown' => [['k1' => self::OLD_KEY], 'k2'];
        yield 'a key of 16 bytes' => [['k1' => base64_encode(str_repeat('x', 16))], 'k1'];
        yield 'a key of 33 bytes' => [['k1' => base64_encode(str_repeat('x', 33))], 'k1'];
        yield 'a key that is not base64' => [['k1' => str_repeat('!', 44)], 'k1'];
        yield 'an empty key id' => [['' => self::OLD_KEY], ''];
        yield 'a key id of 256 characters' => [[str_repeat('k', 256) => self::OLD_KEY], str_repeat('k', 256)];
    }

    /** @param array<string, string> $keys */
    #[Test]
    #[DataProvider('badKeys')]
    public function bad_keys_are_refused_at_the_start(array $keys, string $current): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new TokenCipher($keys, $current);
    }

    #[Test]
    public function a_key_id_of_255_characters_is_accepted(): void
    {
        $id = str_repeat('k', 255);

        self::assertSame('token', new TokenCipher([$id => self::OLD_KEY], $id)->decrypt(new TokenCipher([$id => self::OLD_KEY], $id)->encrypt('token')));
    }

    #[Test]
    public function the_refusal_names_the_key_id_but_never_a_key(): void
    {
        try {
            new TokenCipher(['k1' => base64_encode(str_repeat('x', 16))], 'k1');
            self::fail('A short key was accepted.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('"k1"', $e->getMessage());
            self::assertStringNotContainsString(base64_encode(str_repeat('x', 16)), $e->getMessage());
        }
    }
}
