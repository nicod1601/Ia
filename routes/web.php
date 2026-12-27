<?php

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ChatController::class, 'index'])->name('chat');

// Limite de 20 messages par minute et par visiteur.
Route::post('/chat', [ChatController::class, 'send'])->middleware('throttle:20,1')->name('chat.send');
