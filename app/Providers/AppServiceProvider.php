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
        app()->setLocale(config('app.locale'));
        Carbon::setLocale(config('app.locale'));

        // O Livewire troca o locale do app a cada interação (wire:click, etc.)
        // via app()->setLocale() na hidratação do componente. Este app só tem
        // um idioma, então força de volta pra config('app.locale') sempre que
        // isso acontecer -- sem isso, diffForHumans() podia voltar a aparecer
        // em inglês depois da primeira interação com um componente Livewire.
        Event::listen(LocaleUpdated::class, function () {
            Carbon::setLocale(config('app.locale'));
        });
    }
}
