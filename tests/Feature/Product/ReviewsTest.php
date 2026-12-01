<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\ReviewService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\User;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerce.review.submitting' );
} );

function approvedReview( Product $product, int $rating, array $attributes = [] ): ProductReview
{
    return ProductReview::factory()->approved()->create( $attributes + [
        'product_id'  => $product->id,
        'rating'      => $rating,
        'approved_at' => now(),
    ] );
}

function buyerOf( User $user, Product $product ): Customer
{
    $customer = app( CustomerService::class )->customerForUser( $user, true );
    $order    = Order::factory()->create( [ 'customer_id' => $customer->id, 'payment_status' => 'paid' ] );
    OrderItem::factory()->create( [ 'order_id' => $order->id, 'product_id' => $product->id ] );

    return $customer;
}

function reviewsOf( Product $product, array $query = [] ): array
{
    $sections = test()->withHeaders( [ 'X-Inertia' => 'true', 'X-Inertia-Version' => '' ] )
        ->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug, ...$query ] ) )
        ->assertOk()
        ->json( 'props.sections' );

    return collect( $sections )->firstWhere( 'key', 'reviews' )['props'];
}

function submitReview( Product $product, array $data ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.storefront.product.reviews.store', [ 'product' => $product->slug ] ), $data );
}

it( 'sends the histogram, the average, and the approved reviews', function (): void {
    $product = makeProduct( 1000, [ 'name' => 'Mug' ] );

    approvedReview( $product, 5, [ 'author_name' => 'Ana', 'title' => 'Lovely', 'body' => "Holds heat.\nWashes well.", 'is_verified_purchase' => true, 'approved_at' => Carbon::parse( '2026-03-04 12:00' ) ] );
    approvedReview( $product, 5, [ 'author_name' => 'Ben', 'approved_at' => Carbon::parse( '2026-03-02 12:00' ) ] );
    approvedReview( $product, 2, [ 'author_name' => 'Cy', 'approved_at' => Carbon::parse( '2026-03-01 12:00' ) ] );
    ProductReview::factory()->create( [ 'product_id' => $product->id, 'rating' => 1, 'author_name' => 'Pending Pat' ] );

    $reviews = reviewsOf( $product );

    expect( $reviews['total'] )->toBe( 3 )
        ->and( $reviews['average'] )->toEqual( 4.0 )
        ->and( $reviews['histogram'][0] )->toBe( [ 'stars' => 5, 'count' => 2, 'percent' => 67 ] )
        ->and( $reviews['histogram'][3] )->toBe( [ 'stars' => 2, 'count' => 1, 'percent' => 33 ] )
        ->and( array_column( $reviews['reviews'], 'author' ) )->toBe( [ 'Ana', 'Ben', 'Cy' ] )
        ->and( $reviews['reviews'][0] )->toMatchArray( [ 'rating' => 5, 'title' => 'Lovely', 'body' => "Holds heat.\nWashes well.", 'verifiedPurchase' => true ] )
        ->and( $reviews['reviews'][0]['date'] )->toStartWith( '2026-03-04' )
        ->and( $reviews['canReview'] )->toBeTrue()
        ->and( $reviews['guest'] )->toBeTrue()
        ->and( $reviews['honeypotName'] )->toBe( ReviewService::honeypotField() )
        ->and( $reviews['submitUrl'] )->toBe( '/shop/products/' . $product->slug . '/reviews' );
} );

it( 'filters to one rating, ignoring a bad one from the query string', function ( mixed $rating, ?int $expected ): void {
    $product = makeProduct();
    approvedReview( $product, 5, [ 'author_name' => 'Five Star Fan' ] );
    approvedReview( $product, 1, [ 'author_name' => 'One Star Critic' ] );

    $reviews = reviewsOf( $product, [ 'review-rating' => $rating ] );

    expect( $reviews['ratingFilter'] )->toBe( $expected )
        ->and( array_column( $reviews['reviews'], 'author' ) )->toBe( 1 === $expected ? [ 'One Star Critic' ] : [ 'One Star Critic', 'Five Star Fan' ] );
} )->with( [
    'one star'     => [ 1, 1 ],
    'out of range' => [ 7, null ],
    'not a number' => [ 'abc', null ],
    'array'        => [ [ 1 ], null ],
] );

it( 'paginates the reviews', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.reviews.per_page', 2 );

    $product = makeProduct();

    foreach ( [ 'Oldest', 'Middle', 'Newest' ] as $i => $name ) {
        approvedReview( $product, 4, [ 'author_name' => $name, 'approved_at' => now()->subDays( 3 - $i ) ] );
    }

    expect( array_column( reviewsOf( $product )['reviews'], 'author' ) )->toBe( [ 'Newest', 'Middle' ] )
        ->and( reviewsOf( $product )['pagination'] )->toMatchArray( [ 'currentPage' => 1, 'lastPage' => 2, 'total' => 3, 'pageName' => 'reviews-page' ] )
        ->and( array_column( reviewsOf( $product, [ 'reviews-page' => 2 ] )['reviews'], 'author' ) )->toBe( [ 'Oldest' ] )
        ->and( reviewsOf( $product, [ 'reviews-page' => 'x' ] )['pagination']['currentPage'] )->toBe( 1 );
} );

