<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('billing:aggregate-daily')->dailyAt('00:30');
Schedule::command('billing:generate-invoices')->monthlyOn(1, '01:15');
Schedule::command('billing:generate-invoices --cycle=yearly')->yearlyOn(1, 1, '02:00');
