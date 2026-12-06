export type CompanyStatus = 'PENDING' | 'ACTIVE' | 'REJECTED' | 'SUSPENDED';
export type UserStatus = 'PENDING' | 'ACTIVE' | 'INACTIVE';

export type RoleName =
  | 'super_admin'
  | 'company_admin'
  | 'fleet_manager'
  | 'dispatcher'
  | 'driver'
  | 'maintenance_manager'
  | 'accountant'
  | 'viewer'
  | 'customer';

export interface Ref {
  id: number;
  name: string;
}

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  job_title: string | null;
  status: UserStatus;
  is_super_admin: boolean;
  roles: RoleName[];
  permissions: string[];
  branch: Ref | null;
  /** Set for customer portal accounts only. */
  customer?: { id: number; name: string; company_name: string | null } | null;
  company: {
    id: number;
    name: string;
    status: CompanyStatus;
    has_logo: boolean;
    rejection_reason: string | null;
    suspension_reason: string | null;
    settings: { timezone: string; currency: string; distance_unit: 'km' | 'mi' } | null;
  } | null;
}

export interface Company {
  id: number;
  name: string;
  legal_name: string;
  slug: string;
  registration_number: string;
  email: string;
  phone: string;
  country: string;
  city: string;
  address: string;
  contact_person_name: string;
  contact_person_phone: string | null;
  has_logo: boolean;
  status: CompanyStatus;
  submitted_at: string | null;
  approved_at: string | null;
  rejection_reason: string | null;
  suspension_reason: string | null;
  suspended_at: string | null;
  created_at: string;
  reviewed_at?: string | null;
  reviewer?: Ref | null;
  users_count?: number;
  branches_count?: number;
}

export interface WorkingDay {
  enabled: boolean;
  start: string;
  end: string;
}

export type Weekday = 'monday' | 'tuesday' | 'wednesday' | 'thursday' | 'friday' | 'saturday' | 'sunday';

export interface CompanySettings {
  timezone: string;
  currency: string;
  distance_unit: 'km' | 'mi';
  working_hours: Record<Weekday, WorkingDay>;
  fuel_types: string[];
  notification_preferences: Record<string, { in_app: boolean; email: boolean; sms?: boolean }>;
  tracking: {
    demo_mode: boolean;
    speed_limit_kmh: number;
    signal_loss_minutes: number;
    unexpected_stop_minutes: number;
    route_deviation_meters: number;
    min_update_interval_seconds: number;
  };
  maintenance_rules: {
    reminder_days_before: number;
    reminder_km_before: number;
    block_assignment_when_overdue: boolean;
  };
  document_reminder_days: number[];
  block_assignment_on_expired_documents: boolean;
  require_pre_trip_inspection: boolean;
  allow_order_split: boolean;
  updated_at: string | null;
}

export interface SettingsOptions {
  fuel_types: string[];
  notification_events: { value: string; label: string }[];
  days: Weekday[];
  timezones: string[];
}

export interface Branch {
  id: number;
  name: string;
  code: string;
  email: string | null;
  phone: string | null;
  address: string | null;
  city: string | null;
  country: string | null;
  latitude: number | null;
  longitude: number | null;
  is_headquarters: boolean;
  is_active: boolean;
  manager?: Ref | null;
  users_count?: number;
  departments_count?: number;
  created_at: string;
}

export interface Department {
  id: number;
  name: string;
  code: string;
  description: string | null;
  is_active: boolean;
  branch?: Ref | null;
  users_count?: number;
  created_at: string;
}

export interface VehicleCategory {
  id: number;
  name: string;
  type: string;
  license_category: string | null;
  description: string | null;
  is_active: boolean;
  created_at: string;
}

export interface User {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  job_title: string | null;
  status: UserStatus;
  last_login_at: string | null;
  branch?: Ref | null;
  department?: Ref | null;
  roles?: RoleName[];
  direct_permissions?: string[];
  created_at: string;
}

export interface RoleDefinition {
  name: RoleName;
  label: string;
  description: string;
  permissions: string[];
}

