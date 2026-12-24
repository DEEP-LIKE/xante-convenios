<?php

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Support\Facades\DB;

afterEach(function () {
    DB::prohibitDestructiveCommands(false);
    SeedCommand::prohibit(false);
});

test('destructive database commands are blocked outside of tests', function (string $environment, string $command) {
    User::factory()->create();

    $this->app['env'] = $environment;
    (new AppServiceProvider($this->app))->boot();

    $this->artisan($command, ['--force' => true])->assertFailed();

    $this->assertDatabaseCount('users', 1);
})->with(['production', 'local'])->with([
    'migrate:fresh',
    'migrate:refresh',
    'migrate:reset',
    'migrate:rollback',
    'db:wipe',
    'db:seed',
]);
