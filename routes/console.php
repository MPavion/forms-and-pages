<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('forms:remind')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('forms:tidy-files')->dailyAt('03:10')->timezone('Europe/London');
Schedule::command('reports:catch-up')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('sites:sync-branding')->dailyAt('03:40')->timezone('Europe/London');
Schedule::command('forms:delete-old-entries')->dailyAt('03:30')->timezone('Europe/London')->withoutOverlapping();
Schedule::command('forms:tidy-remembered')->dailyAt('03:20')->timezone('Europe/London');
