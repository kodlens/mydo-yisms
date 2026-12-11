<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\DatabaseTransactions::class)
    ->in('Feature');

/**
 * Creates a user without the factory, which still references a removed `name` column.
 */
function makeUser(string $role = 'admin'): App\Models\User
{
    return App\Models\User::create([
        'username' => 'test'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8)),
        'fname' => 'Test',
        'lname' => Illuminate\Support\Str::ucfirst($role),
        'email' => Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)).'@example.test',
        'password' => 'password',
        'role' => $role,
    ]);
}

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Records attendance for the youth at a past event. Cash incentive programs only
 * accept youth who have attended at least one MYDO event.
 */
function giveYouthEventAttendance(App\Models\YouthProfile $youth): App\Models\ActivityAttendance
{
    $category = App\Models\ActivityCategory::firstOrCreate(
        ['slug' => 'attendance-fixture'],
        ['name' => 'Attendance Fixture', 'slug' => 'attendance-fixture', 'is_active' => true]
    );

    $activity = App\Models\Activity::create([
        'activity_category_id' => $category->id,
        'title' => 'Past Youth Event '.Illuminate\Support\Str::random(6),
        'slug' => 'past-youth-event-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)),
        'description' => 'Fixture event.',
        'venue_name' => 'Municipal Hall',
        'starts_at' => now()->subDays(10),
        'ends_at' => now()->subDays(10)->addHours(3),
        'requires_registration' => true,
        'requires_approval' => false,
        'status' => 'published',
        'published_at' => now()->subDays(20),
    ]);

    $registration = App\Models\ActivityRegistration::create([
        'activity_id' => $activity->id,
        'youth_profile_id' => $youth->id,
        'status' => 'approved',
        'registered_at' => now()->subDays(15),
    ]);

    return App\Models\ActivityAttendance::create([
        'activity_id' => $activity->id,
        'youth_profile_id' => $youth->id,
        'activity_registration_id' => $registration->id,
        'method' => 'qr',
        'attended_at' => now()->subDays(10),
    ]);
}
