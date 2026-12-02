<?php

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;

Route::get('/version', fn () => ['laravel' => Application::VERSION]);
