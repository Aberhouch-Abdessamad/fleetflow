<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'CASH';
    case CompanyCard = 'COMPANY_CARD';
    case FuelCard = 'FUEL_CARD';
    case BankTransfer = 'BANK_TRANSFER';
    case Personal = 'PERSONAL';
    case Invoice = 'INVOICE';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::CompanyCard => 'Company card',
            self::FuelCard => 'Fuel card',
            self::BankTransfer => 'Bank transfer',
            self::Personal => 'Personal (reimbursable)',
            self::Invoice => 'Invoice',
        };
    }
}
