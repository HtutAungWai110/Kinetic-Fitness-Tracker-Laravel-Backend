<?php

declare(strict_types=1);

namespace App\Services\Calories;

use RuntimeException;

/**
 * Thrown when calories must be computed but the profile has no usable weight.
 *
 * The activity service turns this into a 422 response; using a domain exception
 * keeps the calculator free of HTTP concerns.
 */
final class MissingWeightException extends RuntimeException
{
    public function __construct(string $message = 'The user profile has no usable body weight.')
    {
        parent::__construct($message);
    }
}
