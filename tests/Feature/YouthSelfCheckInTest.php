<?php

use App\Models\Activity;
use App\Models\ActivityAttendance;
use App\Models\ActivityCategory;
use App\Models\ActivityRegistration;
use App\Models\YouthProfile;
use App\Services\ActivityCheckinTokenService;
use Illuminate\Support\Carbon;

function selfCheckinYouth(array $attributes = []): YouthProfile
{
    static $s = 0;
    $s++;

    return YouthProfile::create(array_merge([
        'email' => "youth.selfcheckin{$s}@example.test",
        'lname' => 'Cruz',
        'fname' => 'Ana',
        'student_id' => "STU-SELF-{$s}",
        'password' => bcrypt('password'),
        'role' => 'youth',
        'status' => 'approved',
        'is_active' => true,
    ], $attributes));
}

function selfCheckinActivity(array $attributes = []): Activity
{
    static $s = 0;
    $s++;

    $categoryId = ActivityCategory::firstOrCreate(
        ['slug' => 'self-checkin'],
        ['name' => 'Self Check-in', 'slug' => 'self-checkin', 'is_active' => true]
    )->id;

    return Activity::create(array_merge([
        'activity_category_id' => $categoryId,
        'title' => "Youth Assembly {$s}",
        'slug' => "youth-assembly-{$s}",
        'description' => 'Self check-in test activity.',
        'venue_name' => 'Municipal Hall',
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHours(3),
        'requires_registration' => true,
        'requires_approval' => false,
        'status' => 'published',
        'published_at' => now()->subDay(),
    ], $attributes));
}

function selfCheckinRegister(Activity $activity, YouthProfile $youth, string $status = 'approved'): ActivityRegistration
{
    return ActivityRegistration::create([
        'activity_id' => $activity->id,
        'youth_profile_id' => $youth->id,
        'status' => $status,
        'registered_at' => now(),
    ]);
}

function selfCheckinPayload(Activity $activity): string
{
    return app(ActivityCheckinTokenService::class)->issue($activity)['payload'];
}

const SELF_CHECKIN_URL = '/youth/services/events-activities/self-check-in';

test('staff can fetch the rotating self check-in QR payload', function () {
    $this->actingAs(makeUser('staff'));
    $activity = selfCheckinActivity();

    $this->getJson("/staff/events-activities/{$activity->id}/attendance/self-checkin-token")
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJson(fn ($json) => $json
            ->where('payload', fn ($p) => str_starts_with($p, ActivityCheckinTokenService::PREFIX."{$activity->id}."))
            ->whereType('expires_in', 'integer')
            ->etc());
});

test('self check-in QR is not issued for an ended event', function () {
    $this->actingAs(makeUser('staff'));
    $activity = selfCheckinActivity(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHour()]);

    $this->getJson("/staff/events-activities/{$activity->id}/attendance/self-checkin-token")->assertStatus(422);
});

test('approved youth can self check in by scanning the event QR and their location is stored', function () {
    $youth = selfCheckinYouth();
    $activity = selfCheckinActivity();
    selfCheckinRegister($activity, $youth);

    $this->actingAs($youth, 'youth')
        ->postJson(SELF_CHECKIN_URL, [
            'token' => selfCheckinPayload($activity),
            'latitude' => 7.4478,
            'longitude' => 125.8078,
            'accuracy' => 12.5,
        ])
        ->assertCreated()
        ->assertJsonPath('data.activity_id', $activity->id);

    $attendance = ActivityAttendance::where('activity_id', $activity->id)->where('youth_profile_id', $youth->id)->first();

    expect($attendance)->not->toBeNull()
        ->and($attendance->method)->toBe(ActivityAttendance::METHOD_SELF_QR)
        ->and($attendance->recorded_by)->toBeNull()
        ->and($attendance->latitude)->toBe(7.4478)
        ->and($attendance->longitude)->toBe(125.8078)
        ->and($attendance->location_accuracy)->toBe(12.5);
});