export interface PermissionGroup {
  group: string;
  permissions: string[];
}

export interface AuditLog {
  id: number;
  action: string;
  subject_type: string | null;
  subject_id: number | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  metadata: Record<string, unknown> | null;
  ip_address: string | null;
  user: { id: number; name: string; email: string } | null;
  company?: Ref | null;
  user_agent?: string | null;
  created_at: string;
}

export interface CompanyOverview {
  users: { total: number; active: number; inactive: number };
  branches: { total: number; active: number };
  departments: number;
  vehicle_categories: number;
  setup_checklist: { key: string; label: string; done: boolean }[];
  recent_activity: AuditLog[] | null;
  vehicles?: Record<string, number>;
  drivers?: Record<string, number>;
  trips?: { today: number; running: number; delayed: number; completed_today: number; unassigned: number; on_time_rate_30d: number | null; series: { date: string; completed: number; failed: number }[] };
  orders?: { pending: number; to_plan: number; in_transit: number; delivered_today: number; failed: number };
  expiring_documents?: { id: number; type: string; expiry_date: string; days_left: number | null; owner: { kind: 'vehicle' | 'driver'; id: number; name: string } }[];
  maintenance?: { open: number; in_progress: number; overdue_schedules: number };
  incidents_open?: number;
  tracking_alerts_open?: number;
  finance?: { currency: string; spend_month: number; fuel_month: number; maintenance_month: number; awaiting_approval: number; fuel_awaiting_review: number };
}

export interface PlatformStats {
  companies: {
    total: number;
    by_status: Record<CompanyStatus, number>;
    awaiting_review: number;
  };
  users: { total: number; active: number; active_last_30_days: number };
  registrations_by_month: { month: string; total: number }[];
}

// ---------------------------------------------------------------- Phase 2
export type VehicleStatus = 'AVAILABLE' | 'ASSIGNED' | 'ON_TRIP' | 'MAINTENANCE' | 'OUT_OF_SERVICE' | 'INACTIVE';
export type DriverStatus = 'AVAILABLE' | 'ASSIGNED' | 'ON_DUTY' | 'ON_LEAVE' | 'SUSPENDED' | 'INACTIVE';
export type DocumentStatus = 'VALID' | 'EXPIRING_SOON' | 'EXPIRED' | 'PENDING_VERIFICATION' | 'REJECTED';

export interface Attachment {
  id: number;
  collection: string;
  name: string;
  mime_type: string;
  size: number;
  is_image: boolean;
  url: string;
  metadata: Record<string, unknown> | null;
  created_at: string;
}

export interface Vehicle {
  id: number;
  registration_number: string;
  name: string;
  brand: string;
  model: string;
  manufacturing_year: number;
  vin: string | null;
  fuel_type: string;
  capacity_kg: number;
  tank_capacity_l: number | null;
  capacity_volume_m3: number | null;
  current_mileage: number;
  purchase_date: string | null;
  status: VehicleStatus;
  notes: string | null;
  activated_at: string | null;
  category?: { id: number; name: string; type: string; license_category: string | null } | null;
  branch?: Ref | null;
  insurance_expiry?: string | null;
  registration_expiry?: string | null;
  technical_inspection_expiry?: string | null;
  blockers?: string[];
  photo?: Attachment | null;
  created_at: string;
}

export interface Driver {
  id: number;
  full_name: string;
  employee_number: string | null;
  phone: string;
  email: string | null;
  address: string | null;
  license_number: string;
  license_categories: string[];
  effective_license_categories: string[];
  license_expiry: string;
  license_days_left: number | null;
  employment_date: string | null;
  emergency_contact_name: string | null;
  emergency_contact_phone: string | null;
  status: DriverStatus;
  status_reason: string | null;
  is_approved: boolean;
  approved_at: string | null;
  branch?: Ref | null;
  user?: { id: number; email: string; status: UserStatus } | null;
  photo?: Attachment | null;
  blockers?: string[];
  created_at: string;
}

