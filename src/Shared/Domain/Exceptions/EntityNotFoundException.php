<?php

declare(strict_types=1);

namespace Athrift\Shared\Domain\Exceptions;

use RuntimeException;

/**
 * Thrown when a requested entity cannot be found in the persistence layer.
 * Controllers should catch this and return an appropriate 404 response.
 */
final class EntityNotFoundException extends RuntimeException
{
    public static function forEntity(string $entityClass, string $id): self
    {
        $name = class_basename($entityClass);

        return new self("{$name} with ID [{$id}] was not found.");
    }
}
