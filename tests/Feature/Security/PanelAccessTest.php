<?php

use App\Models\User;

test('existing users without a verified email keep their panel access', function (string $role) {
    $user = User::factory()->unverified()->create([
        'email' => "{$role}@xante.com",
        'role' => $role,
    ]);

    $this->actingAs($user)->get('/admin')->assertOk();
})->with(['ejecutivo', 'coordinador_fi', 'gerencia']);

test('gerencia can still open the user creation screen', function () {
    $user = User::factory()->create(['email' => 'g@xante.com', 'role' => 'gerencia']);

    $this->actingAs($user)->get('/admin/users/create')->assertOk();
});
