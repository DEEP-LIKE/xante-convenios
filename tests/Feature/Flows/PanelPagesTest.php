<?php

require_once __DIR__.'/helpers.php';

dataset('panel pages', [
    '/admin', '/admin/agreements', '/admin/clients', '/admin/properties', '/admin/properties/create',
    '/admin/wizards', '/admin/convenios/crear', '/admin/quote-calculator', '/admin/quote-validations',
    '/admin/quote-authorizations', '/admin/final-price-authorizations', '/admin/state-bank-accounts',
    '/admin/state-bank-accounts/create', '/admin/state-commission-rates', '/admin/state-commission-rates/create',
    '/admin/users', '/admin/users/create', '/admin/configuration-calculator/configuration-calculators',
]);

test('gerencia can open every panel page', function (string $url) {
    $user = staff('gerencia');
    agreementFor($user);

    $this->actingAs($user)->get($url)->assertOk();
})->with('panel pages');

test('each role reaches the pages of its daily work', function (string $role, string $url) {
    $user = staff($role);
    agreementFor($user);

    $this->actingAs($user)->get($url)->assertOk();
})->with(['ejecutivo', 'coordinador_fi'])->with([
    '/admin', '/admin/wizards', '/admin/convenios/crear', '/admin/quote-calculator', '/admin/quote-authorizations',
]);

test('ejecutivo cannot manage users', function () {
    $this->actingAs(staff('ejecutivo'))->get('/admin/users')->assertForbidden();
});
