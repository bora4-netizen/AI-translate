<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(base_path('routes/api_v1.php'));

Route::fallback(function () {
    return response()->json([
        'success' => false,
        'error' => [
            'code' => 'not_found',
            'message' => 'The requested API endpoint was not found.',
        ],
    ], 404);
});
