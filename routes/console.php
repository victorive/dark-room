<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('generations:reconcile')->everyMinute()->withoutOverlapping(5);

Schedule::command('ledger:verify')->dailyAt('03:00')->withoutOverlapping();
