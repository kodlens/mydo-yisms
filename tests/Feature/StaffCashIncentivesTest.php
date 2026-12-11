<?php

use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\CashIncentiveBeneficiary;
use App\Models\CashIncentiveProgram;
use App\Models\CashIncentiveRelease;
use App\Models\CashIncentiveStatusHistory;
use App\Models\User;
use App\Models\YouthProfile;
use Illuminate\Support\Str;

function makeStaffUser(array $overrides = []): User
{
    return User::create(array_merge([
        'username' => 'staff_' . Str::random(6),
        'fname' => 'Staff',
        'lname' => 'Officer',
        'email' => 'staff_' . Str::random(6) . '@example.gov.ph',
        'password' => bcrypt('password'),
        'role' => 'staff',
    ], $overrides));
}

function makeYouthProfile(array $overrides = []): YouthProfile
{
    $youth = YouthProfile::create(array_merge([
        'fname' => 'Juan',
        'lname' => 'Dela Cruz ' . Str::random(4),
        'email' => 'youth_' . Str::random(6) . '@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
        'school_name' => 'State University',
        'program' => 'BS Information Technology',
        'year' => 3,
        'is_graduated' => false,
    ], $overrides));

    // Programs only accept youth who attended at least one event.
    giveYouthEventAttendance($youth);

    return $youth;
}

test('guests and youth cannot access staff cash incentive endpoints', function () {
    $program = CashIncentiveProgram::create([
        'code' => 'CIP-TEST-001',
        'title' => 'Test Program',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 3000,
        'allocated_budget' => 300000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);

    // Guest blocked
    $this->get('/staff/cash-incentives')->assertRedirect();
    $this->get("/staff/cash-incentives/{$program->id}")->assertRedirect();

    // Youth blocked
    $youth = makeYouthProfile();
    $this->actingAs($youth, 'youth')
        ->get('/staff/cash-incentives')
        ->assertRedirect();
});

test('staff can create a cash incentive program with budget validation', function () {
    $staff = makeStaffUser();

    // Valid creation
    $response = $this->actingAs($staff, 'web')->post('/staff/cash-incentives', [
        'title' => 'Tertiary Financial Assistance 2026',
        'code' => 'CIP-2026-TFA',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 5000,
        'allocated_budget' => 500000,
        'max_beneficiaries' => 100,
        'status' => 'active',
        'description' => 'Test guidelines',
    ]);

    $response->assertSessionHasNoErrors();
    $this->assertDatabaseHas('cash_incentive_programs', [
        'code' => 'CIP-2026-TFA',
        'title' => 'Tertiary Financial Assistance 2026',
        'amount_per_beneficiary' => 5000,
    ]);

    // Invalid budget creation: max_beneficiaries * amount > budget
    $badResponse = $this->actingAs($staff, 'web')->post('/staff/cash-incentives', [
        'title' => 'Underfunded Program',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 5000,
        'allocated_budget' => 10000, // only covers 2 beneficiaries
        'max_beneficiaries' => 50,    // requires 250,000
        'status' => 'draft',
    ]);

    $badResponse->assertSessionHasErrors('allocated_budget');
});

test('staff can query eligible youth pool and select a beneficiary with historical snapshot', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile([
        'fname' => 'Maria',
        'lname' => 'Clara',
        'school_name' => 'Polytechnic College',
        'program' => 'BS Accountancy',
        'year' => 2,
    ]);

    $program = CashIncentiveProgram::create([
        'code' => 'CIP-2026-002',
        'title' => 'Academic Grant',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 4000,
        'allocated_budget' => 400000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);

    // Query youth pool
    $this->actingAs($staff, 'web')
        ->getJson("/staff/cash-incentives/{$program->id}/eligible-youth?search=Maria")
        ->assertOk()
        ->assertJsonFragment(['full_name' => 'Maria Clara']);

    // Select youth into program
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", [
            'youth_profile_id' => $youth->id,
            'remarks' => 'Pre-selected for high scholastic rating',
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('cash_incentive_beneficiaries', [
        'program_id' => $program->id,
        'youth_profile_id' => $youth->id,
        'status' => 'approved',
        'historical_school_name' => 'Polytechnic College',
        'historical_program' => 'BS Accountancy',
    ]);

    // Youth should now be excluded from eligible pool
    $this->actingAs($staff, 'web')
        ->getJson("/staff/cash-incentives/{$program->id}/eligible-youth?search=Maria")
        ->assertOk()
        ->assertJsonMissing(['id' => $youth->id]);
});

test('staff can batch select multiple youth beneficiaries at once', function () {
    $staff = makeStaffUser();
    $youth1 = makeYouthProfile();
    $youth2 = makeYouthProfile();

    $program = CashIncentiveProgram::create([
        'code' => 'CIP-2026-BATCH',
        'title' => 'Batch Selection Program',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 3000,
        'allocated_budget' => 300000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", [
            'youth_profile_ids' => [$youth1->id, $youth2->id],
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('cash_incentive_beneficiaries', [
        'program_id' => $program->id,
        'youth_profile_id' => $youth1->id,
    ]);

    $this->assertDatabaseHas('cash_incentive_beneficiaries', [
        'program_id' => $program->id,
        'youth_profile_id' => $youth2->id,
    ]);
});

test('duplicate selection in the same program is strictly prevented', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile();

    $program = CashIncentiveProgram::create([
        'code' => 'CIP-2026-003',
        'title' => 'Special Grant',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 3000,
        'allocated_budget' => 300000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);

    // First selection
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", [
            'youth_profile_id' => $youth->id,
        ])
        ->assertSessionHasNoErrors();

    // Second selection of the same youth in the same program
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", [
            'youth_profile_id' => $youth->id,
        ])
        ->assertSessionHasErrors('youth_profile_id');
});

