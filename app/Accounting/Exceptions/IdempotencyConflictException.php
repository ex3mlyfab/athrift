<?php

namespace App\Accounting\Exceptions;

use RuntimeException;

class IdempotencyConflictException extends RuntimeException {}
