<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * @return array{endpoint: string, keys: array{p256dh: string, auth: string}}
 */
function pushPayload(string $endpoint = 'https://push.example.test/sub/abc'): array
{
    return [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => 'BPublicKeyMaterialForTests',
            'auth' => 'AuthTokenForTests',
        ],
    ];
}

it('redirects guests away from the push subscription endpoints', function () {
    $this->post(route('portal.push.subscriptions.store'), pushPayload())
        ->assertRedirect(route('portal.login'));

    $this->delete(route('portal.push.subscriptions.destroy'), pushPayload())
        ->assertRedirect(route('portal.login'));
});

it('rejects a subscription payload without endpoint keys', function () {
    $member = User::factory()->create();

    $this->actingAs($member)
        ->postJson(route('portal.push.subscriptions.store'), [
            'endpoint' => 'https://push.example.test/sub/abc',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['keys.p256dh', 'keys.auth']);

    expect(DB::table('push_subscriptions')->count())->toBe(0);
});

it('stores one subscription per endpoint and refreshes the keys on resubscribe', function () {
    $member = User::factory()->create();

    $this->actingAs($member)
        ->postJson(route('portal.push.subscriptions.store'), pushPayload())
        ->assertCreated();

    $payload = pushPayload();
    $payload['keys']['p256dh'] = 'BRotatedPublicKey';

    $this->actingAs($member)
        ->postJson(route('portal.push.subscriptions.store'), $payload)
        ->assertCreated();

    $rows = DB::table('push_subscriptions')->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->subscribable_id)->toBe($member->id)
        ->and($rows->first()->public_key)->toBe('BRotatedPublicKey');
});

it('moves an endpoint to the member who re-subscribes it', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    $this->actingAs($first)
        ->postJson(route('portal.push.subscriptions.store'), pushPayload())
        ->assertCreated();

    $this->actingAs($second)
        ->postJson(route('portal.push.subscriptions.store'), pushPayload())
        ->assertCreated();

    $rows = DB::table('push_subscriptions')->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->subscribable_id)->toBe($second->id);
});

it('deletes only the caller subscription for the given endpoint', function () {
    $member = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($member)
        ->postJson(route('portal.push.subscriptions.store'), pushPayload('https://push.example.test/sub/member'))
        ->assertCreated();

    $this->actingAs($other)
        ->postJson(route('portal.push.subscriptions.store'), pushPayload('https://push.example.test/sub/other'))
        ->assertCreated();

    $this->actingAs($member)
        ->deleteJson(route('portal.push.subscriptions.destroy'), [
            'endpoint' => 'https://push.example.test/sub/member',
        ])
        ->assertSuccessful();

    expect(DB::table('push_subscriptions')->pluck('endpoint')->all())
        ->toBe(['https://push.example.test/sub/other']);
});

it('shares the VAPID public key with the member settings page', function () {
    $this->withoutVite();

    config(['webpush.vapid.public_key' => 'test-vapid-public-key']);

    $member = User::factory()->create();

    $this->actingAs($member)
        ->get(route('profile.edit'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('settings/profile')
            ->where('vapid_public_key', 'test-vapid-public-key'));
});
