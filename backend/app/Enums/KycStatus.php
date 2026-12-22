<?php

namespace App\Enums;

enum KycStatus: string
{
    case UNSUBMITTED = 'unsubmitted';
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case SUSPENDED = 'suspended';
}
