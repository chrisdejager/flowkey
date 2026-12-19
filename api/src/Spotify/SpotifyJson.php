<?php

declare(strict_types=1);

namespace App\Spotify;

/**
 * Reads Spotify's JSON once, at the edge, into typed values: a field that is missing or of another type than the
 * adapter expects throws UnexpectedSpotifyAnswer, naming the field, never its value (it may be a title or a token).
 */
final class SpotifyJson
{
    /** @return array<string, mixed> */
    public static function decode(string $body): array
    {
        try {
            $decoded = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UnexpectedSpotifyAnswer('Spotify answered with something that is not JSON.', previous: $e);
        }

        return self::isObject($decoded) ? self::object($decoded) : throw new UnexpectedSpotifyAnswer('Spotify answered with JSON that is not an object.');
    }

    /**
     * The `error.reason` of a refusal's body (the Web API's player errors: NO_ACTIVE_DEVICE, PREMIUM_REQUIRED, …), or
     * null when the body has none. Never throws: a refusal stays a refusal whatever its body looks like.
     */
    public static function errorReason(string $body): ?string
    {
        $decoded = json_decode($body, true);
        $error = \is_array($decoded) ? $decoded['error'] ?? null : null;
        $reason = \is_array($error) ? $error['reason'] ?? null : null;

        return \is_string($reason) && '' !== $reason ? $reason : null;
    }

    /** @param array<string, mixed> $json */
    public static function string(array $json, string $field): string
    {
        $value = $json[$field] ?? null;

        return \is_string($value) && '' !== $value ? $value : throw self::unexpected($field, 'a text');
    }

    /**
     * A name or title: present, but it may be empty (Spotify allows a playlist, track or artist without one).
     *
     * @param array<string, mixed> $json
     */
    public static function text(array $json, string $field): string
    {
        $value = $json[$field] ?? null;

        return \is_string($value) ? $value : throw self::unexpected($field, 'a text');
    }

    /** @param array<string, mixed> $json */
    public static function optionalString(array $json, string $field): ?string
    {
        $value = $json[$field] ?? null;

        return null === $value || '' === $value ? null : (\is_string($value) ? $value : throw self::unexpected($field, 'a text'));
    }

    /** @param array<string, mixed> $json */
    public static function int(array $json, string $field): int
    {
        $value = $json[$field] ?? null;

        return \is_int($value) ? $value : throw self::unexpected($field, 'a number');
    }

    /** @param array<string, mixed> $json */
    public static function bool(array $json, string $field): bool
    {
        $value = $json[$field] ?? false;

        return \is_bool($value) ? $value : throw self::unexpected($field, 'true or false');
    }

    /**
     * @param array<string, mixed> $json
     *
     * @return array<string, mixed>
     */
    public static function objectIn(array $json, string $field): array
    {
        return self::optionalObjectIn($json, $field) ?? throw self::unexpected($field, 'an object');
    }

    /**
     * @param array<string, mixed> $json
     *
     * @return array<string, mixed>|null
     */
    public static function optionalObjectIn(array $json, string $field): ?array
    {
        $value = $json[$field] ?? null;
        if (null === $value) {
            return null;
        }

        return self::isObject($value) ? self::object($value) : throw self::unexpected($field, 'an object');
    }

    /**
     * The objects of a list; an empty (null) entry is left out, so one odd entry does not fail a whole page.
     *
     * @param array<string, mixed> $json
     *
     * @return list<array<string, mixed>>
     */
    public static function objectsIn(array $json, string $field): array
    {
        return array_values(array_filter(self::entriesIn($json, $field), static fn (?array $entry): bool => null !== $entry));
    }

    /**
     * The entries of a list, an empty (null) one kept: in a playlist it still takes a position.
     *
     * @param array<string, mixed> $json
     *
     * @return list<array<string, mixed>|null>
     */
    public static function entriesIn(array $json, string $field): array
    {
        $value = $json[$field] ?? null;
        if (!\is_array($value) || !array_is_list($value)) {
            throw self::unexpected($field, 'a list');
        }

        $entries = [];
        foreach ($value as $entry) {
            $entries[] = null === $entry ? null : (\is_array($entry) ? self::object($entry) : throw self::unexpected($field, 'a list of objects'));
        }

        return $entries;
    }

    /**
     * Decoded into arrays, an object is one with keys, or an empty one ({} and [] look the same then).
     *
     * @phpstan-assert-if-true array<mixed> $value
     */
    private static function isObject(mixed $value): bool
    {
        return \is_array($value) && ([] === $value || !array_is_list($value));
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<string, mixed>
     */
    private static function object(array $value): array
    {
        // A JSON object's keys are texts; PHP makes a numeric one an int, which no read here asks for.
        /** @var array<string, mixed> $value */
        return $value;
    }

    private static function unexpected(string $field, string $what): UnexpectedSpotifyAnswer
    {
        return new UnexpectedSpotifyAnswer(\sprintf('Spotify\'s field "%s" is not %s.', $field, $what));
    }
}
