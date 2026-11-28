<?php

declare(strict_types=1);

use App\Models\LandingPage;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\LandingPageSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  list<string>  $permissions
 */
function landingAdminWithPermissions(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'landing_'.Str::lower(Str::random(10)),
        'label' => 'Landing page test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::firstOrCreate(
            ['name' => $name],
            ['module' => Str::before($name, '.'), 'label' => $name],
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }

    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

it('renders the public landing page with shipped defaults when nothing is stored', function () {
    expect(LandingPage::query()->count())->toBe(0);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('landing')
            ->where('landing.hero_headline', 'Grow your money with a cooperative that works for you')
            ->has('landing.stats', 4)
            ->has('landing.features', 6)
            ->has('landing.faqs', 5));
});

it('renders saved landing content on the public page', function () {
    LandingPage::create([
        'meta_title' => 'Custom title',
        'hero_headline' => 'Custom headline from admin',
        'hero_subheadline' => 'Custom subheadline',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('landing')
            ->where('landing.meta_title', 'Custom title')
            ->where('landing.hero_headline', 'Custom headline from admin')
            ->where('landing.hero_subheadline', 'Custom subheadline'));
});

it('shows the landing editor to admins with settings.view', function () {
    $denied = User::factory()->admin()->create();

    $this->actingAs($denied, 'admin')
        ->get(route('admin.landing.edit'))
        ->assertForbidden();

    $admin = landingAdminWithPermissions(['settings.view']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.landing.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/landing/edit')
            ->where('landing.hero_headline', LandingPage::current()->hero_headline));
});

it('updates the landing page content for admins with settings.edit', function () {
    $admin = landingAdminWithPermissions(['settings.edit']);

    $payload = [
        'meta_title' => 'Updated title',
        'hero_headline' => 'Save smarter together',
        'primary_cta_label' => 'Join now',
        'primary_cta_url' => '/register',
        'stats' => [['value' => '500+', 'label' => 'Members']],
        'features' => [[
            'icon' => 'wallet',
            'title' => 'Wallet',
            'description' => 'Balances in one place.',
        ]],
        'steps' => [['title' => 'Sign up', 'description' => 'Create an account.']],
        'testimonials' => [['quote' => 'Great.', 'name' => 'Ada', 'role' => 'Member']],
        'faqs' => [['question' => 'Who can join?', 'answer' => 'Members.']],
        'contact_email' => 'hello@example.com',
    ];

    $this->actingAs($admin, 'admin')
        ->post(route('admin.landing.update'), $payload)
        ->assertRedirect();

    $landing = LandingPage::current();

    expect($landing->hero_headline)->toBe('Save smarter together')
        ->and($landing->meta_title)->toBe('Updated title')
        ->and($landing->stats)->toBe([['value' => '500+', 'label' => 'Members']])
        ->and($landing->features)->toBe([[
            'icon' => 'wallet',
            'title' => 'Wallet',
            'description' => 'Balances in one place.',
        ]])
        ->and($landing->contact_email)->toBe('hello@example.com');

    $this->get('/')->assertInertia(
        fn (Assert $page) => $page->where('landing.hero_headline', 'Save smarter together'),
    );

    $this->actingAs($admin, 'admin')
        ->post(route('admin.landing.update'), $payload)
        ->assertRedirect();

    expect(LandingPage::query()->count())->toBe(1);
});

it('forbids landing updates without settings.edit', function () {
    $admin = landingAdminWithPermissions(['settings.view']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.landing.update'), [
            'hero_headline' => 'Nope',
            'primary_cta_label' => 'No',
            'primary_cta_url' => '/',
        ])
        ->assertForbidden();

    expect(LandingPage::query()->count())->toBe(0);
});

it('validates landing page input', function () {
    $admin = landingAdminWithPermissions(['settings.edit']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.landing.update'), [
            'hero_headline' => '',
            'primary_cta_label' => '',
            'primary_cta_url' => '',
            'features' => [['icon' => 'invalid-icon', 'title' => '', 'description' => '']],
            'secondary_cta_url' => 'javascript:alert(1)',
            'contact_email' => 'not-an-email',
        ])
        ->assertSessionHasErrors([
            'hero_headline',
            'primary_cta_label',
            'primary_cta_url',
            'features.0.icon',
            'features.0.title',
            'features.0.description',
            'secondary_cta_url',
            'contact_email',
        ]);

    expect(LandingPage::query()->count())->toBe(0);
});

it('seeds the landing page only once', function () {
    $this->seed(LandingPageSeeder::class);
    $this->seed(LandingPageSeeder::class);

    expect(LandingPage::query()->count())->toBe(1);
});