export interface DocumentVersion {
  id: number;
  version: number;
  number: string | null;
  issue_date: string | null;
  expiry_date: string | null;
  status: 'PENDING_VERIFICATION' | 'VERIFIED' | 'REJECTED';
  file: { name: string; mime_type: string; size: number; url: string };
  uploaded_by?: Ref | null;
  reviewed_by?: Ref | null;
  reviewed_at: string | null;
  rejection_reason: string | null;
  created_at: string;
}

export interface FleetDocument {
  id: number;
  type: string;
  type_label: string;
  title: string | null;
  is_mandatory: boolean;
  number: string | null;
  issue_date: string | null;
  expiry_date: string | null;
  days_until_expiry: number | null;
  status: DocumentStatus;
  current_version?: DocumentVersion | null;
  pending_version?: DocumentVersion | null;
  versions?: DocumentVersion[];
  owner?: { type: 'vehicle' | 'driver'; id: number; name: string } | null;
  updated_at: string;
}

export interface DocumentTypeOption {
  value: string;
  label: string;
  mandatory: boolean;
  requires_expiry: boolean;
}

export interface FleetOptions {
  fuel_types: string[];
  vehicle_categories: { id: number; name: string; type: string; license_category: string | null }[];
  license_categories: string[];
  vehicle_statuses: VehicleStatus[];
  driver_statuses: DriverStatus[];
  vehicle_document_types: DocumentTypeOption[];
  driver_document_types: DocumentTypeOption[];
}

export interface OdometerReading {
  id: number;
  reading: number;
  source: string;
  recorded_at: string;
  recorded_by?: Ref | null;
}

// ---------------------------------------------------------------- Phase 3
export type OrderStatus = 'PENDING' | 'CONFIRMED' | 'ASSIGNED' | 'PICKED_UP' | 'IN_TRANSIT' | 'OUT_FOR_DELIVERY' | 'DELIVERED' | 'FAILED' | 'RETURNED' | 'CANCELLED';
export type TripStatus = 'DRAFT' | 'SCHEDULED' | 'ASSIGNED' | 'ACCEPTED' | 'IN_PROGRESS' | 'DELAYED' | 'COMPLETED' | 'CANCELLED' | 'REJECTED' | 'FAILED';
export type Priority = 'LOW' | 'NORMAL' | 'HIGH' | 'URGENT';

export interface CustomerAddress {
  id: number;
  label: string;
  address: string;
  city: string | null;
  country: string | null;
  postal_code: string | null;
  full_address: string;
  latitude: number | null;
  longitude: number | null;
  contact_name: string | null;
  contact_phone: string | null;
  instructions: string | null;
  is_default: boolean;
}

export interface Customer {
  id: number;
  name: string;
  company_name: string | null;
  email: string | null;
  phone: string | null;
  billing_address: string | null;
  notes: string | null;
  is_active: boolean;
  addresses?: CustomerAddress[];
  orders_count?: number;
  created_at: string;
}

export interface HistoryEntry {
  id: number;
  from: string | null;
  to: string;
  note: string | null;
  user: Ref | null;
  created_at: string;
}

export interface Delivery {
  id: number;
  trip_id: number;
  order_id: number;
  trip_stop_id: number | null;
  status: 'PENDING' | 'DELIVERED' | 'FAILED';
  recipient_name: string | null;
  failure_reason: string | null;
  notes: string | null;
  recorded_at: string | null;
  recorded_by?: Ref | null;
  evidence?: Attachment[];
}

export interface Order {
  id: number;
  reference: string;
  status: OrderStatus;
  priority: Priority;
  /** STAFF = entered by the team, PORTAL = placed by the customer online. */
  source?: 'STAFF' | 'PORTAL';
  customer?: { id: number; name: string; company_name: string | null; email: string | null; phone: string | null } | null;
  delivery_address_id: number | null;
  pickup_address: string;
  pickup_latitude: number | null;
  pickup_longitude: number | null;
  delivery_address: string;
  delivery_latitude: number | null;
  delivery_longitude: number | null;
  delivery_contact_name: string | null;
  delivery_contact_phone: string | null;
  package_description: string | null;
  cargo_weight_kg: number;
  quantity: number;
  requested_delivery_date: string | null;
  special_instructions: string | null;
  failure_reason: string | null;
  cancellation_reason: string | null;
  confirmed_at: string | null;
  delivered_at: string | null;
  tracking_token?: string;
  items?: { id: number; description: string; sku: string | null; quantity: number; unit_weight_kg: number }[];
  history?: HistoryEntry[];
  trips?: { id: number; reference: string; status: TripStatus; planned_departure_at: string | null }[];
  deliveries?: Delivery[];
  created_at: string;
}

