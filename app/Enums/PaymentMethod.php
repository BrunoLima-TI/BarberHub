<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Pix = 'pix';
    case Cash = 'cash';
    case CreditCard = 'credit_card';
    case DebitCard = 'debit_card';

    public function label(): string
    {
        return match ($this) {
            self::Pix => 'Pix',
            self::Cash => 'Dinheiro',
            self::CreditCard => 'Cartão de crédito',
            self::DebitCard => 'Cartão de débito',
        };
    }
}
