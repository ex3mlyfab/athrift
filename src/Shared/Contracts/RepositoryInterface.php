<?php

declare(strict_types=1);

namespace Athrift\Shared\Contracts;

/**
 * Base contract for all domain repositories.
 *
 * Repositories are the boundary between the domain layer and the persistence
 * infrastructure. They must never return Eloquent models to domain consumers —
 * they return Domain Entities or Value Objects only.
 */
interface RepositoryInterface
{
    // Marker interface — concrete repositories extend domain-specific contracts.
}
