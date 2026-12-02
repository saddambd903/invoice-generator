@extends('layouts.app')
@section('title', $invoice->number)

@section('content')
@php
    $biz = $invoice->user;
    $isOwner = $invoice->user_id === auth()->id(); // false when a super admin views someone else's invoice
@endphp

<div class="row no-print">
    @if ($isOwner)
        @if ($invoice->isDraft())
            <a href="{{ route('invoices.index', ['stage' => 'draft']) }}">← All drafts</a>
        @else
            <a href="{{ route('invoices.index') }}">← All invoices</a>
        @endif
    @else
        <a href="{{ route('admin.show', $biz) }}">← {{ $biz->name }}'s account</a>
    @endif
    <span class="spacer"></span>
    @if ($invoice->isDraft())<span class="chip draft">Draft</span>@endif
    <span class="chip {{ $invoice->status() }}">{{ $invoice->statusLabel() }}</span>
    <a class="btn" href="{{ route('vendors.show', $invoice->vendor) }}">Vendor profile</a>
    @if ($isOwner)
        <a class="btn" href="{{ route('invoices.create', ['vendor' => $invoice->vendor->uid]) }}">New for this vendor</a>
        @unless ($invoice->isLocked())
            <a class="btn" href="{{ route('invoices.edit', $invoice) }}">Edit</a>
        @endunless
    @endif
    <button class="btn primary" type="button" onclick="window.print()">Print / Save as PDF</button>
</div>

@unless ($isOwner)
    <div class="readonly-banner no-print" role="note">
        Super admin view of an invoice belonging to <strong>{{ $biz->name }}</strong> ({{ $biz->email }}). Read-only.
    </div>
@endunless

@if ($isOwner)
<div class="lock-note no-print {{ $invoice->isLocked() ? 'locked' : '' }}">
    @if ($invoice->isDraft())
        <div class="stage-row">
            <span><strong>Draft.</strong> You can edit or delete it any time. Once you mark it final, it can be changed for {{ \App\Models\Invoice::LOCK_AFTER_DAYS }} days and then locks.</span>
            <span class="spacer"></span>
            <form method="POST" action="{{ route('invoices.finalize', $invoice) }}">
                @csrf
                <button class="btn small primary" type="submit">Mark as final</button>
            </form>
        </div>
    @elseif ($invoice->isLocked())
        Locked. This invoice can no longer be edited or deleted (the {{ \App\Models\Invoice::LOCK_AFTER_DAYS }}-day window ended {{ $invoice->locksAt()->format('d M Y, g:i A') }}).
    @else
        You can edit or delete this invoice until {{ $invoice->locksAt()->format('d M Y, g:i A') }}. After that it locks.
    @endif
</div>
@endif

