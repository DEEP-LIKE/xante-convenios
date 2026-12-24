<?php

use App\Models\User;
use Livewire\Volt\Volt;

test('profile page is displayed without the delete account option', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('delete-user-button');
});

test('user can update their name', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Volt::test('settings.profile')
        ->set('name', 'Test User')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->name)->toEqual('Test User');
});

test('user cannot change their own email to gain panel access', function () {
    $user = User::factory()->create(['email' => 'externo@example.com']);

    $this->actingAs($user);

    Volt::test('settings.profile')
        ->set('email', 'inventado@xante.com')
        ->call('updateProfileInformation');

    $user->refresh();

    expect($user->email)->toEqual('externo@example.com');
    expect($user->email_verified_at)->not->toBeNull();
    $this->get('/admin')->assertForbidden();
});
