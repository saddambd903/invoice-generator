@extends('layouts.app')
@section('title', 'Not verified')

@push('head')<meta name="robots" content="noindex, nofollow">@endpush

@section('content')
<div class="verify">
    <div class="verify-banner bad" role="alert">
        <strong>✗ Not verified</strong>
        <span>No invoice or receipt matches this code. The document may be fake, or it was deleted by the business that issued it. Contact the business directly before paying.</span>
    </div>
</div>
@endsection
