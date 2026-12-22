<?php

namespace App\Enums;

enum PaymentType: string
{
    case OWNER_REGISTRATION = 'owner_registration';
    case RENTAL_BOOKING = 'rental_booking';
    case SECURITY_DEPOSIT = 'security_deposit';
    case LATE_FEE = 'late_fee';
    case DAMAGE_CHARGE = 'damage_charge';
}