export interface TripStop {
  id: number;
  sequence: number;
  type: 'PICKUP' | 'DELIVERY' | 'WAYPOINT';
  order_id: number | null;
  address: string;
  latitude: number | null;
  longitude: number | null;
  contact_name: string | null;
  contact_phone: string | null;
  status: 'PENDING' | 'ARRIVED' | 'COMPLETED' | 'SKIPPED';
  arrived_at: string | null;
  completed_at: string | null;
}

export interface TripAssignmentEntry {
  id: number;
  status: 'PENDING' | 'ACCEPTED' | 'REJECTED' | 'SUPERSEDED' | 'CANCELLED';
  driver: { id: number; full_name: string } | null;
  vehicle: { id: number; registration_number: string } | null;
  assigned_by: Ref | null;
  responded_at: string | null;
  response_note: string | null;
  created_at: string;
}

export interface Trip {
  id: number;
  reference: string;
  trip_type: 'DELIVERY' | 'PICKUP' | 'TRANSFER' | 'SERVICE';
  status: TripStatus;
  status_reason: string | null;
  priority: Priority;
  origin_address: string;
  origin_latitude: number | null;
  origin_longitude: number | null;
  destination_address: string;
  destination_latitude: number | null;
  destination_longitude: number | null;
  planned_departure_at: string | null;
  expected_arrival_at: string | null;
  actual_departure_at: string | null;
  actual_arrival_at: string | null;
  cargo_weight_kg: number;
  planned_distance_km: number | null;
  departure_mileage: number | null;
  arrival_mileage: number | null;
  distance_driven_km: number | null;
  notes: string | null;
  is_late_start: boolean;
  branch?: Ref | null;
  driver?: { id: number; full_name: string; phone: string } | null;
  vehicle?: { id: number; registration_number: string; name: string; capacity_kg: number } | null;
  orders?: Order[];
  orders_count?: number;
  stops?: TripStop[];
  deliveries?: Delivery[];
  assignments?: TripAssignmentEntry[];
  history?: HistoryEntry[];
  pre_trip_inspection?: { id: number; reference: string; status: InspectionStatus } | null;
  post_trip_inspection?: { id: number; reference: string; status: InspectionStatus } | null;
  incidents?: Incident[];
  created_at: string;
}

export interface Availability {
  vehicles: { vehicle: Vehicle; blockers: string[] }[];
  drivers: { driver: Driver; blockers: string[] }[];
}

export interface DispatchBoard {
  needs_assignment: Trip[];
  awaiting_driver: Trip[];
  running: Trip[];
  late_starts: Trip[];
  unplanned_orders: Order[];
  failed_orders: Order[];
  counts: { pending_orders: number; unplanned_orders: number; delayed_trips: number };
}

export interface PublicTracking {
  reference: string;
  company: string | null;
  status: OrderStatus;
  status_label: string;
  requested_delivery_date: string | null;
  delivered_at: string | null;
  estimated_arrival: string | null;
  delivery_city: string | null;
  timeline: { label: string; at: string | null }[];
}

// ---------------------------------------------------------------- Phase 4
export type InspectionStatus = 'PASSED' | 'NEEDS_REVIEW' | 'FAILED' | 'REVIEWED';
export type InspectionType = 'PRE_TRIP' | 'POST_TRIP' | 'ROUTINE';

export interface InspectionTemplateItem {
  id: number;
  label: string;
  description: string | null;
  is_critical: boolean;
  requires_photo_on_fail: boolean;
  sort_order: number;
}

