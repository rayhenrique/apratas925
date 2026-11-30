<?php

use App\Services\StorefrontAudience;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('orders:expire-reservations')
    ->everyMinute()
    ->withoutOverlapping(5);

Artisan::command('audience:prune', function (StorefrontAudience $audience) {
    $this->info('Totais diários expirados removidos: '.$audience->prune());
})->purpose('Remove agregados de audiência fora do prazo de retenção');

Schedule::command('audience:prune')
    ->dailyAt('03:20')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(10);
