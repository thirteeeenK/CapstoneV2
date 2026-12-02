<?php

use App\Models\ActivityModel;
use App\Models\AdminModel;
use App\Models\DestinationModel;
use App\Models\HotelModel;
use App\Models\RoomType;
use App\Models\User;
use App\Services\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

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

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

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

/** Exercise live-mode behavior with fake credentials in the test database. */
function productionPaymentContext(): void
{
    app()->instance('env', 'production');
    test()->withSession(['_token' => 'production-payment-fixture'])
        ->withHeaders(['X-CSRF-TOKEN' => 'production-payment-fixture']);
}

function onboardedUser(array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->preferences_embedding = '['.implode(',', array_fill(0, 3072, '0.01')).']';
    $user->save();

    return $user;
}

/**
 * One destination with a ₱1,000/night room and two ₱500/person activities: a 2-night,
 * 2-traveler Lucky itinerary there costs ₱4,000.
 *
 * @return array{destination: DestinationModel, room: RoomType, activities: Collection<int, ActivityModel>}
 */
function luckyTripFixture(string $name = 'Siargao'): array
{
    $destination = DestinationModel::factory()->create(['name' => $name, 'region' => 'Test Region', 'description' => 'A test destination.']);
    $hotel = HotelModel::factory()->create(['hotel_name' => $name.' Surf Resort', 'destination_id' => $destination->id, 'specific_address' => 'Tourism Road']);
    $room = RoomType::factory()->create(['hotel_id' => $hotel->id, 'room_name' => 'Garden Room', 'base_price' => 1000.00, 'base_occupancy' => 2,
        'max_occupancy' => 4, 'extra_person_fee' => 500.00, 'total_rooms' => 5]);
    $activities = collect([1, 2])->map(fn (int $i) => ActivityModel::factory()->create(['destination_id' => $destination->id, 'activity_name' => "$name Activity $i",
        'category' => 'Water Activity', 'activity_level' => 'Adventure', 'rate' => '₱500/person', 'duration' => '4 hours']));

    return compact('destination', 'room', 'activities');
}

function settingsAdmin(array $attributes = []): AdminModel
{
    return AdminModel::create(array_merge([
        'name' => 'Settings Admin', 'email' => fake()->unique()->safeEmail(),
        'password' => 'password', 'two_factor_required' => false,
    ], $attributes));
}

function unitVectorString(int $hotIndex, int $dims = 3072): string
{
    $v = array_fill(0, $dims, 0.0);
    $v[$hotIndex] = 1.0;

    return '['.implode(',', $v).']';
}

function unitVector(int $hotIndex, int $dims = 3072): array
{
    $v = array_fill(0, $dims, 0.0);
    $v[$hotIndex] = 1.0;

    return $v;
}

function mockGemini(?array $queryVector, string $chatReply = 'Here are the ATV activities I found in Boracay!'): void
{
    $mock = Mockery::mock(GeminiService::class)->makePartial();
    $mock->shouldReceive('generateEmbedding')->andReturn($queryVector);
    $mock->shouldReceive('generateChatResponse')->andReturn($chatReply);
    app()->instance(GeminiService::class, $mock);
}