export interface InspectionTemplate {
  id: number;
  name: string;
  type: InspectionType;
  is_active: boolean;
  vehicle_category?: Ref | null;
  items?: InspectionTemplateItem[];
}

export interface Inspection {
  id: number;
  reference: string;
  type: InspectionType;
  status: InspectionStatus;
  odometer: number | null;
  notes: string | null;
  vehicle?: { id: number; registration_number: string; name: string } | null;
  driver?: { id: number; full_name: string } | null;
  trip?: { id: number; reference: string } | null;
  performed_by?: Ref | null;
  reviewed_by?: Ref | null;
  reviewed_at: string | null;
  review_notes: string | null;
  failed_count?: number;
  items?: { id: number; label: string; is_critical: boolean; result: 'PASS' | 'FAIL' | 'NOT_APPLICABLE'; comment: string | null; photos: Attachment[] }[];
  issues?: { id: number; title: string; severity: 'CRITICAL' | 'MINOR'; status: 'OPEN' | 'RESOLVED'; maintenance_request_id: number | null; resolved_at: string | null; resolution_notes: string | null }[];
  created_at: string;
}

export interface Incident {
  id: number;
  reference: string;
  type: 'ACCIDENT' | 'BREAKDOWN' | 'DAMAGE' | 'DELAY' | 'THEFT' | 'OTHER';
  severity: 'LOW' | 'MEDIUM' | 'HIGH' | 'CRITICAL';
  status: 'OPEN' | 'ACKNOWLEDGED' | 'RESOLVED';
  description: string;
  latitude: number | null;
  longitude: number | null;
  occurred_at: string;
  trip?: { id: number; reference: string } | null;
  vehicle?: { id: number; registration_number: string } | null;
  driver?: { id: number; full_name: string } | null;
  reported_by?: Ref | null;
  handled_by?: Ref | null;
  maintenance_request_id: number | null;
  acknowledged_at: string | null;
  resolved_at: string | null;
  resolution_notes: string | null;
  photos?: Attachment[];
  created_at: string;
}

export interface LiveVehicle {
  trip: { id: number; reference: string; status: TripStatus; destination_address: string; expected_arrival_at: string | null };
  vehicle: { id: number; registration_number: string; name: string } | null;
  driver: { id: number; full_name: string; phone: string } | null;
  location: { latitude: number; longitude: number; speed_kmh: number | null; heading: number | null; accuracy_m: number | null; recorded_at: string; is_demo: boolean; is_stale: boolean } | null;
}

export interface TrackingAlert {
  id: number;
  type: 'SPEEDING' | 'SIGNAL_LOSS' | 'UNEXPECTED_STOP' | 'ROUTE_DEVIATION' | 'GEOFENCE_ENTER' | 'GEOFENCE_EXIT';
  severity: string;
  message: string;
  latitude: number | null;
  longitude: number | null;
  occurred_at: string;
  resolved_at: string | null;
  acknowledged_at: string | null;
  acknowledged_by?: Ref | null;
  is_demo: boolean;
  trip?: { id: number; reference: string } | null;
  vehicle?: { id: number; registration_number: string } | null;
}

export interface Geofence {
  id: number;
  name: string;
  latitude: number;
  longitude: number;
  radius_m: number;
  alert_on_enter: boolean;
  alert_on_exit: boolean;
  is_active: boolean;
}

export interface TripTrail {
  /** [lat, lng, speed, recorded_at, is_demo] */
  points: [number, number, number | null, string, boolean][];
  planned_route: [number, number][];
  has_demo_points: boolean;
}

// ------------------------------------------------------------------ Finance
export type FuelStatus = 'PENDING' | 'APPROVED' | 'REJECTED';
export type ExpenseStatus = 'PENDING' | 'APPROVED' | 'REJECTED' | 'PAID' | 'VOIDED';
export type PaymentMethod = 'CASH' | 'COMPANY_CARD' | 'FUEL_CARD' | 'BANK_TRANSFER' | 'PERSONAL' | 'INVOICE';

