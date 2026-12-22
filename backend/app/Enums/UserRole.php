<?php

namespace App\Enums;

enum UserRole: string
{
    case User = 'user';
    case Agent = 'agent';
    case Admin = 'admin';

    public function isStaff(): bool
    {
        return in_array($this, [self::Agent, self::Admin], true);
    }
}
