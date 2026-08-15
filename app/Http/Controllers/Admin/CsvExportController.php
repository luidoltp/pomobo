<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Transaction;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvExportController extends Controller
{
    public function __invoke(Account $account): StreamedResponse
    {
        return response()->streamDownload(function () use ($account): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Datum', 'Typ', 'Betrag', 'Waehrung', 'Notiz', 'Ersteller', 'Quelle'], ';');
            $account->transactions()->with('creator')->orderBy('occurred_at')->chunkById(500, function ($transactions) use ($output, $account): void {
                foreach ($transactions as $transaction) {
                    /** @var Transaction $transaction */
                    fputcsv($output, [
                        $transaction->occurred_at->format('Y-m-d H:i:s'), $transaction->type,
                        number_format($transaction->effectiveAmountMinor() / 100, 2, ',', ''), $account->currency,
                        $transaction->effectiveNote(), $transaction->creatorLabel(), $transaction->source,
                    ], ';');
                }
            });
            fclose($output);
        }, 'pomobo-account-'.$account->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