export const PAYMENT_METHODS: { value: PaymentMethod; label: string }[] = [
  { value: 'FUEL_CARD', label: 'Fuel card' },
  { value: 'COMPANY_CARD', label: 'Company card' },
  { value: 'CASH', label: 'Cash' },
  { value: 'PERSONAL', label: 'Personal (reimbursable)' },
  { value: 'BANK_TRANSFER', label: 'Bank transfer' },
  { value: 'INVOICE', label: 'Invoice' },
];

export interface FuelRecord {
  id: number;
  reference: string;
  status: FuelStatus;
  fuel_type: string;
  quantity_l: number;
  unit_price: number;
  total_cost: number;
  currency: string;
  odometer: number;
  full_tank: boolean;
  station: string | null;
  payment_method: PaymentMethod;
  filled_at: string;
  notes: string | null;
  consumption_l_100km: number | null;
  anomalies: { code: string; label: string }[];
  vehicle?: { id: number; registration_number: string; name: string; fuel_type: string } | null;
  driver?: { id: number; full_name: string } | null;
  trip?: { id: number; reference: string } | null;
  submitted_by?: { id: number; name: string } | null;
  reviewed_by?: { id: number; name: string } | null;
  reviewed_at: string | null;
  review_notes: string | null;
  expense?: { id: number; reference: string; status: ExpenseStatus } | null;
  receipts?: Attachment[];
  created_at: string;
}

export interface ExpenseCategory {
  id: number;
  name: string;
  code: string | null;
  is_active: boolean;
}

export interface Expense {
  id: number;
  reference: string;
  status: ExpenseStatus;
  amount: number;
  currency: string;
  expense_date: string;
  description: string;
  vendor: string | null;
  invoice_number: string | null;
  payment_method: PaymentMethod | null;
  is_system: boolean;
  category?: { id: number; name: string; code: string | null } | null;
  vehicle?: { id: number; registration_number: string } | null;
  driver?: { id: number; full_name: string } | null;
  trip?: { id: number; reference: string } | null;
  fuel_record?: { id: number; reference: string } | null;
  maintenance_record_id: number | null;
  submitted_by?: { id: number; name: string } | null;
  approved_by?: { id: number; name: string } | null;
  approved_at: string | null;
  rejection_reason: string | null;
  paid_by?: { id: number; name: string } | null;
  paid_at: string | null;
  payment_reference: string | null;
  voided_by?: { id: number; name: string } | null;
  voided_at: string | null;
  void_reason: string | null;
  correction_of?: { id: number; reference: string } | null;
  corrected_by?: { id: number; reference: string } | null;
  history?: { id: number; from: string | null; to: string; notes: string | null; user: { id: number; name: string } | null; at: string }[];
  receipts?: Attachment[];
  can?: { update: boolean; approve: boolean; pay: boolean; void: boolean; correct: boolean } | null;
  created_at: string;
}

export interface FuelAnalytics {
  from: string;
  to: string;
  currency: string;
  totals: { fills: number; litres: number; cost: number; avg_unit_price: number | null; pending_review: number; flagged: number };
  by_vehicle: { vehicle: { id: number; registration_number: string; name: string } | null; fills: number; litres: number; cost: number; avg_consumption_l_100km: number | null; cost_per_km: number | null }[];
  per_month: { month: string; litres: number; cost: number }[];
}

export interface ExpenseSummary {
  from: string;
  to: string;
  by_status: Record<string, { count: number; total: number }>;
  by_category: { id: number; name: string; count: number; total: number }[];
  spend: number;
  awaiting_approval: number;
  awaiting_payment: number;
}

// -------------------------------------------------------------- Maintenance
export type MaintenanceStatus = 'REQUESTED' | 'APPROVED' | 'REJECTED' | 'IN_PROGRESS' | 'COMPLETED' | 'CANCELLED';
export type MaintenanceType = 'REGULAR_SERVICE' | 'OIL_CHANGE' | 'TIRE_REPLACEMENT' | 'BRAKE_INSPECTION' | 'ENGINE_REPAIR' | 'EMERGENCY_REPAIR' | 'TECHNICAL_INSPECTION' | 'OTHER';
export type MaintenancePriority = 'LOW' | 'NORMAL' | 'HIGH' | 'URGENT';

