<?php

/*
 * The admin console offers every staff module. These tests cover the modules and
 * features that were added to admin to match the staff console.
 */

use App\Events\ScholarshipApplicationStatusEvent;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\Barangay;
use App\Models\CashIncentiveBeneficiary;
use App\Models\CashIncentiveProgram;
use App\Models\CashIncentiveRelease;
use App\Models\ScholarshipApplication;
use App\Models\ScholarshipType;
use App\Models\User;
use App\Models\YouthProfile;
use App\Notifications\NewScholarshipApplicationNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

function parityYouth(array $attributes = []): YouthProfile
{
    return YouthProfile::create(array_merge([
        'email' => 'parity_' . Str::random(8) . '@example.test',
        'lname' => 'Parity',
        'fname' => 'Youth',
        'student_id' => 'STU-' . strtoupper(Str::random(5)),
        'password' => bcrypt('password'),
        'role' => 'youth',
        'status' => 'approved',
        'is_active' => true,
    ], $attributes));
}

function parityActivity(array $attributes = []): Activity
{
    $categoryId = ActivityCategory::firstOrCreate(
        ['slug' => 'civic-leadership'],
        ['name' => 'Civic Leadership', 'slug' => 'civic-leadership', 'is_active' => true]
    )->id;
    $suffix = Str::lower(Str::random(6));

    return Activity::create(array_merge([
        'activity_category_id' => $categoryId,
        'title' => "Parity Assembly {$suffix}",
        'slug' => "parity-assembly-{$suffix}",
        'description' => 'Assembly used by the admin parity tests.',
        'venue_name' => 'Dumingag Municipal Hall',
        'starts_at' => now()->addDays(2),
        'ends_at' => now()->addDays(2)->addHours(4),
        'requires_registration' => true,
        'requires_approval' => false,
        'status' => 'published',
        'published_at' => now()->subDay(),
    ], $attributes));
}

function parityProgram(): CashIncentiveProgram
{
    return CashIncentiveProgram::create([
        'code' => 'CIP-ADM-' . Str::upper(Str::random(5)),
        'title' => 'Admin Parity Grant',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 1500,
        'allocated_budget' => 150000,
        'max_beneficiaries' => 100,
        'status' => 'active',
    ]);
}

test('staff cannot open the admin copies of the staff modules', function () {
    $this->actingAs(makeUser('staff'), 'web');

    $this->get('/admin/sk-officials')->assertRedirect('/staff/dashboard');
    $this->get('/admin/reports')->assertRedirect('/staff/dashboard');
    $this->get('/admin/reports/cash-incentive-recipients')->assertRedirect('/staff/dashboard');
    $this->postJson('/admin/sk-officials', [])->assertStatus(302);
});

test('admin can manage SK officials', function () {
    $this->actingAs(makeUser('admin'), 'web');
    $brgy = Barangay::first();
    $username = 'sk_' . Str::lower(Str::random(6));

    $this->get('/admin/sk-officials')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/sk-officials/admin-sk-officials-page'));

    $this->postJson('/admin/sk-officials', [
        'username' => $username,
        'email' => "{$username}@example.test",
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'lname' => 'Mendoza',
        'fname' => 'Katrina',
        'sk_position' => 'SK Chairperson',
        'provCode' => $brgy->provCode,
        'citymunCode' => $brgy->citymunCode,
        'brgyCode' => $brgy->brgyCode,
    ])->assertOk()->assertJsonPath('success', true);

    $sk = User::where('username', $username)->firstOrFail();
    expect($sk->role)->toBe('sk');

    $ids = collect($this->getJson('/admin/get-sk-officials?search=' . $username)->assertOk()->json('data'))->pluck('id');
    expect($ids)->toContain($sk->id);

    $this->deleteJson("/admin/sk-officials/{$sk->id}")->assertOk();
});

test('admin can open reports and print the cash incentive recipients list', function () {
    $admin = makeUser('admin');
    $this->actingAs($admin, 'web');

    $this->get('/admin/reports')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/reports/admin-reports-page'));
    $this->getJson('/admin/reports/data')->assertOk();

    $youth = parityYouth(['lname' => 'Recipient']);
    giveYouthEventAttendance($youth);
    $program = parityProgram();
    $this->post("/admin/cash-incentives/{$program->id}/youth/{$youth->id}/release", [])->assertSessionHasNoErrors();

    $this->get("/admin/reports/cash-incentive-recipients?program_id={$program->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/reports/admin-cash-incentive-recipients-print-page')
            ->has('records', 1)
            ->where('records.0.amount', 1500));
});