test('cannot select beneficiaries beyond max_beneficiaries limit', function () {
    $staff = makeStaffUser();
    $youth1 = makeYouthProfile();
    $youth2 = makeYouthProfile();

    $program = CashIncentiveProgram::create([
        'code' => 'CIP-2026-004',
        'title' => 'Small Quota Program',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 2000,
        'allocated_budget' => 2000,
        'max_beneficiaries' => 1, // Only 1 allowed
        'status' => 'active',
    ]);

    // Select first (allowed)
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", [
            'youth_profile_id' => $youth1->id,
        ])
        ->assertSessionHasNoErrors();

    // Select second (blocked by max beneficiaries)
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", [
            'youth_profile_id' => $youth2->id,
        ])
        ->assertSessionHasErrors('youth_profile_id');
});

test('staff can individually approve or reject selected beneficiaries with audit history', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile();

    $program = CashIncentiveProgram::create([
        'code' => 'CIP-2026-005',
        'title' => 'Review Program',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 3000,
        'allocated_budget' => 300000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);

    $beneficiary = CashIncentiveBeneficiary::create([
        'program_id' => $program->id,
        'youth_profile_id' => $youth->id,
        'status' => 'pending',
        'selected_by_user_id' => $staff->id,
        'selected_at' => now(),
    ]);

    // Rejection requires reason
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/{$beneficiary->id}/review", [
            'status' => 'rejected',
            'rejection_reason' => '',
        ])
        ->assertSessionHasErrors('rejection_reason');

    // Valid rejection
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/{$beneficiary->id}/review", [
            'status' => 'rejected',
            'rejection_reason' => 'Family income exceeds ceiling',
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('cash_incentive_beneficiaries', [
        'id' => $beneficiary->id,
        'status' => 'rejected',
        'rejection_reason' => 'Family income exceeds ceiling',
    ]);

    // Approve beneficiary
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/{$beneficiary->id}/review", [
            'status' => 'approved',
            'remarks' => 'Reconsidered after income appeals hearing',
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('cash_incentive_beneficiaries', [
        'id' => $beneficiary->id,
        'status' => 'approved',
    ]);

    // Pending release record is automatically initialized with fixed amount
    $this->assertDatabaseHas('cash_incentive_releases', [
        'program_id' => $program->id,
        'beneficiary_id' => $beneficiary->id,
        'amount' => 3000,
        'status' => 'pending',
    ]);

    // Audit status history created
    $this->assertDatabaseHas('cash_incentive_status_histories', [
        'program_id' => $program->id,
        'beneficiary_id' => $beneficiary->id,
        'to_status' => 'approved',
        'action_type' => 'approved',
    ]);
});