export const MAINTENANCE_TYPES: { value: MaintenanceType; label: string }[] = [
  { value: 'REGULAR_SERVICE', label: 'Regular service' },
  { value: 'OIL_CHANGE', label: 'Oil change' },
  { value: 'TIRE_REPLACEMENT', label: 'Tire replacement' },
  { value: 'BRAKE_INSPECTION', label: 'Brake inspection' },
  { value: 'ENGINE_REPAIR', label: 'Engine repair' },
  { value: 'EMERGENCY_REPAIR', label: 'Emergency repair' },
  { value: 'TECHNICAL_INSPECTION', label: 'Technical inspection' },
  { value: 'OTHER', label: 'Other' },
];

export interface MaintenanceRecord {
  id: number;
  maintenance_type: MaintenanceType;
  description: string;
  scheduled_date: string | null;
  performed_on: string;
  odometer: number;
  mechanic: string | null;
  labor_cost: number;
  parts_cost: number;
  total_cost: number;
  currency: string;
  invoice_number: string | null;
  notes: string | null;
  request?: { id: number; reference: string; priority: MaintenancePriority; source: string } | null;
  vehicle?: { id: number; registration_number: string; name: string } | null;
  workshop?: { id: number; name: string } | null;
  recorded_by?: { id: number; name: string } | null;
  parts?: { id: number; name: string; part_number: string | null; quantity: number; unit_cost: number; total_cost: number }[];
  expenses?: { id: number; reference: string; status: ExpenseStatus }[];
  invoices?: Attachment[];
  created_at: string;
}

export interface MaintenanceRequestItem {
  id: number;
  reference: string;
  maintenance_type: MaintenanceType;
  priority: MaintenancePriority;
  source: string;
  description: string;
  status: MaintenanceStatus;
  scheduled_date: string | null;
  assigned_mechanic: string | null;
  rejection_reason: string | null;
  reviewed_at: string | null;
  started_at: string | null;
  completed_at: string | null;
  vehicle?: { id: number; registration_number: string; name: string; status: string; current_mileage: number } | null;
  workshop?: { id: number; name: string } | null;
  requested_by?: { id: number; name: string } | null;
  reviewed_by?: { id: number; name: string } | null;
  schedule_id: number | null;
  issues?: { id: number; title: string; severity: string; status: string; inspection_id: number }[];
  incidents?: { id: number; reference: string; type: string; status: string }[];
  record?: MaintenanceRecord | null;
  created_at: string;
}

export interface MaintenanceScheduleItem {
  id: number;
  vehicle: { id: number; registration_number: string; name: string; current_mileage: number } | null;
  maintenance_type: MaintenanceType;
  source: string;
  interval_km: number | null;
  interval_days: number | null;
  last_performed_km: number | null;
  last_performed_on: string | null;
  next_due_km: number | null;
  next_due_on: string | null;
  is_active: boolean;
  notes: string | null;
  state: 'ok' | 'due_soon' | 'overdue' | 'inactive';
  km_left: number | null;
  days_left: number | null;
}

export interface Workshop {
  id: number;
  name: string;
  is_internal: boolean;
  contact_name: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  notes: string | null;
  is_active: boolean;
  open_requests_count?: number;
}

export interface MaintenanceOverview {
  by_status: Record<string, number>;
  open: number;
  urgent_open: number;
  vehicles_in_maintenance: { id: number; registration_number: string; name: string; request: { id: number; reference: string; started_at: string; maintenance_type: MaintenanceType } | null }[];
  out_of_service: number;
  overdue: number;
  due_soon: number;
  due_list: { schedule_id: number; vehicle: { id: number; registration_number: string; name: string }; maintenance_type: MaintenanceType; state: 'due_soon' | 'overdue'; km_left: number | null; days_left: number | null; next_due_on: string | null; next_due_km: number | null }[];
  cost_this_month: number;
}

