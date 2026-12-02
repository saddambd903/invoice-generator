<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    /** Vendor owes 50,000 and pays 15,000 with the invoice. */
    private function invoice(User $user, array $extra = []): Invoice
    {
        $this->actingAs($user)->post(route('invoices.store'), array_merge([
            'type' => 'onetime', 'number' => 'INV-1', 'invoice_date' => now()->toDateString(), 'currency' => 'BDT',
            'vendor' => ['name' => 'Vendor A'],
            'items' => [['description' => 'Job', 'quantity' => 1, 'unit_price' => 50000]],
            'before_pay' => 0, 'now_pay' => 15000,
        ], $extra));

        return Invoice::where('number', $extra['number'] ?? 'INV-1')->firstOrFail();
    }

    public function test_second_payment_goes_on_the_same_invoice_and_totals_stay_correct(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoice($user);
        $this->assertSame('35000.00', $invoice->due);

        $this->actingAs($user)->post(route('payments.store', $invoice), [
            'amount' => 20000, 'paid_on' => now()->toDateString(), 'method' => 'bKash',
        ])->assertRedirect(route('invoices.show', $invoice))->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('INV-1', $invoice->number);
        $this->assertSame('20000.00', $invoice->paid_later);
        $this->assertSame('15000.00', $invoice->due);
        $this->assertSame('partial', $invoice->status());
        $this->assertSame(1, Invoice::count());

        // Dashboard: billed 50,000 (not 100,000), collected 35,000, outstanding 15,000.
        $this->actingAs($user)->get(route('invoices.index'))
            ->assertViewHas('stats', fn ($s) => $s['billed'] === 50000.0 && $s['collected'] === 35000.0 && $s['outstanding'] === 15000.0);

        // Printed invoice: Before pay 15,000, Now pay 20,000, Due 15,000, and the payment list.
        $this->actingAs($user)->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSeeInOrder(['Before pay', '15,000.00', 'Now pay', '20,000.00', 'Due amount', '15,000.00'])
            ->assertSee('RCPT-0001')
            ->assertSee('Payments received');
    }

    public function test_each_payment_gets_a_unique_receipt_number_and_receipt_page(): void
    {
        $user = User::factory()->create();
        $a = $this->invoice($user);
        $b = $this->invoice($user, ['number' => 'INV-2']);

        $this->actingAs($user)->post(route('payments.store', $a), ['amount' => 10000, 'paid_on' => now()->toDateString()]);
        $this->actingAs($user)->post(route('payments.store', $b), ['amount' => 5000, 'paid_on' => now()->toDateString()]);
        $this->actingAs($user)->post(route('payments.store', $a), ['amount' => 1000, 'paid_on' => now()->toDateString()]);

        $this->assertSame(['RCPT-0001', 'RCPT-0002', 'RCPT-0003'], $user->payments()->orderBy('id')->pluck('receipt_number')->all());

        $second = $a->payments()->get()->last();
        $this->actingAs($user)->get(route('payments.show', $second))
            ->assertOk()
            ->assertSee('PAYMENT RECEIPT')->assertSee('RCPT-0003')->assertSee('INV-1')
            ->assertSeeInOrder(['Paid before', '25,000.00', 'This payment', '1,000.00', 'Due after this payment', '24,000.00']);
    }

    public function test_payment_cannot_be_more_than_what_is_due(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoice($user);

        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 35000.01, 'paid_on' => now()->toDateString()])
            ->assertSessionHasErrorsIn('payment', 'amount');
        $this->assertSame('35000.00', $invoice->fresh()->due);

        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 35000, 'paid_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->status());

        // Fully paid: no more payments.
        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 1, 'paid_on' => now()->toDateString()])
            ->assertSessionHasErrors('payment');
    }

    public function test_payments_can_be_recorded_after_the_invoice_locks(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoice($user);
        $this->travel(20)->days();
        $this->assertTrue($invoice->fresh()->isLocked());

        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 20000, 'paid_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame('15000.00', $invoice->fresh()->due);
    }

    public function test_drafts_take_no_payments(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoice($user, ['stage' => 'draft']);

        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 100, 'paid_on' => now()->toDateString()])
            ->assertSessionHasErrors('payment');
        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_payment_can_be_deleted_shortly_after_but_not_later(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoice($user);
        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 20000, 'paid_on' => now()->toDateString()]);
        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 1000, 'paid_on' => now()->toDateString()]);
        [$first, $second] = $invoice->payments()->get()->all();

        $this->actingAs($user)->delete(route('payments.destroy', $second))->assertSessionHasNoErrors();
        $this->assertSame('15000.00', $invoice->fresh()->due);

        $this->travel(6)->days();
        $this->actingAs($user)->delete(route('payments.destroy', $first))->assertSessionHasErrors('payment');
        $this->assertNotNull($first->fresh());
    }

    public function test_editing_the_invoice_keeps_recorded_payments(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoice($user);
        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 20000, 'paid_on' => now()->toDateString()]);

        $this->actingAs($user)->put(route('invoices.update', $invoice), [
            'type' => 'onetime', 'number' => 'INV-1', 'invoice_date' => now()->toDateString(), 'currency' => 'BDT',
            'vendor' => ['name' => 'Vendor A'],
            'items' => [['description' => 'Job', 'quantity' => 1, 'unit_price' => 60000]],
            'before_pay' => 0, 'now_pay' => 15000,
        ])->assertSessionHasNoErrors();

        $this->assertSame('25000.00', $invoice->fresh()->due); // 60,000 − 15,000 − 20,000
    }

    public function test_users_cannot_touch_each_others_payments(): void
    {
        $owner = User::factory()->create();
        $invoice = $this->invoice($owner);
        $this->actingAs($owner)->post(route('payments.store', $invoice), ['amount' => 100, 'paid_on' => now()->toDateString()]);
        $payment = $invoice->payments()->first();

        $other = User::factory()->create();
        $this->actingAs($other)->post(route('payments.store', $invoice), ['amount' => 100, 'paid_on' => now()->toDateString()])->assertForbidden();
        $this->actingAs($other)->get(route('payments.show', $payment))->assertForbidden();
        $this->actingAs($other)->delete(route('payments.destroy', $payment))->assertForbidden();
        $this->assertNotNull($payment->fresh());
    }
}
