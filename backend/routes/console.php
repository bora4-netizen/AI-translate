<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('linguaai:purge-expired')->dailyAt('03:15')->withoutOverlapping();
