<?php

declare(strict_types=1);

namespace App\Commerce\Exceptions;

use DomainException;

final class InvalidOrderTransitionException extends DomainException {}