test('self check-in requires location', function () {
    $youth = selfCheckinYouth();
    $activity = selfCheckinActivity();
    selfCheckinRegister($activity, $youth);

    $this->actingAs($youth, 'youth')
        ->postJson(SELF_CHECKIN_URL, ['token' => selfCheckinPayload($activity)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['latitude', 'longitude']);

    expect(ActivityAttendance::count())->toBe(0);
});

test('self check-in rejects forged and expired QR payloads', function () {
    $youth = selfCheckinYouth();
    $activity = selfCheckinActivity();
    selfCheckinRegister($activity, $youth);
    $location = ['latitude' => 7.4, 'longitude' => 125.8];

    $this->actingAs($youth, 'youth');

    // Forged signature
    $this->postJson(SELF_CHECKIN_URL, ['token' => ActivityCheckinTokenService::PREFIX."{$activity->id}.".intdiv(time(), 30).'.deadbeef', ...$location])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token']);

    // A payload issued a few minutes ago has expired
    Carbon::setTestNow(now()->subMinutes(5));
    $oldPayload = selfCheckinPayload($activity);
    Carbon::setTestNow();

    $this->postJson(SELF_CHECKIN_URL, ['token' => $oldPayload, ...$location])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token']);

    expect(ActivityAttendance::count())->toBe(0);
});

test('youth without an approved sign-up cannot self check in', function (?string $registrationStatus) {
    $youth = selfCheckinYouth();
    $activity = selfCheckinActivity();
    if ($registrationStatus) {
        selfCheckinRegister($activity, $youth, $registrationStatus);
    }

    $this->actingAs($youth, 'youth')
        ->postJson(SELF_CHECKIN_URL, ['token' => selfCheckinPayload($activity), 'latitude' => 7.4, 'longitude' => 125.8])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token']);

    expect(ActivityAttendance::count())->toBe(0);
})->with([null, 'pending', 'rejected', 'cancelled']);

test('youth cannot self check in twice', function () {
    $youth = selfCheckinYouth();
    $activity = selfCheckinActivity();
    selfCheckinRegister($activity, $youth);
    $body = ['token' => selfCheckinPayload($activity), 'latitude' => 7.4, 'longitude' => 125.8];

    $this->actingAs($youth, 'youth');
    $this->postJson(SELF_CHECKIN_URL, $body)->assertCreated();
    $this->postJson(SELF_CHECKIN_URL, $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['duplicate']);

    expect(ActivityAttendance::count())->toBe(1);
});

test('youth cannot self check in after the event has ended', function () {
    $youth = selfCheckinYouth();
    $activity = selfCheckinActivity();
    selfCheckinRegister($activity, $youth);
    $payload = selfCheckinPayload($activity);

    // Event ends after the QR was displayed but before the youth submits
    $activity->update(['ends_at' => now()->subMinute()]);

    $this->actingAs($youth, 'youth')
        ->postJson(SELF_CHECKIN_URL, ['token' => $payload, 'latitude' => 7.4, 'longitude' => 125.8])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token']);

    expect(ActivityAttendance::count())->toBe(0);
});

test('staff cannot record attendance by code after the event has ended', function () {
    $this->actingAs(makeUser('staff'));
    $youth = selfCheckinYouth();
    $activity = selfCheckinActivity(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHour()]);
    selfCheckinRegister($activity, $youth);

    $this->postJson("/staff/events-activities/{$activity->id}/attendance", [
        'reference_code' => $youth->reference_code,
        'method' => 'qr',
    ])->assertUnprocessable()->assertJsonValidationErrors(['activity']);
});

// --- Venue pin / distance check ---------------------------------------------

// Dumingag town proper; ~0.0009° latitude ≈ 100 m.
const VENUE_LAT = 8.1556;
const VENUE_LNG = 123.3442;

function pinnedActivity(int $radius = 200): Activity
{
    return selfCheckinActivity([
        'venue_latitude' => VENUE_LAT,
        'venue_longitude' => VENUE_LNG,
        'checkin_radius_meters' => $radius,
    ]);
}