export interface MaintenanceCalendarEvent {
  id: string;
  kind: 'request' | 'due';
  request_id?: number;
  schedule_id?: number;
  vehicle_id?: number;
  title: string;
  date: string;
  status: string;
  priority: MaintenancePriority | null;
}

export interface MaintenanceCosts {
  from: string;
  to: string;
  currency: string;
  totals: { jobs: number; labor: number; parts: number; total: number };
  by_vehicle: { vehicle: { id: number; registration_number: string; name: string } | null; jobs: number; total: number }[];
  by_type: { maintenance_type: MaintenanceType; jobs: number; total: number }[];
  per_month: { month: string; total: number; jobs: number }[];
}

// ------------------------------------------------------------------ Reports
export type ReportType = 'fleet' | 'drivers' | 'trips' | 'financial';
export type ReportColumnType = 'text' | 'number' | 'money' | 'percent' | 'date' | 'datetime';

export interface Report {
  type: ReportType;
  title: string;
  from: string;
  to: string;
  currency: string;
  generated_at: string;
  columns: { key: string; label: string; type: ReportColumnType }[];
  rows: Record<string, string | number | null>[];
  summary: { label: string; value: number | null; type: ReportColumnType }[];
  breakdowns?: { by_category: { label: string; value: number }[]; by_month: { label: string; value: number }[] };
  costs_hidden?: boolean;
}

export interface VehicleActivityData {
  trips?: { id: number; reference: string; status: string; driver: string | null; destination: string; planned_departure_at: string | null; distance_km: number | null }[];
  fuel?: { id: number; reference: string; status: string; quantity_l: number; total_cost: number; currency: string; odometer: number; filled_at: string; consumption_l_100km: number | null; flags: number }[];
  fuel_avg_l_100km?: number | null;
  maintenance_open?: { id: number; reference: string; status: string; priority: string; maintenance_type: string; description: string }[];
  maintenance_history?: { id: number; request_id: number | null; maintenance_type: string; performed_on: string; odometer: number; total_cost: number; currency: string }[];
  incidents?: { id: number; reference: string; type: string; severity: string; status: string; occurred_at: string }[];
  costs_12m?: { fuel: number; maintenance: number; other: number };
}

// ------------------------------------------------------------ Customer portal
export interface PortalOrderSummary {
  id: number;
  reference: string;
  status: OrderStatus;
  status_label: string;
  pickup_address: string;
  delivery_address: string;
  package_description: string | null;
  cargo_weight_kg: number;
  quantity: number;
  requested_delivery_date: string | null;
  delivered_at: string | null;
  created_at: string;
}

export interface PortalOrder extends PortalOrderSummary {
  source: 'STAFF' | 'PORTAL';
  delivery_contact_name: string | null;
  delivery_contact_phone: string | null;
  special_instructions: string | null;
  failure_reason: string | null;
  cancellation_reason: string | null;
  can_cancel: boolean;
  items: { description: string; sku: string | null; quantity: number }[];
  timeline: { label: string; at: string | null }[];
  delivery: { scheduled_departure: string | null; estimated_arrival: string | null; driver_first_name: string | null; vehicle: string | null; is_running: boolean } | null;
  live: {
    position: { latitude: number; longitude: number; recorded_at: string | null; is_demo: boolean } | null;
    stops_before: number | null;
    destination: { latitude: number; longitude: number } | null;
  } | null;
  proof: {
    status: 'DELIVERED' | 'FAILED';
    recipient_name: string | null;
    failure_reason: string | null;
    recorded_at: string | null;
    files: { id: number; kind: 'photo' | 'signature'; name: string; is_image: boolean; url: string }[];
  }[];
}

export interface PortalStats {
  open: number;
  awaiting_confirmation: number;
  on_the_way: number;
  delivered_30d: number;
  total: number;
}

export interface PortalAccount {
  customer: { id: number; name: string; company_name: string | null; email: string | null; phone: string | null; billing_address: string | null };
  provider: { name: string | null; email: string | null; phone: string | null; has_logo: boolean };
}

export interface PortalUser {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  job_title: string | null;
  status: UserStatus;
  is_active: boolean;
  last_login_at: string | null;
  created_at: string;
}
