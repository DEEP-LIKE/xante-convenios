<?php

namespace App\Providers;

use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Forzar idioma español en toda la aplicación
        App::setLocale('es');

        $this->protectDatabase();

        // Enviar copia oculta de todos los correos para monitoreo
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Mail\Events\MessageSending::class,
            function (\Illuminate\Mail\Events\MessageSending $event) {
                $event->message->addBcc('juancarlos.ruiz@carbono.mx');
            }
        );
    }

    /**
     * Bloquea los comandos que borran, revierten o repueblan la base de datos
     * (migrate:fresh, migrate:refresh, migrate:reset, migrate:rollback, db:wipe
     * y db:seed), sin depender de que APP_ENV esté bien configurado.
     *
     * Solo se permiten en las pruebas automáticas o con ALLOW_DESTRUCTIVE_DB=true,
     * que nunca debe usarse en producción.
     */
    private function protectDatabase(): void
    {
        $prohibit = ! $this->app->environment('testing')
            && ! config('database.allow_destructive_commands');

        DB::prohibitDestructiveCommands($prohibit);
        SeedCommand::prohibit($prohibit);
    }
}
