@extends('layouts.app')
@section('title', $payment->receipt_number)

@section('content')
@php
    $biz = $invoice->user;
    $to = $invoice->billTo();
    // Paid on this invoice up to and including this receipt, and what was left after it.
    $upToHere = $invoice->payments->filter(fn ($p) => $p->paid_on->lt($payment->paid_on)
        || ($p->paid_on->equalTo($payment->paid_on) && $p->id <= $payment->id));
    $paidBefore = (float) $invoice->before_pay + (float) $invoice->now_pay + (float) $upToHere->where('id', '!=', $payment->id)->sum('amount');
    $dueAfter = round((float) $invoice->total - $paidBefore - (float) $payment->amount, 2);
@endphp

<div class="row no-print">
    <a href="{{ route('invoices.show', $invoice) }}">← Invoice {{ $invoice->number }}</a>
    <span class="spacer"></span>
    <button class="btn primary" type="button" onclick="window.print()">Print / Save as PDF</button>
</div>

<article class="paper receipt">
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
            <div class="word">PAYMENT RECEIPT</div>
            <dl class="meta">
                <dt>Receipt no.</dt><dd>{{ $payment->receipt_number }}</dd>
                <dt>Date</dt><dd>{{ $payment->paid_on->format('d M Y') }}</dd>
                <dt>For invoice</dt><dd>{{ $invoice->number }}</dd>
                @if ($payment->method)<dt>Method</dt><dd>{{ $payment->method }}</dd>@endif
            </dl>
        </div>
    </div>

    <div class="billto">
        <div class="lbl">Received from</div>
        <div class="billto-name">{{ $to['name'] }}</div>
        @if ($to['address'])<div>{{ $to['address'] }}</div>@endif
        @if ($to['phone'] || $to['email'])
            <div>{{ collect([$to['phone'], $to['email']])->filter()->join('  ·  ') }}</div>
        @endif
    </div>

    <div class="amount-box">
        <span class="lbl">Amount received</span>
        <span class="big">{{ $invoice->money($payment->amount) }}</span>
    </div>

    <div class="tot">
        <div><span>Invoice {{ $invoice->number }} total</span><span class="num">{{ $invoice->money($invoice->total) }}</span></div>
        <div><span>Paid before</span><span class="num">{{ $invoice->money($paidBefore) }}</span></div>
        <div><span>This payment</span><span class="num">{{ $invoice->money($payment->amount) }}</span></div>
        <div class="grand"><span>Due after this payment</span><span class="num">{{ $invoice->money(max(0, $dueAfter)) }}</span></div>
    </div>

    @if ($payment->note)
        <div class="note">
            <div class="lbl">Note</div>
            {{ $payment->note }}
        </div>
    @endif
    @include('partials.verify-qr', ['url' => $payment->verifyUrl(), 'what' => 'receipt'])
</article>
@endsection
