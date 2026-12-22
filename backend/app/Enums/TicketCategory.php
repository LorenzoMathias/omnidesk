<?php

namespace App\Enums;

enum TicketCategory: string
{
    case Infrastructure = 'infrastructure';
    case Access = 'access';
    case Software = 'software';
    case Billing = 'billing';
    case Other = 'other';
}
