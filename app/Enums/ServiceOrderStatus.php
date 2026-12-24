<?php

namespace App\Enums;

enum ServiceOrderStatus: string
{
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Pago',
            self::Cancelled => 'Estornado',
        };
    }
}
