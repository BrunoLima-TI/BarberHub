<?php

namespace App\Enums;

enum CompanyRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Barber = 'barber';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Proprietário',
            self::Admin => 'Administrador',
            self::Barber => 'Barbeiro',
        };
    }

    public function canManageCompany(): bool
    {
        return $this === self::Owner;
    }

    public function canManageOperations(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }
}
