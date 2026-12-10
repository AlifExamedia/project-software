<?php

namespace App\Providers;

use App\Services\Herd\HerdProjects;
use App\Services\Herd\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();
        $this->configureRouteBindings();
    }

    /**
     * {project} is a Herd site name; {terminal} is a terminal id.
     */
    protected function configureRouteBindings(): void
    {
        Route::pattern('terminal', '[0-9a-z]{26}');

        Route::bind('project', function (string $name): Project {
            $project = $this->app->make(HerdProjects::class)->find($name);

            abort_if($project === null, 404, 'That project is no longer in Herd.');

            return $project;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
