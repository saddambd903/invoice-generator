<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountTaxShippingTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge([
            'type' => 'onetime', 'number' => 'INV-1', 'invoice_date' => '2026-12-02', 'currency' => 'BDT',
            'vendor' => ['name' => 'Sumon'],
            'items' => [
                ['description' => 'SEO', 'quantity' => 1, 'unit_price' => 30000],
                ['description' => 'Website', 'quantity' => 1, 'unit_price' => 50000],
            ],
            'before_pay' => 0, 'now_pay' => 0,
        ], $extra);
    }

    public function test_percent_discount_then_tax_then_shipping(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload([
            'discount_type' => 'percent', 'discount_value' => 10,   // −8,000
            'tax_label' => 'VAT', 'tax_rate' => 15,                  // 15% of 72,000 = 10,800
            'shipping' => 500,
            'now_pay' => 20000,
        ]))->assertSessionHasNoErrors();

        $i = Invoice::first();
        $this->assertSame('80000.00', $i->subtotal);
        $this->assertSame('8000.00', $i->discount_amount);
        $this->assertSame('10800.00', $i->tax_amount);
        $this->assertSame('83300.00', $i->total);   // 80,000 − 8,000 + 10,800 + 500
        $this->assertSame('63300.00', $i->due);

        $this->actingAs($user)->get(route('invoices.show', $i))
            ->assertSeeInOrder(['Subtotal', '80,000.00', 'Discount (10%)', '8,000.00', 'VAT (15%)', '10,800.00', 'Shipping', '500.00', 'Total amount', '83,300.00']);
    }

    public function test_fixed_discount_and_only_non_zero_rows_are_printed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['discount_type' => 'fixed', 'discount_value' => 5000]));

        $i = Invoice::first();
        $this->assertSame('75000.00', $i->total);
        $this->actingAs($user)->get(route('invoices.show', $i))
            ->assertSee('Subtotal')->assertSee('Discount')
            ->assertDontSee('VAT (')->assertDontSee('Shipping');
    }

    public function test_nothing_extra_is_printed_when_all_are_zero(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload([
            'discount_value' => '', 'tax_rate' => '', 'shipping' => '',
        ]))->assertSessionHasNoErrors();

        $i = Invoice::first();
        $this->assertSame('80000.00', $i->total);
        $this->assertFalse($i->hasExtras());
        $this->actingAs($user)->get(route('invoices.show', $i))
            ->assertSee('Total amount')
            ->assertDontSee('Subtotal')->assertDontSee('Discount')->assertDontSee('Shipping');
    }

    public function test_discount_cannot_exceed_subtotal_or_100_percent(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['discount_type' => 'fixed', 'discount_value' => 90000]))
            ->assertSessionHasErrors('discount_value');
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['discount_type' => 'percent', 'discount_value' => 120]))
            ->assertSessionHasErrors('discount_value');
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['tax_rate' => 101]))
            ->assertSessionHasErrors('tax_rate');
        $this->assertSame(0, Invoice::count());
    }

    public function test_payments_work_against_the_grand_total(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['tax_rate' => 15, 'now_pay' => 50000])); // total 92,000
        $i = Invoice::first();

        $this->actingAs($user)->post(route('payments.store', $i), ['amount' => 42000, 'paid_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame('paid', $i->fresh()->status());

        $this->actingAs($user)->get(route('invoices.index'))
            ->assertViewHas('stats', fn ($s) => $s['billed'] === 92000.0 && $s['outstanding'] === 0.0);
    }

    public function test_tax_can_be_a_fixed_amount(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload([
            'discount_type' => 'fixed', 'discount_value' => 10000,
            'tax_label' => 'VAT', 'tax_type' => 'fixed', 'tax_rate' => 2500,
        ]))->assertSessionHasNoErrors();

        $i = Invoice::first();
        $this->assertSame('2500.00', $i->tax_amount);
        $this->assertSame('72500.00', $i->total); // 80,000 − 10,000 + 2,500
        $this->actingAs($user)->get(route('invoices.show', $i))
            ->assertSeeInOrder(['Subtotal', 'Discount', 'VAT', '2,500.00', 'Total amount', '72,500.00'])
            ->assertDontSee('VAT (');

        // A fixed tax may be more than 100; a % tax may not.
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['number' => 'INV-2', 'tax_type' => 'percent', 'tax_rate' => 150]))
            ->assertSessionHasErrors('tax_rate');
    }
}
