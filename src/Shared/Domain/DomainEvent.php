<?php

declare(strict_types=1);

namespace Athrift\Shared\Domain;

use Illuminate\Support\Str;

/**
 * Base class for all Domain Events.
 *
 * WHY: Domain Events are the primary communication mechanism between bounded
 * contexts. When a significant business action occurs (e.g., ContributionRecorded),
 * the domain fires an event. Listeners in OTHER contexts (Audit, Notification,
 * Ledger) react independently — achieving loose coupling without direct calls.
 *
 * Every concrete domain event MUST record the timestamp at the moment it occurred
 * (not when it was processed), so that audit logs accurately reflect business time.
 */
abstract class DomainEvent
{
    /** @var \DateTimeImmutable The exact moment this business event occurred. */
    public readonly \DateTimeImmutable $occurredAt;

    /** @var string A unique identifier for this event instance (for idempotency). */
    public readonly string $eventId;

    public function __construct()
    {
        $this->occurredAt = new \DateTimeImmutable;
        $this->eventId = Str::ulid()->toString();
    }

    /**
     * The canonical name of this event, used in audit logs.
     * Example: "contribution.recorded", "member.joined"
     */
    abstract public function eventName(): string;
}
