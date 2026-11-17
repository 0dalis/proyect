export interface EmployeeRequest {
  id: number;
  employee_id: number;
  type: 'justification' | 'late_arrival' | 'early_departure' | 'vacation' | 'leave' | 'leave_unpaid' | 'home_office';
  starts_on: string;
  ends_on: string | null;
  expected_time: string | null;
  reason: string;
  status: 'pending' | 'approved' | 'rejected';
  review_notes: string | null;
  created_at: string;
  can_review: boolean;
  /** Foto o PDF que adjuntó el empleado (receta, comprobante). */
  attachment_url?: string | null;
  employee?: { id: number; first_name: string; last_name: string };
}
