<?php
declare(strict_types=1);

namespace App\Core;

/** Thrown anywhere in the request to return a JSON error with a status code. */
class HttpException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message, $status);
    }

    public static function validation(array $errors): self
    {
        return new self(422, 'Validation failed', $errors);
    }

    public static function forbidden(string $message = 'You do not have permission to perform this action'): self
    {
        return new self(403, $message);
    }

    public static function notFound(string $message = 'Resource not found'): self
    {
        return new self(404, $message);
    }
}
