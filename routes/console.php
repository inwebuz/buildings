<?php

use App\Services\Sales\DealService;
use App\Services\Sales\ExchangeRateService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;

Artisan::command('reservations:expire', function (DealService $deals): void {
    $this->info('Снято броней: '.$deals->expireOverdue());
})->purpose('Возвращает в продажу помещения с истёкшей бронью');

Schedule::command('reservations:expire')->everyMinute()->withoutOverlapping();

Artisan::command('rates:fetch', function (ExchangeRateService $rates): int {
    try {
        $rate = $rates->fetch();
    } catch (ValidationException $exception) {
        $this->error($exception->getMessage());

        return 1;
    }
    $this->info($rate->date->format('d.m.Y').': '.$rate->formatted());

    return 0;
})->purpose('Загружает курс доллара с сайта Центрального банка');

// Several times a day: the bank publishes at different hours, and a repeat changes nothing.
Schedule::command('rates:fetch')->cron('10 9,13,17 * * *')->withoutOverlapping();
