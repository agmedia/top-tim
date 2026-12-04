@php
    $steps = [
        ['kosarica', 'cart', route('kosarica')],
        ['podaci', 'user-circle', route('naplata', ['step' => 'podaci'])],
        ['dostava', 'package', route('naplata', ['step' => 'dostava'])],
        ['placanje', 'card', route('naplata', ['step' => 'placanje'])],
        ['pregled_i_potvrda', 'eye', route('pregled')],
        ['dovrseno', 'check-circle', null],
    ];
@endphp
<nav class="steps steps-dark pt-2 pb-3 {{ ($live ?? false) ? 'mb-4' : 'mb-2' }}" aria-label="{{ __('front/cart.koraci_kupnje') }}">
    @foreach ($steps as [$label, $icon, $url])
        @php($number = $loop->iteration)
        @php($submitsPayment = ($live ?? false) && $number === 5 && ($canReview ?? false))
        @if ($submitsPayment)
        <button type="submit" form="checkout-payment-choice" class="step-item border-0 bg-transparent p-0">
        @else
        <a @class(['step-item', 'active' => $number <= $current, 'current' => $number === $current])
           @if ($number === $current) aria-current="step" @endif
           @if ($current < 6 && $url && ($number !== 5 || ($canReview ?? true))) href="{{ $url }}" @endif
           @if (($live ?? false) && $number >= 2 && $number <= 4) wire:click.prevent="changeStep('{{ $label }}')" @endif>
        @endif
            <div class="step-progress"><span class="step-count">{{ $number }}</span></div>
            <div class="step-label"><i class="ci-{{ $icon }}" aria-hidden="true"></i>{{ __('front/cart.' . $label) }}</div>
        @if ($submitsPayment) </button> @else </a> @endif
    @endforeach
</nav>
