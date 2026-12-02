<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge([
            'type' => 'onetime', 'number' => '', 'invoice_date' => '2026-11-08', 'currency' => 'BDT',
            'vendor' => ['name' => 'Rahman Traders'],
            'items' => [['description' => 'Work', 'quantity' => 1, 'unit_price' => 1000]],
            'before_pay' => 0, 'now_pay' => 0,
        ], $extra);
    }

    public function test_invoice_without_a_choice_is_saved_as_final(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload());

        $invoice = Invoice::first();
        $this->assertTrue($invoice->isFinal());
        $this->assertNotNull($invoice->finalized_at);
    }

    public function test_draft_can_be_edited_and_deleted_long_after_it_was_created(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['stage' => 'draft']));
        $invoice = Invoice::first();
        $this->assertTrue($invoice->isDraft());

        $this->travel(60)->days();

        $this->actingAs($user)->get(route('invoices.edit', $invoice))->assertOk();
        $this->actingAs($user)->put(route('invoices.update', $invoice), $this->payload([
            'stage' => 'draft', 'number' => $invoice->number, 'now_pay' => 300,
        ]))->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertTrue($invoice->isDraft());
        $this->assertFalse($invoice->isLocked());
        $this->assertSame('300.00', $invoice->now_pay);

        $this->actingAs($user)->get(route('invoices.show', $invoice))
            ->assertOk()->assertSee('Draft')->assertSee('Mark as final');

        $this->actingAs($user)->delete(route('invoices.destroy', $invoice))->assertRedirect(route('invoices.index'));
        $this->assertNull($invoice->fresh());
    }

    public function test_lock_window_starts_when_the_draft_is_made_final(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['stage' => 'draft']));
        $invoice = Invoice::first();

        $this->travel(30)->days();
        $this->actingAs($user)->post(route('invoices.finalize', $invoice))->assertRedirect(route('invoices.show', $invoice));
        $invoice->refresh();
        $this->assertTrue($invoice->isFinal());
        $this->assertFalse($invoice->isLocked());

        $this->travel(4)->days();
        $this->actingAs($user)->get(route('invoices.edit', $invoice))->assertOk();

        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->assertTrue($invoice->fresh()->isLocked());
        $this->actingAs($user)->get(route('invoices.edit', $invoice))->assertSessionHasErrors('invoice');
    }

    public function test_draft_can_be_made_final_from_the_edit_form(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['stage' => 'draft']));
        $invoice = Invoice::first();

        $this->actingAs($user)->put(route('invoices.update', $invoice), $this->payload([
            'stage' => 'final', 'number' => $invoice->number,
        ]))->assertSessionHasNoErrors();

        $this->assertTrue($invoice->fresh()->isFinal());
    }

    public function test_final_invoice_cannot_be_turned_back_into_a_draft(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['stage' => 'final']));
        $invoice = Invoice::first();
        $finalizedAt = $invoice->finalized_at;

        $this->actingAs($user)->put(route('invoices.update', $invoice), $this->payload([
            'stage' => 'draft', 'number' => $invoice->number,
        ]))->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertTrue($invoice->isFinal());
        $this->assertTrue($finalizedAt->equalTo($invoice->finalized_at));
    }

    public function test_invoices_and_drafts_are_listed_on_separate_tabs(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['stage' => 'draft', 'number' => 'D-1']));
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['stage' => 'final', 'number' => 'F-1']));

        $this->actingAs($user)->get(route('invoices.index', ['stage' => 'draft']))
            ->assertOk()->assertSee('>D-1</a>', false)->assertDontSee('>F-1</a>', false);
        $this->actingAs($user)->get(route('invoices.index'))
            ->assertOk()->assertSee('>F-1</a>', false)->assertDontSee('>D-1</a>', false)
            ->assertViewHas('tabCounts', ['final' => 1, 'draft' => 1]);
    }

    public function test_users_cannot_finalize_each_others_drafts(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('invoices.store'), $this->payload(['stage' => 'draft']));
        $invoice = Invoice::first();

        $this->actingAs(User::factory()->create())->post(route('invoices.finalize', $invoice))->assertForbidden();
        $this->assertTrue($invoice->fresh()->isDraft());
    }

    public function test_drafts_are_not_counted_in_money_totals(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['stage' => 'final', 'number' => 'F-1']));   // 1,000
        $this->actingAs($user)->post(route('invoices.store'), $this->payload(['stage' => 'draft', 'number' => 'D-1',
            'items' => [['description' => 'Big job', 'quantity' => 1, 'unit_price' => 50000]]]));

        $this->actingAs($user)->get(route('invoices.index'))
            ->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['billed'] === 1000.0 && $s['outstanding'] === 1000.0 && $s['count'] === 1)
            ->assertSee('1 draft not counted');

        $vendor = $user->vendors()->first();
        $this->actingAs($user)->get(route('vendors.index'))
            ->assertViewHas('summary', fn ($s) => $s['billed'] === 1000.0 && $s['outstanding'] === 1000.0);
        $this->actingAs($user)->get(route('vendors.show', $vendor))
            ->assertViewHas('totals', fn ($t) => $t['BDT']['billed'] === 1000.0);

        // Once the draft is made final, it counts.
        $this->actingAs($user)->post(route('invoices.finalize', Invoice::where('number', 'D-1')->first()));
        $this->actingAs($user)->get(route('invoices.index'))
            ->assertViewHas('stats', fn ($s) => $s['billed'] === 51000.0 && $s['count'] === 2);
    }
}
