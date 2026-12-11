<?php

namespace App\Exceptions;

use RuntimeException;

class AppError extends RuntimeException
{
    /** @var array<string, string> */
    public array $errors;

    /**
     * @param array<string, string> $errors
     */
    public function __construct(string $message, int $httpCode = 400, array $errors = [])
    {
        parent::__construct($message, $httpCode);
        $this->errors = $errors;
    }
}
