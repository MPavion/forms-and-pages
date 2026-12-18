<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('forms:remind')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('forms:tidy-files')->dailyAt('03:10')->timezone('Europe/London');
Schedule::command('reports:catch-up')->everyFifteenMinutes()->withoutOverlapping();
