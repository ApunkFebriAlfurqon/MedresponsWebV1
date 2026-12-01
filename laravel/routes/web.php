<?php

use App\Models\Program;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/programs', function () {
    return view('programs', [
        'programs' => Program::query()->orderBy('id')->get(),
    ]);
})->name('programs.index');
