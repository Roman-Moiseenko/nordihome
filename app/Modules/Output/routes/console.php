<?php

//use Illuminate\Support\Facades\Artisan;

/*Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');*/



// Ночное пересоздание всех фидов и yandex-market через очередь.
Schedule::command('output:feeds-rebuild')
    ->dailyAt('00:30');
