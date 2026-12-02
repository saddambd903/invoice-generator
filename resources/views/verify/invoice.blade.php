@extends('layouts.app')
@section('title', 'Verify '.$invoice->number)

@push('head')<meta name="robots" content="noindex, nofollow">@endpush

@section('content')
@php $biz = $invoice->user; @endphp
<div class="verify">
    @if ($invoice->isDraft())
        <div class="verify-banner warn" role="status">
            <strong>Draft: not a final invoice</strong>
            <span>{{ $biz->business_name ?: $biz->name }} has saved this invoice as a draft. It may still change and is not a valid bill yet.</span>
        </div>
    @else
        <div class="verify-banner ok" role="status">
            <strong>✓ Genuine invoice</strong>
            <span>Issued by {{ $biz->business_name ?: $biz->name }} through {{ config('app.brand') }}. Check that the figures below match your copy. If any differ, your copy has been changed.</span>
        </div>
    @endif

    <section class="panel verify-card">
        <dl class="verify-list">
            <dt>Invoice no.</dt><dd class="mono">{{ $invoice->number }}</dd>
            <dt>Issued by</dt><dd>{{ $biz->business_name ?: $biz->name }}</dd>
            <dt>Billed to</dt><dd>{{ $invoice->billTo()['name'] }}</dd>
            <dt>Invoice date</dt><dd>{{ $invoice->invoice_date->format('d M Y') }}</dd>
            <dt>Currency</dt><dd>{{ $invoice->currency }}</dd>
        </dl>

        <table class="data verify-items">
            <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Total</th></tr></thead>
            <tbody>
                @foreach ($invoice->items as $item)
                    <tr><td>{{ $item->description }}</td><td class="num">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}</td><td class="num">{{ number_format((float) $item->amount, 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <dl class="verify-list totals">
            @if ($invoice->hasExtras())
                <dt>Subtotal</dt><dd class="num">{{ $invoice->money($invoice->subtotal) }}</dd>
                @if ((float) $invoice->discount_amount > 0)<dt>{{ $invoice->discountLabel() }}</dt><dd class="num">−{{ $invoice->money($invoice->discount_amount) }}</dd>@endif
                @if ((float) $invoice->tax_amount > 0)<dt>{{ $invoice->taxLabel() }}</dt><dd class="num">{{ $invoice->money($invoice->tax_amount) }}</dd>@endif
                @if ((float) $invoice->shipping > 0)<dt>Shipping</dt><dd class="num">{{ $invoice->money($invoice->shipping) }}</dd>@endif
            @endif
            <dt><strong>Total amount</strong></dt><dd class="num strong">{{ $invoice->money($invoice->total) }}</dd>
            <dt>Paid so far</dt><dd class="num">{{ $invoice->money($invoice->totalPaid()) }}</dd>
            <dt><strong>Due now</strong></dt><dd class="num strong">{{ $invoice->money($invoice->due) }}</dd>
            <dt>Status</dt><dd><span class="chip {{ $invoice->status() }}">{{ $invoice->statusLabel() }}</span></dd>
        </dl>

        @if ($invoice->payments->isNotEmpty())
            <h2 class="verify-h">Payments recorded</h2>
            <table class="data">
                <thead><tr><th>Date</th><th>Receipt no.</th><th class="num">Amount</th></tr></thead>
                <tbody>
                    @foreach ($invoice->payments as $p)
                        <tr><td>{{ $p->paid_on->format('d M Y') }}</td><td class="mono">{{ $p->receipt_number }}</td><td class="num">{{ $invoice->money($p->amount) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="muted verify-foot">Figures as of {{ now()->format('d M Y, h:i A') }}. "Due now" includes payments made after the invoice was printed.</p>
    </section>
</div>
@endsection