it( 'lets a guest submit a review that waits for moderation', function (): void {
    $product = makeProduct();

    submitReview( $product, [ 'rating' => 4, 'title' => '<b>Great</b> mug', 'body' => 'Keeps tea hot.', 'author_name' => 'Dee', 'author_email' => 'DEE@Example.test' ] )
        ->assertSessionHasNoErrors();

    $review = ProductReview::query()->sole();

    expect( $review->status )->toBe( ProductReview::STATUS_PENDING )
        ->and( $review->author_email )->toBe( 'dee@example.test' )
        ->and( $review->title )->toBe( '<b>Great</b> mug' );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'feedback.reviewSubmitted', [ 'published' => false ] ) );
} );

it( 'marks a buyer\'s review as a verified purchase and doesn\'t ask them for a name', function (): void {
    $user     = makeUser();
    $product  = makeProduct();
    $customer = buyerOf( $user, $product );

    $this->actingAs( $user );

    expect( reviewsOf( $product )['guest'] )->toBeFalse();

    submitReview( $product, [ 'rating' => 5 ] )->assertSessionHasNoErrors();

    $review = ProductReview::query()->sole();

    expect( $review->customer_id )->toBe( $customer->id )
        ->and( $review->is_verified_purchase )->toBeTrue();
} );

it( 'creates the customer for a signed-in shopper who has none yet', function (): void {
    $user = makeUser();

    $this->actingAs( $user );

    submitReview( makeProduct(), [ 'rating' => 3 ] )->assertSessionHasNoErrors();

    expect( ProductReview::query()->sole()->customer_id )->toBe( Customer::forUser( $user )?->id )->not->toBeNull();
} );

it( 'says when the review is published straight away', function (): void {
    $this->app->bind( ArtisanPackUI\Ecommerce\Contracts\ReviewModerator::class, static fn () => new class implements ArtisanPackUI\Ecommerce\Contracts\ReviewModerator {
        public function key(): string
        {
            return 'test';
        }

        public function moderate( ProductReview $review ): string
        {
            return 'approve';
        }
    } );

    $product = makeProduct();

    submitReview( $product, [ 'rating' => 5, 'author_name' => 'Eve', 'author_email' => 'eve@example.test' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'feedback.reviewSubmitted', [ 'published' => true ] ) );
} );

it( 'validates the form', function ( array $input, string $field, string $message ): void {
    submitReview( makeProduct(), [ 'rating' => 4, 'author_name' => 'Dee', 'author_email' => 'dee@example.test', ...$input ] )
        ->assertSessionHasErrors( [ $field => $message ] );

    expect( ProductReview::query()->count() )->toBe( 0 );
} )->with( [
    'no rating'      => [ [ 'rating' => null ], 'rating', 'Choose a rating.' ],
    'rating too big' => [ [ 'rating' => 6 ], 'rating', 'Choose a rating from 1 to 5 stars.' ],
    'no name'        => [ [ 'author_name' => '' ], 'author_name', 'Enter your name.' ],
    'bad email'      => [ [ 'author_email' => 'nope' ], 'author_email', 'Enter a valid email address.' ],
    'long title'     => [ [ 'title' => str_repeat( 'a', 256 ) ], 'title', 'Keep the title under 255 characters.' ],
] );

it( 'files a honeypot submission as spam but thanks the sender as usual', function (): void {
    $product = makeProduct();

    submitReview( $product, [ 'rating' => 5, 'author_name' => 'Bot', 'author_email' => 'bot@example.test', ReviewService::honeypotField() => 'https://spam.example' ] )
        ->assertSessionHasNoErrors();

    expect( ProductReview::query()->sole()->status )->toBe( ProductReview::STATUS_SPAM );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'feedback.reviewSubmitted', [ 'published' => false ] ) );
} );

it( 'explains why a shopper can\'t review, and refuses their submission', function ( Closure $arrange, string $message ): void {
    $product = makeProduct();
    $user    = $arrange( $product );

    if ( null !== $user ) {
        $this->actingAs( $user );
    }

    $reviews = reviewsOf( $product );

    expect( $reviews['canReview'] )->toBeFalse()->and( $reviews['reason'] )->toBe( $message );

    $count = ProductReview::query()->count();

    submitReview( $product, [ 'rating' => 4, 'author_name' => 'Dee', 'author_email' => 'dee@example.test' ] )
        ->assertSessionHasErrors( [ 'review' => $message ] );

    expect( ProductReview::query()->count() )->toBe( $count );
} )->with( [
    'guests not allowed' => [ function (): ?User {
        config()->set( 'artisanpack.ecommerce.reviews.allow_guests', false );

        return null;
    }, 'Sign in to review this product.' ],
    'already reviewed'   => [ function ( Product $product ): User {
        $user     = makeUser();
        $customer = app( CustomerService::class )->customerForUser( $user, true );
        ProductReview::factory()->create( [ 'product_id' => $product->id, 'customer_id' => $customer->id ] );

        return $user;
    }, 'You\'ve already reviewed this product.' ],
    'purchase required'  => [ function (): User {
        config()->set( 'artisanpack.ecommerce.reviews.require_purchase', true );

        return makeUser();
    }, 'Only customers who bought this product can review it.' ],
] );

