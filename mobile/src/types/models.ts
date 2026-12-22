export type ActiveRole = 'buyer' | 'owner';

export interface BuyerProfile {
  id: number;
  user_id: number;
  default_address?: string | null;
  city?: string | null;
  state?: string | null;
  country?: string | null;
  postal_code?: string | null;
  saved_addresses_json?: Array<{
    label: string;
    address: string;
    city: string;
    postal_code: string;
  }> | null;
}

export interface OwnerProfile {
  id: number;
  user_id: number;
  business_name?: string | null;
  address?: string | null;
  address_line?: string | null;
  city?: string | null;
  state?: string | null;
  country?: string | null;
  postal_code?: string | null;
  kyc_status: 'not_submitted' | 'pending' | 'approved' | 'rejected';
  onboarding_fee_paid: boolean;
  can_list_products: boolean;
  bank_account_name?: string | null;
  bank_ifsc?: string | null;
  upi_id?: string | null;
}

export interface User {
  id: number;
  name: string;
  email: string;
  mobile: string;
  avatar_path?: string | null;
  status: string;
  active_role: ActiveRole;
  roles: string[];
  email_verified_at?: string | null;
  can_list_products: boolean;
  buyer_profile?: BuyerProfile | null;
  owner_profile?: OwnerProfile | null;
}

export interface Subcategory {
  id: number;
  category_id: number;
  name: string;
  slug: string;
}

export interface Category {
  id: number;
  name: string;
  slug: string;
  description?: string | null;
  products_count?: number;
  subcategories?: Subcategory[];
}

export interface ProductImage {
  id: number;
  product_id: number;
  file_path: string;
  is_primary: boolean;
}

export interface Product {
  id: number;
  owner_id: number;
  category_id: number;
  subcategory_id?: number | null;
  title: string;
  slug: string;
  description: string;
  specifications_json?: Record<string, string> | null;
  price_per_day: number | string;
  price_per_hour?: number | string | null;
  security_deposit: number | string;
  late_fee_per_day: number | string;
  quantity: number;
  min_rental_hours: number;
  max_rental_days: number;
  location_address: string;
  city: string;
  state?: string | null;
  pickup_instructions?: string | null;
  return_instructions?: string | null;
  status: string;
  avg_rating?: number | string;
  total_reviews?: number;
  category?: Category;
  subcategory?: Subcategory | null;
  images?: ProductImage[];
  owner?: {
    id: number;
    name: string;
    city?: string | null;
    owner_profile?: {
      business_name?: string | null;
      kyc_status?: string;
    };
  };
  reviews?: Array<{
    id: number;
    rating: number;
    comment?: string | null;
    created_at: string;
    buyer?: { id: number; name: string };
  }>;
}

export interface QuoteBreakdown {
  billing_unit: 'hour' | 'day';
  billed_units: number;
  unit_price_snapshot: number;
  rental_amount: number;
  security_deposit_amount: number;
  commission_rate_snapshot: number;
  commission_amount: number;
  owner_earning_amount: number;
  late_fee_rate_snapshot: number;
  total_payable: number;
}

export interface LateCharge {
  id: number;
  booking_id: number;
  overdue_days: number;
  calculated_amount: number | string;
  status: 'pending' | 'paid' | 'waived';
}

export interface BookingReview {
  id: number;
  booking_id: number;
  rating: number;
  comment?: string | null;
  created_at: string;
}

export interface Booking {
  id: number;
  booking_reference: string;
  product_id: number;
  buyer_id: number;
  owner_id: number;
  quantity: number;
  start_at: string;
  end_at: string;
  billing_unit: string;
  billed_units: number;
  rental_amount: number | string;
  security_deposit_amount: number | string;
  late_fee_charge_total?: number | string;
  damage_charge_total?: number | string;
  total_payable: number | string;
  status: string;
  cancellation_reason?: string | null;
  product?: Product;
  buyer?: { id: number; name: string; email?: string; mobile?: string };
  owner?: { id: number; name: string; email?: string; mobile?: string };
  late_return_charges?: LateCharge[];
  review?: BookingReview | null;
  status_histories?: Array<{
    id: number;
    from_status?: string | null;
    to_status: string;
    note?: string | null;
    created_at: string;
  }>;
}

export interface OwnerWallet {
  id: number;
  owner_id: number;
  total_earned: number | string;
  total_commission_deducted?: number | string;
  pending_balance: number | string;
  available_balance: number | string;
  withdrawn_balance: number | string;
}

export interface OwnerWalletTransaction {
  id: number;
  type: string;
  direction?: 'credit' | 'debit';
  amount: number | string;
  balance_after?: number | string;
  description: string;
  created_at: string;
}

export interface OwnerPayout {
  id: number;
  payout_reference: string;
  amount: number | string;
  payout_mode?: 'razorpayx' | 'manual';
  razorpay_payout_id?: string | null;
  status: 'requested' | 'pending' | 'approved' | 'processing' | 'processed' | 'rejected' | 'failed';
  gateway_payout_id?: string | null;
  rejection_reason?: string | null;
  failure_reason?: string | null;
  admin_note?: string | null;
  created_at: string;
}

export interface OwnerPayoutConfig {
  min_payout_amount: number;
  auto_payout_enabled: boolean;
  razorpayx_enabled: boolean;
  has_bank_or_upi: boolean;
  destination_summary?: string | null;
}

export interface OwnerVerification {
  id: number;
  document_type: string;
  document_number_masked: string;
  status: 'pending' | 'approved' | 'rejected';
  rejection_reason?: string | null;
  created_at: string;
}

export interface NotificationItem {
  id: string;
  data: {
    title?: string;
    message?: string;
    booking_reference?: string;
  };
  read_at?: string | null;
  created_at: string;
}
