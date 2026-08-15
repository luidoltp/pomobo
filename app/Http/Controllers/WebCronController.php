<?php

namespace App\Http\Controllers;

use App\Services\RecurringTransactionService;
use App\Services\TransactionLockService;
use App\Services\WebCronKeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebCronController extends Controller
{
    public function __invoke(
        Request $request,
        WebCronKeyService $keys,
        RecurringTransactionService $recurring,
        TransactionLockService $locks,
    ): JsonResponse {
        abort_unless(defined('POMOBO_WEB_CRON_ENTRY') && POMOBO_WEB_CRON_ENTRY === true, 404);

        $key = $request->query('key');
        abort_unless($keys->matches(is_string($key) ? $key : null), 404);

        return response()->json([
            'status' => 'ok',
            'processed' => $recurring->runDue(),
            'locked' => $locks->lockAllDue(),
        ])->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
