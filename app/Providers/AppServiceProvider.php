<?php

namespace App\Providers;
use Carbon\Carbon;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Support\Facades\Event;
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
        Carbon::setLocale(config('app.locale'));

        // O Livewire troca o locale do app a cada interação (wire:click, etc.)
        // via app()->setLocale() na hidratação do componente, mas isso não
        // sincroniza o Carbon sozinho -- sem isso, diffForHumans() volta a
        // aparecer em inglês depois da primeira interação com um componente.
        Event::listen(LocaleUpdated::class, function (LocaleUpdated $event) {
            Carbon::setLocale($event->locale);
        });
    }
}
