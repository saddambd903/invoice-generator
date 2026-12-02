<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifyTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(User $user, array $extra = []): Invoice
    {
        $this->actingAs($user)->post(route('invoices.store'), array_merge([
            'type' => 'onetime', 'number' => 'INV-77', 'invoice_date' => '2026-12-02', 'currency' => 'BDT',
            'vendor' => ['name' => 'Sumon', 'phone' => '01521512485', 'email' => 'sumon@example.com', 'address' => 'Mirpur 10'],
            'items' => [['description' => 'Website', 'quantity' => 1, 'unit_price' => 50000]],
            'before_pay' => 0, 'now_pay' => 15000,
        ], $extra));
        auth()->logout();

        return Invoice::where('number', $extra['number'] ?? 'INV-77')->firstOrFail();
    }

    public function test_every_invoice_and_payment_gets_a_secret_verify_code(): void
    {
        $user = User::factory()->create(['business_name' => 'RM Coder']);
        $a = $this->invoice($user);
        $b = $this->invoice($user, ['number' => 'INV-78']);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{24}$/', $a->verify_token);
        $this->assertNotSame($a->verify_token, $b->verify_token);
        $this->assertNotSame($a->uid, $a->verify_token);
    }

    public function test_anyone_can_verify_a_real_invoice_without_logging_in(): void
    {
        $user = User::factory()->create(['business_name' => 'RM Coder']);
        $invoice = $this->invoice($user);

        $this->get(route('verify.show', $invoice->verify_token))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Genuine invoice')
            ->assertSee('INV-77')->assertSee('RM Coder')->assertSee('Sumon')
            ->assertSeeInOrder(['Total amount', '50,000.00', 'Paid so far', '15,000.00', 'Due now', '35,000.00'])
            // The client's private contact details are never shown publicly.
            ->assertDontSee('01521512485')->assertDontSee('sumon@example.com')->assertDontSee('Mirpur 10');
    }

    public function test_fake_or_deleted_codes_are_not_verified(): void
    {
        $this->get('/verify/'.str_repeat('A', 24))->assertNotFound()->assertSee('Not verified');

        $user = User::factory()->create();
        $invoice = $this->invoice($user, ['stage' => 'draft']);
        $token = $invoice->verify_token;
        $this->actingAs($user)->delete(route('invoices.destroy', $invoice));
        auth()->logout();

        $this->get(route('verify.show', $token))->assertNotFound()->assertSee('Not verified');
    }

    public function test_draft_says_it_is_not_a_final_invoice(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoice($user, ['stage' => 'draft']);

        $this->get(route('verify.show', $invoice->verify_token))
            ->assertOk()->assertSee('Draft: not a final invoice')->assertDontSee('Genuine invoice');
    }

    public function test_payment_receipt_can_be_verified_and_due_reflects_later_payments(): void
    {
        $user = User::factory()->create(['business_name' => 'RM Coder']);
        $invoice = $this->invoice($user);
        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 20000, 'paid_on' => '2026-12-02', 'method' => 'bKash']);
        auth()->logout();
        $payment = $invoice->payments()->first();

        $this->get(route('verify.show', $payment->verify_token))
            ->assertOk()->assertSee('Genuine payment receipt')
            ->assertSee('RCPT-0001')->assertSee('INV-77')->assertSee('20,000.00');

        $this->get(route('verify.show', $invoice->verify_token))
            ->assertSeeInOrder(['Due now', '15,000.00'])->assertSee('RCPT-0001');
    }

    public function test_printed_invoice_and_receipt_carry_the_qr_code(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoice($user);
        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 100, 'paid_on' => '2026-12-02']);
        $payment = $invoice->payments()->first();

        $this->actingAs($user)->get(route('invoices.show', $invoice))
            ->assertSee('data-qr="'.$invoice->verifyUrl().'"', false)->assertSee('Scan to verify');
        $this->actingAs($user)->get(route('payments.show', $payment))
            ->assertSee('data-qr="'.$payment->verifyUrl().'"', false);
    }
}
