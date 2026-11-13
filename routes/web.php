<?php

use App\Livewire\ProviderSearch;
use Illuminate\Support\Facades\Route;

// A full-page Livewire component owns both the initial GET and subsequent UI actions.
// The web middleware supplies sessions and CSRF protection; no public CMS proxy is exposed.
Route::get('/', ProviderSearch::class)->name('providers.search');
