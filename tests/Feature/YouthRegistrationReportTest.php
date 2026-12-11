<?php

use App\Models\YouthProfile;
use Illuminate\Support\Str;

function registrationYouth(array $attributes = []): YouthProfile
{
    return YouthProfile::create(array_merge([
        'email' => 'reg_' . Str::random(8) . '@example.test',
        'lname' => 'Registrant',
        'fname' => 'Youth',
        'password' => bcrypt('password'),
        'role' => 'youth',
        'status' => 'pending',
        'is_active' => false,
    ], $attributes));
}

test('approving and rejecting a youth registration records who decided and when', function () {
    $staff = makeUser('staff');
    $youth = registrationYouth();

    $this->actingAs($staff, 'web')->postJson("/staff/youth-profiles/{$youth->id}/approve")->assertOk();
    $youth->refresh();
    expect($youth->status)->toBe('approved')
        ->and($youth->approved_by)->toBe($staff->id)
        ->and($youth->approved_at)->not->toBeNull()
        ->and($youth->rejected_at)->toBeNull();

    // Admin rejects it afterwards: the rejection replaces the approval
    $admin = makeUser('admin');
    $this->actingAs($admin, 'web')
        ->postJson("/admin/youth-profiles/{$youth->id}/reject", ['rejection_reason' => 'Incomplete documents'])
        ->assertOk();
    $youth->refresh();
    expect($youth->status)->toBe('rejected')
        ->and($youth->rejected_by)->toBe($admin->id)
        ->and($youth->rejected_at)->not->toBeNull()
        ->and($youth->approved_at)->toBeNull()
        ->and($youth->rejection_reason)->toBe('Incomplete documents');
});

test('staff can print youth registrations with the date applied and the approval or rejection', function () {
    $staff = makeUser('staff');
    $approved = registrationYouth(['lname' => 'Approved' . Str::random(4)]);
    $rejected = registrationYouth(['lname' => 'Rejected' . Str::random(4)]);
    $pending = registrationYouth(['lname' => 'Pending' . Str::random(4)]);

    $this->actingAs($staff, 'web');
    $this->postJson("/staff/youth-profiles/{$approved->id}/approve")->assertOk();
    $this->postJson("/staff/youth-profiles/{$rejected->id}/reject", ['rejection_reason' => 'Not a resident'])->assertOk();

    $today = now('Asia/Manila')->toDateString();
    $records = fn (string $query) => collect(
        $this->get("/staff/reports/youth-registrations?from={$today}&to={$today}{$query}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('staff/reports/staff-youth-registrations-print-page'))
            ->viewData('page')['props']['records']
    )->keyBy('id');

    $all = $records('');
    expect($all->keys())->toContain($approved->id, $rejected->id, $pending->id);
    expect($all[$approved->id]['status'])->toBe('approved')
        ->and($all[$approved->id]['applied_at'])->not->toBeNull()
        ->and($all[$approved->id]['approved_at'])->not->toBeNull()
        ->and($all[$approved->id]['approved_by'])->toBe(trim("{$staff->fname} {$staff->lname}"));
    expect($all[$rejected->id]['rejected_at'])->not->toBeNull()
        ->and($all[$rejected->id]['rejection_reason'])->toBe('Not a resident');
    expect($all[$pending->id]['approved_at'])->toBeNull()->and($all[$pending->id]['rejected_at'])->toBeNull();

    $onlyRejected = $records('&status=rejected');
    expect($onlyRejected->keys())->toContain($rejected->id)->not->toContain($approved->id, $pending->id);
});

test('admin can print the youth registrations report too', function () {
    $this->actingAs(makeUser('admin'), 'web')
        ->get('/admin/reports/youth-registrations?status=pending')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/reports/admin-youth-registrations-print-page')
            ->where('filters.status', 'pending')
            ->has('counts.pending'));

    $this->actingAs(makeUser('staff'), 'web')
        ->get('/admin/reports/youth-registrations')
        ->assertRedirect('/staff/dashboard');
});
