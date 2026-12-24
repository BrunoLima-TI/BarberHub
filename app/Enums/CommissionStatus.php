<?php

namespace App\Enums;

enum CommissionStatus: string
{
    case Pending = 'pending';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Cancelled => 'Estornada',
        };
    }
}