test('cash release disburses funds directly and prevents duplicate payouts', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile();

    $program = CashIncentiveProgram::create([
        'code' => 'CIP-2026-006',
        'title' => 'Disbursement Program',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 4500,
        'allocated_budget' => 450000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);

    $beneficiary = CashIncentiveBeneficiary::create([
        'program_id' => $program->id,
        'youth_profile_id' => $youth->id,
        'status' => 'approved',
        'selected_by_user_id' => $staff->id,
        'selected_at' => now(),
    ]);

    // Record valid release directly (no document upload required)
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/releases/{$beneficiary->id}/record", [
            'acknowledgment_reference' => 'PR-2026-001',
            'remarks' => 'Claimed in person',
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('cash_incentive_releases', [
        'program_id' => $program->id,
        'beneficiary_id' => $beneficiary->id,
        'status' => 'released',
        'amount' => 4500,
        'acknowledgment_reference' => 'PR-2026-001',
    ]);

    // Duplicate release attempt -> blocked
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/releases/{$beneficiary->id}/record", [
            'acknowledgment_reference' => 'PR-2026-002',
        ])
        ->assertSessionHasErrors('release');

    // Undo / revert release back to pending
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/releases/{$beneficiary->id}/revert", [
            'reason' => 'Released to wrong line by mistake',
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('cash_incentive_releases', [
        'program_id' => $program->id,
        'beneficiary_id' => $beneficiary->id,
        'status' => 'pending',
    ]);
});

