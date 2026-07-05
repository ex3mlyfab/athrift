<?php

use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('portal.dashboard'));
    $response->assertRedirect(route('portal.login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('portal.dashboard'));
    $response->assertOk();
});