<article class="paper">
    <div class="head">
        <div class="biz">
            @if ($biz->logoUrl())
                <img class="logo" src="{{ $biz->logoUrl() }}" alt="{{ $biz->business_name ?: $biz->name }} logo">
            @endif
            <h2>{{ $biz->business_name ?: $biz->name }}</h2>
            @if ($biz->business_address)<div>{{ $biz->business_address }}</div>@endif
            <div>{{ collect([$biz->business_phone, $biz->business_email])->filter()->join('  ·  ') }}</div>
        </div>
        <div>
            <div class="word">INVOICE</div>
            @if ($invoice->isDraft())<div class="draft-mark">DRAFT</div>@endif
            <dl class="meta">
                <dt>Invoice no.</dt><dd>{{ $invoice->number }}</dd>
                <dt>Date</dt><dd>{{ $invoice->invoice_date->format('d M Y') }}</dd>
                @if ($invoice->billing_month)<dt>Billing month</dt><dd>{{ $invoice->billingMonthLabel() }}</dd>@endif
                <dt>Currency</dt><dd>{{ $invoice->currency }}</dd>
            </dl>
        </div>
    </div>

    <div class="billto">
        <div class="lbl">Bill to</div>
        @php $to = $invoice->billTo(); @endphp
        <div class="billto-name">{{ $to['name'] }}</div>
        @if ($to['address'])<div>{{ $to['address'] }}</div>@endif
        @if ($to['phone'] || $to['email'])
            <div>{{ collect([$to['phone'], $to['email']])->filter()->join('  ·  ') }}</div>
        @endif
    </div>

    <div class="tablebox">
        <table>
            <thead>
                <tr>
                    <th style="width:50px">SL</th>
                    <th>Description</th>
                    <th class="num" style="width:90px">Quantity</th>
                    <th class="num" style="width:130px">Unit cost</th>
                    <th class="num" style="width:140px">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->items as $item)
                    <tr>
                        <td>{{ $item->sl }}</td>
                        <td>{{ $item->description }}</td>
                        <td class="num">{{ rtrim(rtrim(number_format((float) ($item->quantity ?? 1), 2), '0'), '.') }}</td>
                        <td class="num">{{ number_format((float) $item->unit_price, 2) }}</td>
                        <td class="num">{{ number_format((float) $item->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @php
        // With later payments, "Now pay" is the latest payment and "Before pay" is everything received before it.
        $latest = $invoice->payments->last();
        $beforePay = $latest ? $invoice->totalPaid() - (float) $latest->amount : (float) $invoice->before_pay;
        $nowPay = $latest ? (float) $latest->amount : (float) $invoice->now_pay;
        $paidAtInvoice = (float) $invoice->before_pay + (float) $invoice->now_pay;
    @endphp
    <div class="tot">
        {{-- Discount, tax and shipping only appear when they are not zero. --}}
        @if ($invoice->hasExtras())
            <div><span>Subtotal</span><span class="num">{{ $invoice->money($invoice->subtotal) }}</span></div>
            @if ((float) $invoice->discount_amount > 0)
                <div><span>{{ $invoice->discountLabel() }}</span><span class="num">−{{ $invoice->money($invoice->discount_amount) }}</span></div>
            @endif
            @if ((float) $invoice->tax_amount > 0)
                <div><span>{{ $invoice->taxLabel() }}</span><span class="num">{{ $invoice->money($invoice->tax_amount) }}</span></div>
            @endif
            @if ((float) $invoice->shipping > 0)
                <div><span>Shipping</span><span class="num">{{ $invoice->money($invoice->shipping) }}</span></div>
            @endif
        @endif
        <div class="{{ $invoice->hasExtras() ? 'tot-total' : '' }}"><strong>Total amount</strong><span class="num">{{ $invoice->money($invoice->total) }}</span></div>
        @if ($beforePay > 0)
            <div><span>Before pay</span><span class="num">{{ $invoice->money($beforePay) }}</span></div>
        @endif
        @if ($nowPay > 0)
            <div><span>Now pay{{ $latest ? ' ('.$latest->paid_on->format('d M Y').')' : '' }}</span><span class="num">{{ $invoice->money($nowPay) }}</span></div>
        @endif
        <div class="grand"><span>Due amount</span><span class="num">{{ $invoice->money($invoice->due) }}</span></div>
    </div>

    @if ($invoice->payments->isNotEmpty())
        <div class="payments-print">
            <div class="lbl">Payments received</div>
            <table>
                <thead>
                    <tr><th>Date</th><th>Receipt no.</th><th>Method</th><th class="num">Amount</th></tr>
                </thead>
                <tbody>
                    @if ($paidAtInvoice > 0)
                        <tr><td>{{ $invoice->invoice_date->format('d M Y') }}</td><td class="muted-print">With invoice</td><td></td><td class="num">{{ number_format($paidAtInvoice, 2) }}</td></tr>
                    @endif
                    @foreach ($invoice->payments as $p)
                        <tr><td>{{ $p->paid_on->format('d M Y') }}</td><td>{{ $p->receipt_number }}</td><td>{{ $p->method }}</td><td class="num">{{ number_format((float) $p->amount, 2) }}</td></tr>
                    @endforeach
                    <tr class="sum"><td colspan="3">Total paid</td><td class="num">{{ $invoice->money($invoice->totalPaid()) }}</td></tr>
                </tbody>
            </table>
        </div>
    @endif

    @if ($invoice->comment)
        <div class="note">
            <div class="lbl">Comment</div>
            {{ $invoice->comment }}
        </div>
    @endif
    @include('partials.verify-qr', ['url' => $invoice->verifyUrl(), 'what' => 'invoice'])
</article>

@if ($isOwner && $invoice->isFinal())
<section class="panel payments no-print" aria-labelledby="payments-title">
    <div class="payments-head">
        <h2 id="payments-title">Payments</h2>
        <span class="muted">Paid {{ $invoice->money($invoice->totalPaid()) }} of {{ $invoice->money($invoice->total) }}</span>
    </div>

    @if ($invoice->payments->isNotEmpty() || $paidAtInvoice > 0)
        <div class="tablebox">
            <table class="data">
                <thead><tr><th>Date</th><th>Receipt no.</th><th>Method</th><th>Note</th><th class="num">Amount</th><th></th></tr></thead>
                <tbody>
                    @if ($paidAtInvoice > 0)
                        <tr><td class="nowrap">{{ $invoice->invoice_date->format('d M Y') }}</td><td class="muted">With invoice (before + now pay)</td><td></td><td></td><td class="num">{{ $invoice->money($paidAtInvoice) }}</td><td></td></tr>
                    @endif
                    @foreach ($invoice->payments as $p)
                        <tr>
                            <td class="nowrap">{{ $p->paid_on->format('d M Y') }}</td>
                            <td class="mono"><a href="{{ route('payments.show', $p) }}">{{ $p->receipt_number }}</a></td>
                            <td>{{ $p->method ?? '—' }}</td>
                            <td class="muted">{{ $p->note }}</td>
                            <td class="num strong">{{ $invoice->money($p->amount) }}</td>
                            <td class="nowrap" style="text-align:right">
                                <a class="btn small" href="{{ route('payments.show', $p) }}">Receipt</a>
                                @if ($p->isDeletable())
                                    <form method="POST" action="{{ route('payments.destroy', $p) }}" style="display:inline" onsubmit="return confirm('Delete payment {{ $p->receipt_number }}? The due amount goes back up.')">
                                        @csrf @method('DELETE')
                                        <button class="btn small danger" type="submit" title="Delete (allowed until {{ $p->deletableUntil()->format('d M Y') }})">Delete</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($invoice->canTakePayment())
        <form method="POST" action="{{ route('payments.store', $invoice) }}" class="pay-form">
            @csrf
            <h3>Record a payment</h3>
            <p class="muted">Got more money for this invoice? Record it here instead of making a new invoice. The invoice number stays {{ $invoice->number }}; the payment gets its own receipt number.</p>
            @if ($errors->payment->any())
                <div class="errors" role="alert">@foreach ($errors->payment->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif
            <div class="pay-grid">
                <label class="f">Amount ({{ $invoice->currency }})
                    <input type="number" name="amount" step="0.01" min="0.01" max="{{ (float) $invoice->due }}" value="{{ old('amount') }}" placeholder="Due {{ number_format((float) $invoice->due, 2) }}" required>
                </label>
                <label class="f">Date received
                    <input type="date" name="paid_on" value="{{ old('paid_on', now()->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" required>
                </label>
                <label class="f">Method
                    <select name="method">
                        <option value="">—</option>
                        @foreach (\App\Models\Payment::METHODS as $m)
                            <option value="{{ $m }}" @selected(old('method') === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="f">Note
                    <input name="note" maxlength="255" value="{{ old('note') }}" placeholder="Optional, e.g. 2nd installment">
                </label>
            </div>
            <div><button class="btn primary" type="submit">Record payment</button></div>
        </form>
    @else
        <p class="muted pay-done">Fully paid. Nothing is due on this invoice.</p>
    @endif
</section>
@elseif ($isOwner && $invoice->isDraft())
<p class="muted no-print">To record payments on this invoice, mark it as final first. While it is a draft, just edit the “Now pay” amount.</p>
@endif

@if ($isOwner && ! $invoice->isLocked())
<details class="confirm no-print">
    <summary class="btn danger small">Delete this invoice</summary>
    <div class="confirm-box">
        <span>Delete {{ $invoice->number }} permanently?</span>
        <form method="POST" action="{{ route('invoices.destroy', $invoice) }}">
            @csrf @method('DELETE')
            <button class="btn small danger" type="submit">Delete</button>
        </form>
    </div>
</details>
@endif
@endsection