test('admin can print attendance and add or remove youth from the directory', function () {
    $this->actingAs(makeUser('admin'), 'web');
    $activity = parityActivity();
    $youth = parityYouth();

    $this->get("/admin/events-activities/{$activity->id}/attendance/print?filter=attended")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/events-activities/admin-activity-attendance-print-page')
            ->where('initialFilter', 'attended'));

    $this->getJson("/admin/events-activities/{$activity->id}/attendance/youth-directory?search={$youth->student_id}")
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->postJson("/admin/events-activities/{$activity->id}/attendance/youth/{$youth->id}/add", ['mode' => 'attend'])
        ->assertOk()
        ->assertJsonPath('success', true);
    $this->assertDatabaseHas('activity_attendances', ['activity_id' => $activity->id, 'youth_profile_id' => $youth->id]);

    $this->deleteJson("/admin/events-activities/{$activity->id}/attendance/youth/{$youth->id}/remove", ['scope' => 'attendance'])
        ->assertOk();
    $this->assertDatabaseMissing('activity_attendances', ['activity_id' => $activity->id, 'youth_profile_id' => $youth->id]);

    // Ended events refuse new attendance, as on the staff console
    $ended = parityActivity(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHours(3)]);
    $this->postJson("/admin/events-activities/{$ended->id}/attendance/youth/{$youth->id}/add", ['mode' => 'attend'])
        ->assertStatus(422);
});

test('admin program page lists students and can release cash straight from validation', function () {
    $this->actingAs(makeUser('admin'), 'web');
    $program = parityProgram();
    $youth = parityYouth();
    giveYouthEventAttendance($youth);

    $this->get("/admin/cash-incentives/{$program->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/cash-incentives/admin-cash-incentive-program-show-page'));

    $row = collect($this->getJson("/admin/cash-incentives/{$program->id}/students?per_page=50&search={$youth->student_id}")
        ->assertOk()->json('data'))->firstWhere('youth_profile_id', $youth->id);
    expect($row)->not->toBeNull()->and($row['beneficiary'])->toBeNull();

    $this->post("/admin/cash-incentives/{$program->id}/youth/{$youth->id}/release", [])->assertSessionHasNoErrors();

    $beneficiary = CashIncentiveBeneficiary::where('program_id', $program->id)->where('youth_profile_id', $youth->id)->firstOrFail();
    expect(CashIncentiveRelease::where('beneficiary_id', $beneficiary->id)->value('status'))->toBe('released');

    // Creating a program from admin still lands on the admin program page
    $this->post('/admin/cash-incentives', [
        'title' => 'Admin Created Grant',
        'funding_year' => 2026,
        'amount_per_beneficiary' => 1000,
        'allocated_budget' => 10000,
        'max_beneficiaries' => 10,
        'status' => 'active',
    ])->assertRedirectContains('/admin/cash-incentives/');
});

test('admins get scholarship notifications that open in the admin console', function () {
    $admin = makeUser('admin');
    $staff = makeUser('staff');
    $application = new ScholarshipApplication(['youth_profile_id' => null]);
    $application->id = 4242;

    $notification = new NewScholarshipApplicationNotification($application);
    expect($notification->toArray($admin)['url'])->toBe('/admin/applicants/4242')
        ->and($notification->toArray($staff)['url'])->toBe('/staff/applicants/4242');

    $this->actingAs($admin, 'web')
        ->getJson('/admin/notifications')
        ->assertOk()
        ->assertJsonStructure(['unread_count', 'notifications']);
});

test('admin applicant review applies the staff rules: one approved scholarship, and the youth is notified', function () {
    Event::fake([ScholarshipApplicationStatusEvent::class]);
    $this->actingAs(makeUser('admin'), 'web');

    $youth = parityYouth();
    $year = AcademicYear::where('is_active', 1)->first()
        ?? AcademicYear::create(['code' => '2026-2027-1', 'name' => 'AY 2026-2027 1st Semester', 'is_active' => true]);
    $makeApplication = function (string $status) use ($youth, $year) {
        $type = ScholarshipType::create(['scholarship' => 'Parity Grant ' . uniqid(), 'is_active' => true]);

        return ScholarshipApplication::create([
            'academic_year_id' => $year->id,
            'youth_profile_id' => $youth->id,
            'scholarship_type_id' => $type->id,
            'coe_path' => 'coe.pdf',
            'cog_path' => 'cog.pdf',
            'cedula_path' => 'cedula.jpg',
            'school_id_path' => 'school_id.png',
            'status' => $status,
            'submitted_at' => now(),
        ]);
    };

    $first = $makeApplication('pending');
    $this->patch("/admin/applicants/{$first->id}/status", ['registration_status' => 'approved'])->assertSessionHasNoErrors();
    expect($youth->fresh()->notifications)->toHaveCount(1);
    Event::assertDispatched(ScholarshipApplicationStatusEvent::class);

    $second = $makeApplication('pending');
    $this->patch("/admin/applicants/{$second->id}/status", ['registration_status' => 'approved'])
        ->assertSessionHasErrors('registration_status');
    expect($second->fresh()->status)->toBe('pending');
});
