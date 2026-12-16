<?php

declare(strict_types=1);

namespace App\Shared\UI;

use App\Shared\Domain\Uuid;
use Symfony\Component\HttpFoundation\Request;

/**
 * The JSON object a command endpoint receives (POST /api/commands/<name>), read field by field at the boundary:
 * a field that is missing or of another shape throws InvalidCommand (400 invalid_command).
 */
final readonly class CommandBody
{
    /** @param array<mixed> $fields */
    private function __construct(private array $fields)
    {
    }

    public static function of(Request $request): self
    {
        try {
            $fields = json_decode($request->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidCommand('The body is not JSON.');
        }

        return \is_array($fields) && !array_is_list($fields) ? new self($fields) : throw new InvalidCommand('The body is not a JSON object.');
    }

    /** A string that is not empty. */
    public function string(string $name): string
    {
        $value = $this->fields[$name] ?? null;

        return \is_string($value) && '' !== $value ? $value : throw new InvalidCommand(\sprintf('%s is not a non-empty string.', $name));
    }

    /** A lowercase UUID, like our own ids. */
    public function uuid(string $name): string
    {
        $value = $this->string($name);

        return Uuid::isValid($value) ? $value : throw new InvalidCommand(\sprintf('%s is not a UUID.', $name));
    }

    /** A lowercase UUID, or null when the field is left out or null. */
    public function optionalUuid(string $name): ?string
    {
        return null === ($this->fields[$name] ?? null) ? null : $this->uuid($name);
    }

    /** An integer of 0 or more. */
    public function count(string $name): int
    {
        $value = $this->fields[$name] ?? null;

        return \is_int($value) && $value >= 0 ? $value : throw new InvalidCommand(\sprintf('%s is not an integer of 0 or more.', $name));
    }

    /** One of the numbers given; a JSON integer counts as the same number (1 is 1.0). */
    public function numberIn(string $name, float ...$allowed): float
    {
        $value = $this->fields[$name] ?? null;
        $number = \is_int($value) || \is_float($value) ? (float) $value : null;

        return null !== $number && \in_array($number, $allowed, true) ? $number
            : throw new InvalidCommand(\sprintf('%s is not one of %s.', $name, implode(', ', $allowed)));
    }

    /**
     * One of an enum's values.
     *
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     */
    public function oneOf(string $name, string $enum): string
    {
        $value = $this->string($name);

        return null !== $enum::tryFrom($value) ? $value : throw new InvalidCommand(\sprintf('%s is not one of %s.', $name, $enum));
    }
}
