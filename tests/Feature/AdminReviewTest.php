<?php

use App\Models\AdminModel;
use App\Models\HotelModel;
use App\Models\Review;
use App\Models\ReviewSummary;
use App\Models\RoomType;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                ['content' => ['parts' => [['text' => json_encode([
                    'sentiment' => 'positive',
                    'confidence_score' => 0.95,
                    'extracted_keywords' => ['clean', 'quiet', 'nice view'],
                    'ai_summary_text' => '- Clean and quiet atmosphere',
                    'top_positive_highlights' => ['clean'],
                    'top_negative_highlights' => [],
                    'most_frequent_keywords' => [['keyword' => 'clean', 'count' => 1]],
                ])]]]],
            ],
        ], 200),
    ]);
});

function createReviewTestAdmin(): AdminModel
{
    return AdminModel::create([
        'name' => 'Admin User',
        'email' => 'admin_review_test_'.uniqid().'@sunnytrips.com',
        'password' => 'password',
    ]);
}

function createReviewTestRoom(): RoomType
{
    return RoomType::factory()->create([
        'room_name' => 'Standard Deluxe',
        'base_price' => 1500.00,
        'base_occupancy' => 2,
        'max_occupancy' => 2,
        'extra_person_fee' => 0,
        'total_rooms' => 3,
    ]);
}

it('renders the admin review dashboard and partial table', function () {
    $admin = createReviewTestAdmin();
    $room = createReviewTestRoom();

    for ($i = 0; $i < 3; $i++) {
        Review::create([
            'reviewable_type' => (new RoomType)->getMorphClass(),
            'reviewable_id' => $room->id,
            'hotel_id' => $room->hotel_id,
            'room_id' => $room->id,
            'is_published' => true,
            'sentiment' => Review::SENTIMENT_POSITIVE,
            'rating' => 5,
            'comment' => 'Great experience number '.$i,
        ]);
    }

    ReviewSummary::create([
        'summarizable_type' => (new HotelModel)->getMorphClass(),
        'summarizable_id' => $room->hotel_id,
        'total_reviews' => 10,
        'average_rating' => 2.5,
        'positive_percentage' => 20,
        'neutral_percentage' => 40,
        'negative_percentage' => 40,
        'most_frequent_keywords' => ['noisy' => 4, 'slow service' => 2],
        'last_analyzed_at' => now(),
    ]);

    // Full page render
    $response = $this->actingAs($admin, 'admin')
        ->get(route('admin.reviews.index'));

    $response->assertOk()
        ->assertViewIs('admin.reviews.index')
        ->assertViewHas(['totalReviews', 'avgRating', 'sentimentCounts', 'leaderboards', 'needsImprovement', 'keywordCloud', 'reviews', 'chartData']);

    // Partial AJAX / live-search render
    $partialResponse = $this->actingAs($admin, 'admin')
        ->get(route('admin.reviews.index', ['partial' => '1']), ['X-Requested-With' => 'XMLHttpRequest']);

    $partialResponse->assertOk()
        ->assertViewIs('admin.reviews._table')
        ->assertViewHas('reviews');
});

it('filters reviews by rating and sentiment on admin dashboard', function () {
    $admin = createReviewTestAdmin();
    $room = createReviewTestRoom();

    Review::create([
        'reviewable_type' => (new RoomType)->getMorphClass(),
        'reviewable_id' => $room->id,
        'hotel_id' => $room->hotel_id,
        'room_id' => $room->id,
        'rating' => 1,
        'sentiment' => Review::SENTIMENT_NEGATIVE,
        'comment' => 'Very bad experience',
    ]);

    Review::create([
        'reviewable_type' => (new RoomType)->getMorphClass(),
        'reviewable_id' => $room->id,
        'hotel_id' => $room->hotel_id,
        'room_id' => $room->id,
        'rating' => 5,
        'sentiment' => Review::SENTIMENT_POSITIVE,
        'comment' => 'Very good experience',
    ]);

    $response = $this->actingAs($admin, 'admin')
        ->get(route('admin.reviews.index', ['star' => 1, 'sentiment' => Review::SENTIMENT_NEGATIVE]));

    $response->assertOk();
    $paginator = $response->viewData('reviews');
    expect($paginator->total())->toBe(1);
});

it('can toggle review publication and featured flags', function () {
    $admin = createReviewTestAdmin();
    $room = createReviewTestRoom();

    $review = Review::create([
        'reviewable_type' => (new RoomType)->getMorphClass(),
        'reviewable_id' => $room->id,
        'rating' => 4,
        'comment' => 'Decent stay',
        'is_published' => true,
        'is_featured' => false,
    ]);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.reviews.toggle-publish', $review->id))
        ->assertRedirect();

    expect($review->fresh()->is_published)->toBeFalse();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.reviews.toggle-featured', $review->id))
        ->assertRedirect();

    expect($review->fresh()->is_featured)->toBeTrue();
});

