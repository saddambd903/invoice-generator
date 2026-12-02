@extends('layouts.app')
@section('title', 'Verify '.$payment->receipt_number)

@push('head')<meta name="robots" content="noindex, nofollow">@endpush

@section('content')
@php $biz = $invoice->user; @endphp
<div class="verify">
    <div class="verify-banner ok" role="status">
        <strong>✓ Genuine payment receipt</strong>
        <span>Recorded by {{ $biz->business_name ?: $biz->name }} through {{ config('app.brand') }}. Check that the amount below matches your copy.</span>
    </div>

    <section class="panel verify-card">
        <dl class="verify-list">
            <dt>Receipt no.</dt><dd class="mono">{{ $payment->receipt_number }}</dd>
            <dt>Received by</dt><dd>{{ $biz->business_name ?: $biz->name }}</dd>
            <dt>Received from</dt><dd>{{ $invoice->billTo()['name'] }}</dd>
            <dt>Date</dt><dd>{{ $payment->paid_on->format('d M Y') }}</dd>
            @if ($payment->method)<dt>Method</dt><dd>{{ $payment->method }}</dd>@endif
            <dt>For invoice</dt><dd class="mono">{{ $invoice->number }}</dd>
        </dl>
        <dl class="verify-list totals">
            <dt><strong>Amount received</strong></dt><dd class="num strong">{{ $invoice->money($payment->amount) }}</dd>
            <dt>Invoice total</dt><dd class="num">{{ $invoice->money($invoice->total) }}</dd>
            <dt>Invoice due now</dt><dd class="num">{{ $invoice->money($invoice->due) }}</dd>
        </dl>
        <p class="muted verify-foot">Checked {{ now()->format('d M Y, h:i A') }}.</p>
    </section>
</div>
@endsection
