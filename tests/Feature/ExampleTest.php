<?php

test('home redirects to the admin panel', function () {
    $this->get(route('home'))->assertRedirect('/admin');
});
