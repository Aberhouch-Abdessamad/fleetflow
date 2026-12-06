<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Every notification the platform can send. Company settings hold the
 * default channels per event; users may override them for themselves.
 */
enum NotificationEvent: string
{
    case TripAssigned = 'trip_assigned';
    case AssignmentAccepted = 'assignment_accepted';
    case AssignmentRejected = 'assignment_rejected';
    case TripStarted = 'trip_started';
    case TripDelayed = 'trip_delayed';
    case TripCompleted = 'trip_completed';
    case VehicleBreakdown = 'vehicle_breakdown';
    case IncidentReported = 'incident_reported';
    case InspectionFailed = 'inspection_failed';
    case MaintenanceDue = 'maintenance_due';
    case MaintenanceRequested = 'maintenance_requested';
    case MaintenanceCompleted = 'maintenance_completed';
    case DocumentExpiring = 'document_expiring';
    case LicenseExpiring = 'license_expiring';
    case FuelSubmitted = 'fuel_submitted';
    case ExpenseSubmitted = 'expense_submitted';
    case ExpenseApproved = 'expense_approved';
    case ExpenseRejected = 'expense_rejected';
    case OrderDelivered = 'order_delivered';
    case OrderRequested = 'order_requested';
    case TrackingAlert = 'tracking_alert';

    public function label(): string
    {
        return match ($this) {
            self::TripAssigned => 'New trip assigned',
            self::AssignmentAccepted => 'Assignment accepted',
            self::AssignmentRejected => 'Assignment rejected',
            self::TripStarted => 'Trip started',
            self::TripDelayed => 'Trip delayed',
            self::TripCompleted => 'Trip completed',
            self::VehicleBreakdown => 'Vehicle breakdown',
            self::IncidentReported => 'Incident reported',
            self::InspectionFailed => 'Inspection failed',
            self::MaintenanceDue => 'Maintenance due',
            self::MaintenanceRequested => 'Maintenance requested',
            self::MaintenanceCompleted => 'Maintenance completed',
            self::DocumentExpiring => 'Document expiring (insurance, registration…)',
            self::LicenseExpiring => 'Driving licence expiring',
            self::FuelSubmitted => 'Fuel record submitted',
            self::ExpenseSubmitted => 'Expense submitted',
            self::ExpenseApproved => 'Expense approved',
            self::ExpenseRejected => 'Expense rejected',
            self::OrderDelivered => 'Order delivered',
            self::OrderRequested => 'New order from the customer portal',
            self::TrackingAlert => 'Tracking alert (speed, signal loss, deviation)',
        };
    }

    /** @return array{in_app: bool, email: bool, sms: bool} */
    public function defaultChannels(): array
    {
        $urgent = in_array($this, [self::VehicleBreakdown, self::TripAssigned], true);

        return [
            'in_app' => true,
            'email' => ! in_array($this, [self::TrackingAlert, self::TripStarted, self::FuelSubmitted, self::AssignmentAccepted], true),
            'sms' => $urgent,
        ];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $e) => $e->value, self::cases());
    }
}
