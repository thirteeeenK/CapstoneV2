<?php

use App\Models\Booking;
use App\Services\SystemSettingsService;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('public');
});

/** A real 1x1 PNG, so image validation runs without the GD extension. */
function fakeQrPng(string $name): File
{
    return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
}

/** @param array<string, mixed> $extra */
function saveGoTymeSettings(int $revision, array $extra = [], string $accountNumber = '0917 123 4567'): TestResponse
{
    return test()->patch('/admin/settings/gotyme', [
        'section' => 'gotyme', 'revision' => $revision,
        'values' => ['account_name' => 'SunnyTrips Travel Services', 'account_number' => $accountNumber],
        ...$extra,
    ]);
}

test('an admin uploads a GoTyme QR and travelers see the new payment details', function () {
    $this->actingAs(settingsAdmin(), 'admin');
    saveGoTymeSettings(0, ['qr_image_file' => fakeQrPng('gotyme.png')])
        ->assertRedirect(route('admin.settings.index').'#gotyme')->assertSessionHasNoErrors();

    $path = app(SystemSettingsService::class)->section('gotyme')['qr_image_path'];
    expect($path)->toStartWith('payment-qr/');
    Storage::disk('public')->assertExists($path);

    $user = onboardedUser();
    $booking = Booking::factory()->approved()->for($user)->create();
    $this->actingAs($user)->post(route('booking.pay.gotyme', $booking->booking_code));
    $this->get(route('booking.pay.gotyme.show', $booking->booking_code))->assertOk()
        ->assertSee('SunnyTrips Travel Services')->assertSee('0917 123 4567')
        ->assertSee('storage/'.$path, false);
});

test('replacing or removing the uploaded QR deletes the previous file', function () {
    $this->actingAs(settingsAdmin(), 'admin');
    saveGoTymeSettings(0, ['qr_image_file' => fakeQrPng('first.png')]);
    $first = app(SystemSettingsService::class)->section('gotyme')['qr_image_path'];

    saveGoTymeSettings(1, ['qr_image_file' => fakeQrPng('second.png')])->assertSessionHasNoErrors();
    $second = app(SystemSettingsService::class)->section('gotyme')['qr_image_path'];
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    saveGoTymeSettings(2, ['remove_qr_image' => '1'])->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($second);
    expect(app(SystemSettingsService::class)->goTymeDetails())
        ->has_custom_qr->toBeFalse()
        ->qr_image_url->toBe(asset(SystemSettingsService::DEFAULT_GOTYME_QR));
});

test('saving account details alone keeps the uploaded QR', function () {
    $this->actingAs(settingsAdmin(), 'admin');
    saveGoTymeSettings(0, ['qr_image_file' => fakeQrPng('kept.png')]);
    $path = app(SystemSettingsService::class)->section('gotyme')['qr_image_path'];

    saveGoTymeSettings(1, [], '0918 765 4321')->assertSessionHasNoErrors();

    expect(app(SystemSettingsService::class)->section('gotyme'))
        ->qr_image_path->toBe($path)->account_number->toBe('0918 765 4321');
    Storage::disk('public')->assertExists($path);
});

test('GoTyme details reject invalid uploads and account numbers', function (array $extra, string $accountNumber, string $error) {
    $this->actingAs(settingsAdmin(), 'admin');
    saveGoTymeSettings(0, $extra, $accountNumber)->assertSessionHasErrors($error);

    expect(app(SystemSettingsService::class)->revision('gotyme'))->toBe(0);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with([
    'non-image file' => [fn () => ['qr_image_file' => UploadedFile::fake()->create('qr.pdf', 10, 'application/pdf')], '0917 123 4567', 'qr_image_file'],
    'oversized image' => [fn () => ['qr_image_file' => fakeQrPng('qr.png')->size(3000)], '0917 123 4567', 'qr_image_file'],
    'letters in account number' => [[], 'ABC-123', 'values.account_number'],
]);

test('a stale GoTyme save does not keep the newly uploaded file', function () {
    $this->actingAs(settingsAdmin(), 'admin');
    saveGoTymeSettings(0)->assertSessionHasNoErrors();

    saveGoTymeSettings(0, ['qr_image_file' => fakeQrPng('stale.png')])->assertSessionHasErrors('revision');

    expect(Storage::disk('public')->allFiles())->toBeEmpty();
    expect(app(SystemSettingsService::class)->section('gotyme')['qr_image_path'])->toBe('');
});

test('the settings page shows the GoTyme section with the current QR', function () {
    $this->actingAs(settingsAdmin(), 'admin')->get(route('admin.settings.index'))->assertOk()
        ->assertSee('GoTyme payment details')->assertSee('enctype="multipart/form-data"', false)
        ->assertSee(asset(SystemSettingsService::DEFAULT_GOTYME_QR), false);
});
