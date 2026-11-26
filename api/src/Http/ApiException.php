<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Üzleti / szerződés szerinti API-hiba. A hibaforma a Java backendével azonos:
 * 422 = {message, errors: {mező: [üzenet]}}, egyéb = {message, ...extra} (pl. {code: "plan_required", feature, required_plan}).
 */
class ApiException extends \RuntimeException
{
    /**
     * @param array<string, list<string>> $errors
     * @param array<string, mixed>        $extra
     */
    public function __construct(
        private readonly int $status,
        string $message,
        private readonly array $errors = [],
        private readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    /** Mezőhiba (alapból 422). */
    public static function field(string $field, string $message, int $status = 422): self
    {
        return new self($status, $message, [$field => [$message]]);
    }

    public static function forbidden(string $message): self
    {
        return new self(403, $message);
    }

    public static function notFound(string $message = 'Nem található.'): self
    {
        return new self(404, $message);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return array<string, mixed> */
    public function extra(): array
    {
        return $this->extra;
    }
}
