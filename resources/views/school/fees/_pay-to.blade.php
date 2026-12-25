{{-- Where to pay, on every voucher copy (set on Fees → Fee structure) --}}
@php $pay = \App\Services\School\FeeService::payTo(); @endphp
@if ($pay['bank_name'] || $pay['account_no'])
    <div class="mt-2 rounded bg-canvas px-2 py-1.5">
        <p class="font-semibold">Pay at {{ $pay['bank_name'] ?? 'the bank' }}</p>
        @if ($pay['account_title'])<p>Title: {{ $pay['account_title'] }}</p>@endif
        @if ($pay['account_no'])<p>A/c: <span class="font-mono">{{ $pay['account_no'] }}</span></p>@endif
    </div>
@endif
@if ($pay['pay_note'])<p class="mt-1 text-muted">{{ $pay['pay_note'] }}</p>@endif
