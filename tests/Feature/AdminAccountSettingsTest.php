<?php

use App\Models\AdminAuditLog;
use App\Models\AdminModel;
use Database\Seeders\AdminSeeder;
use Illuminate\Support\Facades\Hash;

test('an admin updates their own name and sign-in email with their current password', function () {
    $admin = settingsAdmin(['email' => 'old-admin@example.com']);

    $this->actingAs($admin, 'admin')->patch(route('admin.settings.account.update'), [
        'name' => 'Renamed Admin', 'email' => 'New-Admin@Example.com', 'current_password' => 'password',
    ])->assertRedirect(route('admin.settings.index').'#account')->assertSessionHasNoErrors();

    expect($admin->fresh())->name->toBe('Renamed Admin')->email->toBe('new-admin@example.com');
    expect(Hash::check('password', $admin->fresh()->password))->toBeTrue();
    $log = AdminAuditLog::sole();
    expect($log->old_values)->toBe(['name' => 'Settings Admin', 'email' => 'old-admin@example.com']);
    expect($log->new_values)->toMatchArray(['action' => 'account_updated', 'email' => 'new-admin@example.com', 'password_changed' => false]);
});

test('a changed password signs the admin in with the new credentials', function () {
    $admin = settingsAdmin(['email' => 'rotate@example.com']);

    $this->actingAs($admin, 'admin')->patch(route('admin.settings.account.update'), [
        'name' => $admin->name, 'email' => 'rotate@example.com', 'current_password' => 'password',
        'password' => 'N3w-Secure-Passphrase!', 'password_confirmation' => 'N3w-Secure-Passphrase!',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('N3w-Secure-Passphrase!', $admin->fresh()->password))->toBeTrue();
    expect(AdminAuditLog::sole()->new_values)->toMatchArray(['password_changed' => true])->not->toHaveKey('password');
    auth('admin')->logout();
    expect(auth('admin')->attempt(['email' => 'rotate@example.com', 'password' => 'N3w-Secure-Passphrase!']))->toBeTrue();
});

test('account updates are rejected without a valid current password or with invalid details', function (array $input, string $error) {
    settingsAdmin(['email' => 'taken@example.com']);
    $admin = settingsAdmin(['email' => 'mine@example.com']);

    $this->actingAs($admin, 'admin')->patch(route('admin.settings.account.update'), [
        'name' => 'Still Me', 'email' => 'mine@example.com', 'current_password' => 'password', ...$input,
    ])->assertSessionHasErrorsIn('account', $error);

    expect($admin->fresh())->name->toBe('Settings Admin')->email->toBe('mine@example.com');
    expect(AdminAuditLog::count())->toBe(0);
})->with([
    'wrong current password' => [['current_password' => 'not-my-password'], 'current_password'],
    'missing current password' => [['current_password' => ''], 'current_password'],
    'email used by another admin' => [['email' => 'TAKEN@example.com'], 'email'],
    'invalid email' => [['email' => 'not-an-email'], 'email'],
    'unconfirmed new password' => [['password' => 'N3w-Secure-Passphrase!', 'password_confirmation' => 'different'], 'password'],
]);

test('account updates require an authenticated admin', function () {
    $this->patch(route('admin.settings.account.update'), ['name' => 'X', 'email' => 'x@example.com', 'current_password' => 'password'])
        ->assertRedirect(route('admin.login'));
    $this->actingAs(onboardedUser())->patch(route('admin.settings.account.update'), [])->assertRedirect(route('admin.login'));
});

test('the settings page shows the signed-in admin account form', function () {
    $admin = settingsAdmin(['name' => 'Visible Admin', 'email' => 'visible@example.com']);

    $this->actingAs($admin, 'admin')->get(route('admin.settings.index'))->assertOk()
        ->assertSee('id="account"', false)->assertSee('My account')
        ->assertSee('value="visible@example.com"', false)->assertSee('name="current_password"', false);
});

test('the admin seeder does not create a second admin once any admin exists', function () {
    $admin = settingsAdmin(['email' => 'changed-in-settings@example.com']);
    putenv('EMAIL=original-env-admin@example.com');

    try {
        $this->seed(AdminSeeder::class);
    } finally {
        putenv('EMAIL');
    }

    expect(AdminModel::pluck('email')->all())->toBe([$admin->email]);
});

test('the admin seeder bootstraps the first admin from the environment', function () {
    putenv('EMAIL=First-Admin@Example.com');
    putenv('ADMIN_PASSWORD=Bootstrap-Passphrase-1');

    try {
        $this->seed(AdminSeeder::class);
    } finally {
        putenv('EMAIL');
        putenv('ADMIN_PASSWORD');
    }

    $admin = AdminModel::sole();
    expect($admin->email)->toBe('first-admin@example.com');
    expect(Hash::check('Bootstrap-Passphrase-1', $admin->password))->toBeTrue();
});
