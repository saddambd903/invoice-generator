<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Money received later against an invoice. The invoice keeps its number and its total;
 * each payment gets its own receipt number and lowers what is due.
 */
class PaymentController extends Controller
{
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);

        if (! $invoice->canTakePayment()) {
            return redirect()->route('invoices.show', $invoice)->withErrors(['payment' => $invoice->isDraft()
                ? 'Mark this invoice as final before recording payments. While it is a draft, just edit "Now pay".'
                : "Invoice {$invoice->number} is fully paid."]);
        }

        $data = $request->validateWithBag('payment', [
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.(float) $invoice->due],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['nullable', Rule::in(Payment::METHODS)],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.max' => 'That is more than is due on this invoice ('.$invoice->money($invoice->due).').',
            'amount.gt' => 'Enter the amount received.',
            'paid_on.before_or_equal' => 'The payment date cannot be in the future.',
        ]);

        $payment = DB::transaction(function () use ($request, $invoice, $data) {
            $user = $request->user();
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->first(); // one receipt number at a time

            $payment = $user->payments()->create([
                'invoice_id' => $invoice->id,
                'receipt_number' => $user->nextReceiptNumber(),
                'paid_on' => $data['paid_on'],
                'amount' => round((float) $data['amount'], 2),
                'method' => $data['method'] ?? null,
                'note' => $data['note'] ?? null,
            ]);
            $invoice->refreshPayments();

            return $payment;
        });

        return redirect()->route('invoices.show', $invoice)->with('status', sprintf(
            'Payment %s of %s recorded. Due now %s.',
            $payment->receipt_number, $invoice->money($payment->amount), $invoice->money($invoice->due),
        ));
    }

    /** Printable receipt for one payment. */
    public function show(Request $request, Payment $payment): View
    {
        abort_unless($payment->user_id === $request->user()->id || $request->user()->isSuperAdmin(), 403);
        $payment->load('invoice.user', 'invoice.vendor', 'invoice.payments');

        return view('payments.show', ['payment' => $payment, 'invoice' => $payment->invoice]);
    }

    /** Undo a payment entered by mistake (only shortly after it was recorded). */
    public function destroy(Request $request, Payment $payment): RedirectResponse
    {
        abort_unless($payment->user_id === $request->user()->id, 403);
        $invoice = $payment->invoice;

        if (! $payment->isDeletable()) {
            return redirect()->route('invoices.show', $invoice)->withErrors(['payment' => sprintf(
                'Payment %s can no longer be deleted (payments can only be deleted within %d days of being recorded).',
                $payment->receipt_number, Payment::DELETE_WITHIN_DAYS,
            )]);
        }

        DB::transaction(function () use ($payment, $invoice) {
            $payment->delete();
            $invoice->refreshPayments();
        });

        return redirect()->route('invoices.show', $invoice)->with('status', "Payment {$payment->receipt_number} deleted.");
    }
}
