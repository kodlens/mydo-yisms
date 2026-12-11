export interface CashIncentiveProgram {
  id: number;
  code: string;
  title: string;
  description?: string | null;
  funding_year: number;
  amount_per_beneficiary: number;
  allocated_budget: number;
  max_beneficiaries: number;
  selection_start_date?: string | null;
  selection_end_date?: string | null;
  release_start_date?: string | null;
  release_end_date?: string | null;
  status: 'draft' | 'active' | 'completed' | 'cancelled';
  created_at: string;
  total_beneficiaries_count?: number;
  approved_beneficiaries_count?: number;
  released_count?: number;
  released_amount?: number;
  remaining_budget?: number;
  budget_utilization_rate?: number;
}

export interface CashIncentiveProgramSummary {
  allocated_budget: number;
  amount_per_beneficiary: number;
  max_beneficiaries: number;
  total_selected_count: number;
  total_beneficiaries_count?: number;
  pending_review_count: number;
  pending_beneficiaries_count?: number;
  approved_count: number;
  approved_beneficiaries_count?: number;
  rejected_count: number;
  rejected_beneficiaries_count?: number;
  committed_amount: number;
  released_count: number;
  released_amount: number;
  remaining_budget: number;
  remaining_balance?: number;
  pending_disbursement_amount?: number;
  pending_release_count: number;
  scheduled_release_count: number;
  unclaimed_release_count: number;
  cancelled_release_count: number;
  budget_utilization_rate: number;
  release_rate: number;
}

export interface CashIncentiveRelease {
  id: number;
  status: 'pending' | 'scheduled' | 'released' | 'unclaimed' | 'cancelled';
  amount: number;
  scheduled_release_date?: string | null;
  actual_release_date?: string | null;
  acknowledgment_reference?: string | null;
  supporting_document_url?: string | null;
  released_by?: string | null;
  remarks?: string | null;
  cancellation_reason?: string | null;
}

export interface CashIncentiveBeneficiary {
  id: number;
  youth_profile_id: number;
  status: 'pending' | 'approved' | 'rejected';
  selected_at?: string | null;
  selected_by?: string | null;
  reviewed_at?: string | null;
  reviewed_by?: string | null;
  rejection_reason?: string | null;
  remarks?: string | null;

  reference_code?: string | null;
  student_id?: string | null;
  full_name: string;
  sex?: string | null;
  civil_status?: string | null;
  mobile_number?: string | null;
  email?: string | null;
  monthly_family_income?: number | null;
  barangay: string;
  school_name: string;
  program: string;
  educational_status?: string | null;

  release?: CashIncentiveRelease | null;
}

export interface AvailableYouth {
  id: number;
  reference_code?: string | null;
  student_id?: string | null;
  full_name: string;
  email?: string | null;
  mobile_number?: string | null;
  sex?: string | null;
  birth_date?: string | null;
  civil_status?: string | null;
  monthly_family_income?: number | null;
  barangay: string;
  brgy_code?: string | null;
  school_name: string;
  program: string;
  year_level?: number | null;
  is_graduated: boolean;
  educational_status: string;
  /** Events this youth has a recorded attendance for (always ≥ 1 in the selection pool). */
  events_attended_count: number;
  /** Events this youth has an approved sign-up for. */
  events_joined_count: number;
}

/**
 * One row of the program page's student list: a youth who attended at least one
 * event, with their beneficiary record for this program when they have one.
 */
export interface ProgramStudentRow {
  youth_profile_id: number;
  reference_code?: string | null;
  student_id?: string | null;
  full_name: string;
  barangay: string;
  school_name: string;
  program: string;
  educational_status: string;
  events_attended_count: number;
  events_joined_count: number;
  beneficiary: CashIncentiveBeneficiary | null;
  /** Set when this youth was already paid by another program; they cannot receive again. */
  received_other_program: {
    program_id: number;
    program_title: string | null;
    released_at: string | null;
  } | null;
}

export interface ProgramStudentsResponse {
  data: ProgramStudentRow[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

/** One row of a youth's event participation, used to validate a candidate. */
export interface YouthEventParticipation {
  id: number;
  title: string;
  category?: string | null;
  venue_name: string;
  starts_at?: string | null;
  ends_at?: string | null;
  event_status: string;
  registration_status?: string | null;
  result: 'attended' | 'missed' | 'upcoming' | 'not_confirmed' | 'event_cancelled';
  attended_at?: string | null;
  method?: 'qr' | 'manual' | 'self_qr' | string | null;
  distance_from_venue?: number | null;
}

export interface YouthEventAttendanceResponse {
  success: boolean;
  youth: { id: number; full_name: string; reference_code?: string | null };
  summary: { total: number; attended: number; missed: number; upcoming: number };
  events: YouthEventParticipation[];
}
