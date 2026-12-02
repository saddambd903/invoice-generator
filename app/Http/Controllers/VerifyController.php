<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Response;

/**
 * Public "is this invoice / receipt real?" page, opened by scanning the QR code on the document.
 * No login needed. It shows the true figures from the database so they can be compared with the paper,
 * and only the client's name (never their phone, email or address).
 */
class VerifyController extends Controller
{
    public function show(string $token): Response
    {
        $invoice = Invoice::with('user', 'items', 'payments')->where('verify_token', $token)->first();
        $payment = $invoice ? null : Payment::with('invoice.user', 'invoice.payments')->where('verify_token', $token)->first();

        $view = match (true) {
            $invoice !== null => view('verify.invoice', ['invoice' => $invoice]),
            $payment !== null => view('verify.payment', ['payment' => $payment, 'invoice' => $payment->invoice]),
            default => view('verify.not-found'),
        };

        return response($view, $invoice || $payment ? 200 : 404)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }
}