test('staff can batch release cash to multiple selected students', function () {
    $staff = makeStaffUser();
    $youth1 = makeYouthProfile();
    $youth2 = makeYouthProfile();

    $program = CashIncentiveProgram::create([
        'code' => 'CIP-2026-BATCH-REL',
        'title' => 'Batch Release Program',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 3000,
        'allocated_budget' => 300000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);

    $b1 = CashIncentiveBeneficiary::create([
        'program_id' => $program->id,
        'youth_profile_id' => $youth1->id,
        'status' => 'approved',
    ]);

    $b2 = CashIncentiveBeneficiary::create([
        'program_id' => $program->id,
        'youth_profile_id' => $youth2->id,
        'status' => 'approved',
    ]);

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/releases/batch", [
            'beneficiary_ids' => [$b1->id, $b2->id],
            'acknowledgment_reference' => 'BATCH-PR-01',
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('cash_incentive_releases', [
        'beneficiary_id' => $b1->id,
        'status' => 'released',
    ]);

    $this->assertDatabaseHas('cash_incentive_releases', [
        'beneficiary_id' => $b2->id,
        'status' => 'released',
    ]);
});

test('reports summary returns accurate metrics and export CSV works', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile(['school_name' => 'State University', 'year' => 3]);

    $program = CashIncentiveProgram::create([
        'code' => 'CIP-2026-007',
        'title' => 'Report Analytics Program',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 5000,
        'allocated_budget' => 500000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);

    $beneficiary = CashIncentiveBeneficiary::create([
        'program_id' => $program->id,
        'youth_profile_id' => $youth->id,
        'status' => 'approved',
        'historical_brgy_name' => 'Barangay Poblacion',
        'historical_educational_status' => 'College (3rd Year)',
        'selected_by_user_id' => $staff->id,
        'selected_at' => now(),
    ]);

    CashIncentiveRelease::create([
        'program_id' => $program->id,
        'beneficiary_id' => $beneficiary->id,
        'amount' => 5000,
        'status' => 'released',
        'actual_release_date' => now(),
        'acknowledgment_reference' => 'PAYROLL-888',
        'released_by_user_id' => $staff->id,
    ]);

    // Reports JSON summary
    $res = $this->actingAs($staff, 'web')
        ->getJson("/staff/cash-incentives/{$program->id}/reports/summary")
        ->assertOk();

    $res->assertJsonPath('summary.approved_count', 1);
    $res->assertJsonPath('summary.released_count', 1);
    $res->assertJsonPath('summary.actual_released_amount', 5000);

    // Export CSV endpoint
    $csvRes = $this->actingAs($staff, 'web')
        ->get("/staff/cash-incentives/{$program->id}/reports/export-csv")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($csvRes->streamedContent())->toContain('PAYROLL-888');
});

// --- Event attendance requirement & validation ------------------------------

function makeEventProgram(): CashIncentiveProgram
{
    return CashIncentiveProgram::create([
        'code' => 'CIP-EVT-' . Str::upper(Str::random(5)),
        'title' => 'Event Participation Grant',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 2000,
        'allocated_budget' => 200000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);
}

test('eligible youth pool only lists youth who attended at least one event', function () {
    $staff = makeStaffUser();
    $program = makeEventProgram();

    $attendee = makeYouthProfile(['fname' => 'Attendee', 'lname' => 'Uno']);
    $nonAttendee = YouthProfile::create([
        'fname' => 'Absent',
        'lname' => 'Dos',
        'email' => 'absent_' . Str::random(6) . '@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $response = $this->actingAs($staff, 'web')
        ->getJson("/staff/cash-incentives/{$program->id}/eligible-youth?per_page=100")
        ->assertOk();

    $ids = collect($response->json('data'))->pluck('id');
    expect($ids)->toContain($attendee->id)->not->toContain($nonAttendee->id);

    $row = collect($response->json('data'))->firstWhere('id', $attendee->id);
    expect($row['events_attended_count'])->toBe(1);
});

test('youth who never attended an event cannot be selected into a program', function () {
    $staff = makeStaffUser();
    $program = makeEventProgram();
    $nonAttendee = YouthProfile::create([
        'fname' => 'Absent',
        'lname' => 'Tres',
        'email' => 'absent_' . Str::random(6) . '@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", ['youth_profile_id' => $nonAttendee->id])
        ->assertSessionHasErrors('youth_profile_id');

    $this->assertDatabaseMissing('cash_incentive_beneficiaries', [
        'program_id' => $program->id,
        'youth_profile_id' => $nonAttendee->id,
    ]);
});

test('staff can validate a youth event attendance history', function () {
    $staff = makeStaffUser();
    $program = makeEventProgram();
    $youth = makeYouthProfile(); // attended one past event

    // A second past event the youth signed up for but missed
    $category = \App\Models\ActivityCategory::firstOrCreate(['slug' => 'attendance-fixture'], ['name' => 'Attendance Fixture', 'slug' => 'attendance-fixture', 'is_active' => true]);
    $missed = \App\Models\Activity::create([
        'activity_category_id' => $category->id,
        'title' => 'Missed Seminar',
        'slug' => 'missed-seminar-' . Str::lower(Str::random(6)),
        'description' => 'Fixture.',
        'venue_name' => 'Gym',
        'starts_at' => now()->subDays(3),
        'ends_at' => now()->subDays(3)->addHours(2),
        'requires_registration' => true,
        'requires_approval' => false,
        'status' => 'published',
        'published_at' => now()->subDays(9),
    ]);
    \App\Models\ActivityRegistration::create([
        'activity_id' => $missed->id,
        'youth_profile_id' => $youth->id,
        'status' => 'approved',
        'registered_at' => now()->subDays(5),
    ]);

    $response = $this->actingAs($staff, 'web')
        ->getJson("/staff/cash-incentives/{$program->id}/youth/{$youth->id}/event-attendance")
        ->assertOk()
        ->assertJsonPath('summary.total', 2)
        ->assertJsonPath('summary.attended', 1)
        ->assertJsonPath('summary.missed', 1);

    $missedRow = collect($response->json('events'))->firstWhere('id', $missed->id);
    expect($missedRow['result'])->toBe('missed')
        ->and($missedRow['registration_status'])->toBe('approved');
});

test('program student list shows youth who attended an event with their program status', function () {
    $staff = makeStaffUser();
    $program = makeEventProgram();

    $inProgram = makeYouthProfile(['fname' => 'Inside', 'lname' => 'Programa']);
    $notInProgram = makeYouthProfile(['fname' => 'Outside', 'lname' => 'Programa']);
    $neverAttended = YouthProfile::create([
        'fname' => 'Never',
        'lname' => 'Programa',
        'email' => 'never_' . Str::random(6) . '@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", ['youth_profile_id' => $inProgram->id])
        ->assertSessionHasNoErrors();

    $rows = collect($this->actingAs($staff, 'web')
        ->getJson("/staff/cash-incentives/{$program->id}/students?search=Programa")
        ->assertOk()
        ->json('data'))->keyBy('youth_profile_id');

    expect($rows->keys()->all())->toContain($inProgram->id, $notInProgram->id)->not->toContain($neverAttended->id)
        ->and($rows[$inProgram->id]['beneficiary'])->not->toBeNull()
        ->and($rows[$notInProgram->id]['beneficiary'])->toBeNull()
        ->and($rows[$notInProgram->id]['events_attended_count'])->toBe(1);

    // Membership filter
    $notInIds = collect($this->actingAs($staff, 'web')
        ->getJson("/staff/cash-incentives/{$program->id}/students?search=Programa&membership=not_in_program")
        ->json('data'))->pluck('youth_profile_id');
    expect($notInIds->all())->toBe([$notInProgram->id]);
});

test('releasing cash to a validated youth adds them to the program and releases in one step', function () {
    $staff = makeStaffUser();
    $program = makeEventProgram();
    $youth = makeYouthProfile();

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/youth/{$youth->id}/release", [
            'acknowledgment_reference' => 'PR-EVT-001',
        ])
        ->assertSessionHasNoErrors();

    $beneficiary = CashIncentiveBeneficiary::where('program_id', $program->id)
        ->where('youth_profile_id', $youth->id)
        ->first();
    expect($beneficiary)->not->toBeNull();

    $this->assertDatabaseHas('cash_incentive_releases', [
        'program_id' => $program->id,
        'beneficiary_id' => $beneficiary->id,
        'status' => 'released',
        'amount' => 2000,
    ]);

    // A second release to the same youth is refused, and no duplicate beneficiary is created.
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/youth/{$youth->id}/release", [])
        ->assertSessionHasErrors('release');

    expect(CashIncentiveBeneficiary::where('program_id', $program->id)->where('youth_profile_id', $youth->id)->count())->toBe(1);
});

test('releasing cash to a youth with no event attendance is refused and nothing is saved', function () {
    $staff = makeStaffUser();
    $program = makeEventProgram();
    $nonAttendee = YouthProfile::create([
        'fname' => 'Absent',
        'lname' => 'Cuatro',
        'email' => 'absent_' . Str::random(6) . '@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/youth/{$nonAttendee->id}/release", [])
        ->assertSessionHasErrors('youth_profile_id');

    $this->assertDatabaseMissing('cash_incentive_beneficiaries', [
        'program_id' => $program->id,
        'youth_profile_id' => $nonAttendee->id,
    ]);
});

// --- One cash incentive per youth across programs ----------------------------

function paidInProgram(User $staff, YouthProfile $youth): CashIncentiveProgram
{
    $paidProgram = makeEventProgram();
    test()->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$paidProgram->id}/youth/{$youth->id}/release", [])
        ->assertSessionHasNoErrors();

    return $paidProgram;
}

test('a youth already paid by another program cannot be added or paid in a new program', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile();
    $paidProgram = paidInProgram($staff, $youth);
    $program = makeEventProgram();

    // Add to program: refused, naming the program that already paid them
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/beneficiaries/select", ['youth_profile_id' => $youth->id])
        ->assertSessionHasErrors('youth_profile_id');

    expect(session('errors')->first('youth_profile_id'))
        ->toContain("already received a cash incentive from \"{$paidProgram->title}\"");

    // Add-and-release from the Validate window: refused, nothing saved
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/youth/{$youth->id}/release", [])
        ->assertSessionHasErrors('youth_profile_id');

    $this->assertDatabaseMissing('cash_incentive_beneficiaries', [
        'program_id' => $program->id,
        'youth_profile_id' => $youth->id,
    ]);
});

test('a youth listed in two programs can only be paid by one of them', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile();
    $first = makeEventProgram();
    $second = makeEventProgram();

    // Listed in both programs before any payment
    foreach ([$first, $second] as $p) {
        $this->actingAs($staff, 'web')
            ->post("/staff/cash-incentives/{$p->id}/beneficiaries/select", ['youth_profile_id' => $youth->id])
            ->assertSessionHasNoErrors();
    }
    $inSecond = CashIncentiveBeneficiary::where('program_id', $second->id)->where('youth_profile_id', $youth->id)->first();

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$first->id}/youth/{$youth->id}/release", [])
        ->assertSessionHasNoErrors();

    // Single release in the second program: refused
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$second->id}/releases/{$inSecond->id}/record", [])
        ->assertSessionHasErrors('release');

    // Batch release in the second program: skipped
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$second->id}/releases/batch", ['beneficiary_ids' => [$inSecond->id]]);

    $this->assertDatabaseMissing('cash_incentive_releases', [
        'program_id' => $second->id,
        'beneficiary_id' => $inSecond->id,
        'status' => 'released',
    ]);

    // Once the first payment is undone, the second program may pay them
    $inFirst = CashIncentiveBeneficiary::where('program_id', $first->id)->where('youth_profile_id', $youth->id)->first();
    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$first->id}/releases/{$inFirst->id}/revert", ['reason' => 'Paid from the wrong program'])
        ->assertSessionHasNoErrors();

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$second->id}/releases/{$inSecond->id}/record", [])
        ->assertSessionHasNoErrors();
});