test('youth inside the venue radius can self check in and staff see the distance', function () {
    $youth = selfCheckinYouth();
    $activity = pinnedActivity(200);
    selfCheckinRegister($activity, $youth);

    // ~100 m north of the pin
    $this->actingAs($youth, 'youth')
        ->postJson(SELF_CHECKIN_URL, ['token' => selfCheckinPayload($activity), 'latitude' => VENUE_LAT + 0.0009, 'longitude' => VENUE_LNG, 'accuracy' => 15])
        ->assertCreated();

    $this->actingAs(makeUser('staff'));
    $distance = $this->getJson("/staff/events-activities/{$activity->id}/attendance/data")
        ->assertOk()
        ->json('attendances.data.0.distance_from_venue');

    expect($distance)->toBeGreaterThan(90)->toBeLessThan(110);
});

test('youth outside the venue radius cannot self check in', function () {
    $youth = selfCheckinYouth();
    $activity = pinnedActivity(200);
    selfCheckinRegister($activity, $youth);

    // ~1 km away, even with generous reported accuracy
    $this->actingAs($youth, 'youth')
        ->postJson(SELF_CHECKIN_URL, ['token' => selfCheckinPayload($activity), 'latitude' => VENUE_LAT + 0.009, 'longitude' => VENUE_LNG, 'accuracy' => 5000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['location']);

    expect(ActivityAttendance::count())->toBe(0);
});

test('reported GPS accuracy gives limited allowance at the edge of the radius', function () {
    $youth = selfCheckinYouth();
    $activity = pinnedActivity(200);
    selfCheckinRegister($activity, $youth);

    // ~250 m away: rejected with a precise fix, accepted with ±80 m uncertainty
    $body = ['token' => selfCheckinPayload($activity), 'latitude' => VENUE_LAT + 0.00225, 'longitude' => VENUE_LNG];

    $this->actingAs($youth, 'youth');
    $this->postJson(SELF_CHECKIN_URL, [...$body, 'accuracy' => 5])->assertUnprocessable()->assertJsonValidationErrors(['location']);
    $this->postJson(SELF_CHECKIN_URL, [...$body, 'accuracy' => 80])->assertCreated();
});

test('staff can save a venue pin and check-in radius on an event', function () {
    $this->actingAs(makeUser('staff'));
    $category = ActivityCategory::firstOrCreate(['slug' => 'self-checkin'], ['name' => 'Self Check-in', 'slug' => 'self-checkin', 'is_active' => true]);

    $payload = [
        'activity_category_id' => $category->id,
        'title' => 'Pinned Youth Forum',
        'description' => 'Forum with a venue pin.',
        'venue_name' => 'Municipal Gym',
        'venue_address' => 'Poblacion, Dumingag',
        'venue_latitude' => VENUE_LAT,
        'venue_longitude' => VENUE_LNG,
        'checkin_radius_meters' => 300,
        'starts_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
        'ends_at' => now()->addDays(3)->addHours(2)->format('Y-m-d H:i:s'),
        'requires_registration' => true,
        'requires_approval' => false,
        'status' => 'draft',
        'is_featured' => false,
    ];

    $this->postJson('/staff/events-activities', $payload)->assertSuccessful();

    $activity = Activity::where('title', 'Pinned Youth Forum')->firstOrFail();
    expect($activity->venue_latitude)->toBe(VENUE_LAT)
        ->and($activity->venue_longitude)->toBe(VENUE_LNG)
        ->and($activity->checkin_radius_meters)->toBe(300);

    // Only one coordinate, or a radius out of range, is rejected
    $this->postJson('/staff/events-activities', [...$payload, 'title' => 'Bad Pin', 'venue_longitude' => null])
        ->assertUnprocessable()->assertJsonValidationErrors(['venue_longitude']);
    $this->postJson('/staff/events-activities', [...$payload, 'title' => 'Bad Radius', 'checkin_radius_meters' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors(['checkin_radius_meters']);
});
