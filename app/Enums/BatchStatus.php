<?php

namespace App\Enums;

enum BatchStatus: string
{
    case Active = 'active';
    case Depleted = 'depleted';
    case Quarantined = 'quarantined';
}
