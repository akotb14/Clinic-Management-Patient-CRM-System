<?php

use App\Http\Controllers\AuditEventController;
use Illuminate\Support\Facades\Route;

/*
| The audit trail is read-only by design: it exposes an index and nothing that
| could write to it. Rows are written by the service layer, inside the same
| transaction as the change they describe.
*/
Route::get('/audit', [AuditEventController::class, 'index'])->name('audit.index');
