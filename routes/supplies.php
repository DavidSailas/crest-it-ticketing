<?php

use App\Http\Controllers\Admin\SupplyController;
use App\Http\Controllers\Admin\SupplyRequestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| IT Supplies
|--------------------------------------------------------------------------
| Everyone    — view, and REQUEST items (a department head approves it, then it becomes a ticket).
|               IT Support asks the same way: nothing leaves stock without a request.
| Rule        — nobody issues their own request: another IT member (or an admin) hands it over.
| Dept. heads — staff accounts flagged as head; approve or decline every request
| IT Support  — view, add, edit, stock IN and stock-take counts (stock OUT is admin only)
| Admin       — everything, including delete
|
| Included from routes/web.php with: require __DIR__.'/supplies.php';
*/
Route::middleware(['auth', 'account.active', 'track.seen'])->group(function () {

    // Add / edit / adjust stock — IT Support + Admin.
    // Declared before the {supply} routes so "create" isn't read as an id.
    Route::middleware('role:it_support,admin')->group(function () {
        Route::get('/supplies/create', [SupplyController::class, 'create'])->name('supplies.create');
        Route::post('/supplies', [SupplyController::class, 'store'])->name('supplies.store');
        Route::get('/supplies/{supply}/edit', [SupplyController::class, 'edit'])->name('supplies.edit');
        Route::put('/supplies/{supply}', [SupplyController::class, 'update'])->name('supplies.update');
        Route::post('/supplies/{supply}/adjust', [SupplyController::class, 'adjust'])->name('supplies.adjust');
    });

    // Staff ask for an item. It becomes a ticket for IT Support, and the stock is
    // taken out automatically when that ticket is Resolved.
    Route::middleware('role:staff,it_support,admin')->post('/supplies/{supply}/request', [SupplyRequestController::class, 'store'])
        ->name('supplies.request');

    // One request for several items at once (e.g. all four printer inks): one approval, one ticket.
    Route::middleware('role:staff,it_support,admin')->post('/supplies/request', [SupplyRequestController::class, 'storeBatch'])
        ->name('supplies.request.batch');

    // Department heads approve or decline requests; the requester can withdraw one that is still waiting.
    // (Heads are staff accounts; admins can approve too. The controller double-checks who may approve.)
    Route::middleware('role:staff,it_support,admin')->group(function () {
        Route::post('/supplies/requests/{supplyRequest}/approve', [SupplyRequestController::class, 'approve'])->name('supplies.requests.approve');
        Route::post('/supplies/requests/{supplyRequest}/decline', [SupplyRequestController::class, 'decline'])->name('supplies.requests.decline');
        Route::post('/supplies/requests/{supplyRequest}/cancel', [SupplyRequestController::class, 'cancel'])->name('supplies.requests.cancel');
    });

    // View — everyone who can sign in.
    Route::middleware('role:staff,it_support,admin')->group(function () {
        Route::get('/supplies', [SupplyController::class, 'index'])->name('supplies.index');
        // Before {supply}, so "requests" isn't read as an item id.
        Route::get('/supplies/requests', [SupplyRequestController::class, 'index'])->name('supplies.requests');
        Route::get('/supplies/{supply}', [SupplyController::class, 'show'])->name('supplies.show');
    });

    // Delete — Admin only.
    Route::middleware('role:admin')->delete('/admin/supplies/{supply}', [SupplyController::class, 'destroy'])
        ->name('admin.supplies.destroy');
});