test('student list flags youth paid by another program and the eligible pool leaves them out', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile();
    $paidProgram = paidInProgram($staff, $youth);
    $program = makeEventProgram();

    $row = collect(
        $this->actingAs($staff, 'web')
            ->getJson("/staff/cash-incentives/{$program->id}/students?per_page=50&search={$youth->reference_code}")
            ->assertOk()
            ->json('data')
    )->firstWhere('youth_profile_id', $youth->id);

    expect($row)->not->toBeNull()
        ->and($row['received_other_program']['program_id'])->toBe($paidProgram->id)
        ->and($row['received_other_program']['program_title'])->toBe($paidProgram->title);

    $poolIds = collect(
        $this->actingAs($staff, 'web')
            ->getJson("/staff/cash-incentives/{$program->id}/eligible-youth?per_page=100")
            ->json('data')
    )->pluck('id');

    expect($poolIds)->not->toContain($youth->id);
});

// --- Printable list of cash incentive recipients -----------------------------

test('staff can print the list of youth who received a cash incentive, filtered by program and date', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile(['fname' => 'Recipient', 'lname' => 'Zeta']);
    $other = makeYouthProfile(['fname' => 'Recipient', 'lname' => 'Alpha']);

    $program = paidInProgram($staff, $youth);
    $otherProgram = paidInProgram($staff, $other);

    // Released three days ago, so the date filter can leave it out
    CashIncentiveRelease::where('program_id', $otherProgram->id)->update(['actual_release_date' => now()->subDays(3)]);

    $this->actingAs($staff, 'web')
        ->get('/staff/reports/cash-incentive-recipients?program_id=' . $program->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('staff/reports/staff-cash-incentive-recipients-print-page')
            ->has('records', 1)
            ->where('records.0.full_name', 'Zeta, Recipient')
            ->where('records.0.program_title', $program->title)
            ->where('records.0.amount', 2000)
            ->where('totalAmount', 2000)
            ->whereNot('records.0.released_at', null));

    $today = now('Asia/Manila')->toDateString();
    $this->actingAs($staff, 'web')
        ->get("/staff/reports/cash-incentive-recipients?from={$today}&to={$today}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('records', fn ($records) => collect($records)->pluck('full_name')->contains('Zeta, Recipient')
                && ! collect($records)->pluck('full_name')->contains('Alpha, Recipient')));
});

test('reverted cash releases are not on the printed recipients list', function () {
    $staff = makeStaffUser();
    $youth = makeYouthProfile();
    $program = paidInProgram($staff, $youth);
    $beneficiary = CashIncentiveBeneficiary::where('program_id', $program->id)->first();

    $this->actingAs($staff, 'web')
        ->post("/staff/cash-incentives/{$program->id}/releases/{$beneficiary->id}/revert", ['reason' => 'Wrong student'])
        ->assertSessionHasNoErrors();

    $this->actingAs($staff, 'web')
        ->get('/staff/reports/cash-incentive-recipients?program_id=' . $program->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('records', 0)->where('totalAmount', 0));
});