it('can delete a review', function () {
    $admin = createReviewTestAdmin();
    $room = createReviewTestRoom();

    $review = Review::create([
        'reviewable_type' => (new RoomType)->getMorphClass(),
        'reviewable_id' => $room->id,
        'rating' => 3,
        'comment' => 'Average stay',
    ]);

    $this->actingAs($admin, 'admin')
        ->delete(route('admin.reviews.destroy', $review->id))
        ->assertRedirect();

    expect(Review::find($review->id))->toBeNull();
});

/** @return array<int, Review> */
function createBulkReviewFixtures(int $count, array $attributes = []): array
{
    $room = createReviewTestRoom();

    return collect(range(1, $count))->map(fn (int $index) => Review::create([
        'reviewable_type' => (new RoomType)->getMorphClass(),
        'reviewable_id' => $room->id,
        'rating' => 4,
        'comment' => "Bulk moderation fixture {$index}",
        'is_published' => true,
        'is_featured' => false,
        ...$attributes,
    ]))->all();
}

it('applies a bulk moderation action only to the selected reviews', function (string $action, string $column, bool $expected, array $start) {
    [$first, $second, $untouched] = createBulkReviewFixtures(3, $start);

    $this->actingAs(createReviewTestAdmin(), 'admin')
        ->from(route('admin.reviews.index'))
        ->post(route('admin.reviews.bulk'), ['action' => $action, 'ids' => [$first->id, $second->id]])
        ->assertRedirect(route('admin.reviews.index'))
        ->assertSessionHas('success', fn (string $message) => str_starts_with($message, '2 reviews'));

    expect($first->fresh()->{$column})->toBe($expected)
        ->and($second->fresh()->{$column})->toBe($expected)
        ->and($untouched->fresh()->{$column})->toBe($start[$column]);
})->with([
    'publish' => ['publish', 'is_published', true, ['is_published' => false, 'is_featured' => false]],
    'hide' => ['hide', 'is_published', false, ['is_published' => true, 'is_featured' => false]],
    'feature' => ['feature', 'is_featured', true, ['is_published' => true, 'is_featured' => false]],
    'unfeature' => ['unfeature', 'is_featured', false, ['is_published' => true, 'is_featured' => true]],
]);

it('bulk deletes the selected reviews and their stored photos', function () {
    $disk = config('filesystems.reviews_disk', config('filesystems.default', 'public'));
    Storage::fake($disk);
    Storage::disk($disk)->put('reviews/bulk-photo.jpg', 'photo');
    [$withPhoto, $plain, $kept] = createBulkReviewFixtures(3);
    $withPhoto->update(['images' => ['reviews/bulk-photo.jpg']]);

    $this->actingAs(createReviewTestAdmin(), 'admin')
        ->post(route('admin.reviews.bulk'), ['action' => 'delete', 'ids' => [$withPhoto->id, $plain->id]])
        ->assertRedirect()
        ->assertSessionHas('success', '2 reviews deleted.');

    expect(Review::pluck('id')->all())->toBe([$kept->id]);
    Storage::disk($disk)->assertMissing('reviews/bulk-photo.jpg');
});

it('rejects invalid bulk review requests without changing anything', function (array $payload, string $error) {
    [$review] = createBulkReviewFixtures(1);
    $payload = array_map(fn ($value) => $value === 'REVIEW_ID' ? [$review->id] : $value, $payload);

    $this->actingAs(createReviewTestAdmin(), 'admin')
        ->post(route('admin.reviews.bulk'), $payload)
        ->assertSessionHasErrors($error);

    expect($review->fresh())->not->toBeNull()->is_published->toBeTrue();
})->with([
    'unknown action' => [['action' => 'archive', 'ids' => 'REVIEW_ID'], 'action'],
    'no selection' => [['action' => 'hide', 'ids' => []], 'ids'],
    'missing review' => [['action' => 'hide', 'ids' => [999999]], 'ids.0'],
]);

it('requires an admin session for bulk review actions', function () {
    [$review] = createBulkReviewFixtures(1);

    $this->post(route('admin.reviews.bulk'), ['action' => 'delete', 'ids' => [$review->id]])
        ->assertRedirect(route('admin.login'));
    $this->actingAs(onboardedUser())->post(route('admin.reviews.bulk'), ['action' => 'delete', 'ids' => [$review->id]])
        ->assertRedirect(route('admin.login'));

    expect($review->fresh())->not->toBeNull();
});

it('renders a select-all checkbox and one checkbox per review', function () {
    [$first, $second] = createBulkReviewFixtures(2);

    $this->actingAs(createReviewTestAdmin(), 'admin')->get(route('admin.reviews.index'))->assertOk()
        ->assertSee('aria-label="Select all reviews on this page"', false)
        ->assertSee('value="'.$first->id.'" x-model.number="selected"', false)
        ->assertSee('value="'.$second->id.'" x-model.number="selected"', false)
        ->assertSee(route('admin.reviews.bulk'), false);
});