it( 'keeps text after a < and drops control characters', function (): void {
    submitReview( makeProduct(), [ 'rating' => 5, 'title' => "  Love it <3\x07 ", 'body' => "Love it <3 \u{2014} fits well\x00", 'author_name' => "Dee\x1F", 'author_email' => 'dee@example.test' ] )
        ->assertSessionHasNoErrors();

    $review = ProductReview::query()->sole();

    expect( $review->title )->toBe( 'Love it <3' )
        ->and( $review->body )->toBe( "Love it <3 \u{2014} fits well" )
        ->and( $review->author_name )->toBe( 'Dee' );
} );

it( 'says a signed-in shopper whose email belongs to an unclaimed customer must verify it', function (): void {
    $user = makeUser();
    Customer::factory()->create( [ 'user_id' => null, 'email' => $user->email ] );

    $unverified = new class extends User implements Illuminate\Contracts\Auth\MustVerifyEmail {
        use Illuminate\Auth\MustVerifyEmail;
    };
    $unverified->setRawAttributes( $user->getAttributes(), true );
    $unverified->exists = true;

    $this->actingAs( $unverified );

    expect( reviewsOf( makeProduct() )['reason'] )->toBe( 'Verify your email address to review this product.' );
} );

it( 'links guests to the host\'s sign-in page when they must sign in', function (): void {
    config()->set( 'artisanpack.ecommerce.reviews.allow_guests', false );

    Route::get( '/login', static fn (): string => 'login' )->name( 'login' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    expect( reviewsOf( makeProduct() )['loginUrl'] )->toBe( url( '/login' ) );
} );

it( 'says so when a filter aborts the submission', function (): void {
    addFilter( 'ap.ecommerce.review.submitting', static fn (): bool => false );

    submitReview( makeProduct(), [ 'rating' => 4, 'author_name' => 'Dee', 'author_email' => 'dee@example.test' ] )
        ->assertSessionHasErrors( [ 'review' => 'Your review could not be submitted. Please try again later.' ] );
} );

it( 'rate limits submissions', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.review.submit.per_ip', 1 );
    config()->set( 'artisanpack.ecommerce.reviews.allow_multiple', true );

    $product = makeProduct();

    foreach ( [ 1, 2 ] as $attempt ) {
        submitReview( $product, [ 'rating' => 4, 'author_name' => 'Dee', 'author_email' => 'dee@example.test' ] );
    }

    expect( ProductReview::query()->count() )->toBe( 1 );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts.0.title', 'Slow down' ) );
} );

it( 'is a 404 for a hidden product', function (): void {
    submitReview( Product::factory()->draft()->create(), [ 'rating' => 4, 'author_name' => 'Dee', 'author_email' => 'dee@example.test' ] )->assertNotFound();
} );

it( 'is a 404 when the reviews section is removed with the product.sections filter', function (): void {
    $product = makeProduct();

    addFilter( 'ap.ecommerceStorefrontInertia.product.sections', static function ( array $sections ): array {
        unset( $sections['reviews'] );

        return $sections;
    } );

    try {
        submitReview( $product, [ 'rating' => 4, 'author_name' => 'Dee', 'author_email' => 'dee@example.test' ] )->assertNotFound();
    } finally {
        removeAllFilters( 'ap.ecommerceStorefrontInertia.product.sections' );
    }

    expect( ProductReview::query()->count() )->toBe( 0 );
} );

it( 'refuses an ineligible shopper before checking the fields', function (): void {
    config()->set( 'artisanpack.ecommerce.reviews.allow_guests', false );

    submitReview( makeProduct(), [] )
        ->assertSessionHasErrors( [ 'review' => 'Sign in to review this product.' ] )
        ->assertSessionDoesntHaveErrors( [ 'rating', 'author_name', 'author_email' ] );
} );

it( 'answers a hidden product with a 404 even when the fields are missing', function (): void {
    submitReview( Product::factory()->draft()->create(), [] )->assertNotFound();
} );

it( 'files an array in the honeypot as spam instead of failing', function (): void {
    submitReview( makeProduct(), [ 'rating' => 4, 'author_name' => 'Dee', 'author_email' => 'dee@example.test', ReviewService::honeypotField() => [ 'x' ] ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect( ProductReview::query()->sole()->status )->not->toBe( 'approved' );
} );
