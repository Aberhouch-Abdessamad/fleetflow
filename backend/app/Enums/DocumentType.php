<?php

declare(strict_types=1);

namespace App\Enums;

enum DocumentType: string
{
    // Vehicle
    case VehicleRegistration = 'VEHICLE_REGISTRATION';
    case Insurance = 'INSURANCE';
    case TechnicalInspection = 'TECHNICAL_INSPECTION';
    case OperatingLicense = 'OPERATING_LICENSE';
    case TaxDocument = 'TAX_DOCUMENT';

    // Driver
    case DrivingLicense = 'DRIVING_LICENSE';
    case IdentityDocument = 'IDENTITY_DOCUMENT';
    case EmploymentDocument = 'EMPLOYMENT_DOCUMENT';
    case Other = 'OTHER';

    public function label(): string
    {
        return ucwords(strtolower(str_replace('_', ' ', $this->value)));
    }

    public function forVehicles(): bool
    {
        return in_array($this, [self::VehicleRegistration, self::Insurance, self::TechnicalInspection, self::OperatingLicense, self::TaxDocument, self::Other], true);
    }

    public function forDrivers(): bool
    {
        return in_array($this, [self::DrivingLicense, self::IdentityDocument, self::EmploymentDocument, self::Other], true);
    }

    /** Mandatory documents block activation/assignment when missing or invalid. */
    public function isMandatory(): bool
    {
        return in_array($this, [self::VehicleRegistration, self::Insurance, self::TechnicalInspection, self::DrivingLicense, self::IdentityDocument], true);
    }

    /** Only one live document per type (except OTHER). */
    public function isSingleton(): bool
    {
        return $this !== self::Other;
    }

    public function requiresExpiry(): bool
    {
        return in_array($this, [self::Insurance, self::TechnicalInspection, self::OperatingLicense, self::DrivingLicense, self::IdentityDocument, self::VehicleRegistration], true);
    }

    /** @return list<self> */
    public static function vehicleTypes(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t) => $t->forVehicles()));
    }

    /** @return list<self> */
    public static function driverTypes(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t) => $t->forDrivers()));
    }
}
