@props(['gender' => null, 'adult' => false, 'label' => null])
{{--
    Drawn avatar for people without a photo: a boy or girl in school uniform, a man or a woman in a dupatta,
    or a plain figure when the gender is not known. Size it with classes, e.g. class="size-10".
--}}
@php
    $kind = match (true) {
        $gender === 'male' => $adult ? 'man' : 'boy',
        $gender === 'female' => $adult ? 'woman' : 'girl',
        default => 'person',
    };
    $skin = '#E3B18C';
    $skinShade = '#D49A72';
    $hair = '#2A1C15';
    $clip = 'av'.substr(md5(uniqid('', true)), 0, 8);
@endphp
<svg {{ $attributes->merge(['class' => 'shrink-0 rounded-full']) }} viewBox="0 0 64 64" role="img" aria-label="{{ $label ?? 'No photo' }}">
    <defs><clipPath id="{{ $clip }}"><circle cx="32" cy="32" r="32"/></clipPath></defs>
    <g clip-path="url(#{{ $clip }})">
    @switch($kind)
        @case('boy')
            <circle cx="32" cy="32" r="32" fill="#DCE7FB"/>
            <path d="M9 64c2-12 11-18.5 23-18.5S53 52 55 64z" fill="#1E3A8A"/>
            <path d="M25.5 45.6 32 54l6.5-8.4c-2-.7-4.2-1.1-6.5-1.1s-4.5.4-6.5 1.1z" fill="#fff"/>
            <path d="M30.6 49.5h2.8l.9 6.5-2.3 2.2-2.3-2.2z" fill="#B91C1C"/>
            <rect x="28" y="37" width="8" height="9" rx="3" fill="{{ $skinShade }}"/>
            <circle cx="20.6" cy="30.5" r="2.8" fill="{{ $skinShade }}"/><circle cx="43.4" cy="30.5" r="2.8" fill="{{ $skinShade }}"/>
            <ellipse cx="32" cy="29.5" rx="11.2" ry="12.6" fill="{{ $skin }}"/>
            <path d="M20.7 28.5c-.8-9.6 4.4-15.2 11.5-15.2 7.3 0 12.5 5.4 11.1 15.2-1.7-5.1-5.3-7.4-11.3-7.2-6-.2-9.5 2.2-11.3 7.2z" fill="{{ $hair }}"/>
            @break
        @case('girl')
            <circle cx="32" cy="32" r="32" fill="#FBE4EC"/>
            <path d="M18.5 31c-1.2-12.4 5.3-18.8 13.5-18.8s14.7 6.4 13.5 18.8l.6 12.5c-1.8 2.1-4.6 2.3-6.4.6L38.8 31H25.2l-.9 13.1c-1.8 1.7-4.6 1.5-6.4-.6z" fill="{{ $hair }}"/>
            <path d="M9 64c2-12 11-18.5 23-18.5S53 52 55 64z" fill="#1E3A8A"/>
            <path d="M25.5 45.6 32 53l6.5-7.4c-2-.7-4.2-1.1-6.5-1.1s-4.5.4-6.5 1.1z" fill="#fff"/>
            <rect x="28" y="37" width="8" height="9" rx="3" fill="{{ $skinShade }}"/>
            <ellipse cx="32" cy="29.5" rx="11" ry="12.4" fill="{{ $skin }}"/>
            <path d="M20.9 28c.4-8.4 5.1-12.6 11.1-12.6S42.7 19.6 43.1 28c-2.6-4.6-6.6-6.8-11.1-6.6-4.5-.2-8.5 2-11.1 6.6z" fill="{{ $hair }}"/>
            <circle cx="42.6" cy="20.4" r="2.4" fill="#E11D48"/>
            @break
        @case('man')
            <circle cx="32" cy="32" r="32" fill="#E2E8F2"/>
            <path d="M8 64c2-12.5 11.5-19 24-19s22 6.5 24 19z" fill="#2B4C8C"/>
            <path d="M26 45.3 32 52l6-6.7c-1.9-.5-3.9-.8-6-.8s-4.1.3-6 .8z" fill="#DCE7FB"/>
            <rect x="27.8" y="37.5" width="8.4" height="8.5" rx="3" fill="{{ $skinShade }}"/>
            <circle cx="20.4" cy="30" r="2.8" fill="{{ $skinShade }}"/><circle cx="43.6" cy="30" r="2.8" fill="{{ $skinShade }}"/>
            <path d="M20.8 28.6c0-8.4 4.9-13.4 11.2-13.4s11.2 5 11.2 13.4v3.2c0 7.6-5 12.4-11.2 12.4S20.8 39.4 20.8 31.8z" fill="{{ $skin }}"/>
            <path d="M22.4 34.5c1.6 5.6 5.2 9.7 9.6 9.7s8-4.1 9.6-9.7c-1.6 2.4-5.4 3.6-9.6 3.6s-8-1.2-9.6-3.6z" fill="#3A2A22"/>
            <path d="M20.8 27.4c-.6-8.8 4.5-13.8 11.2-13.8 6.8 0 11.9 5 11.2 13.8-1.4-4.4-5.4-6.4-11.2-6.3-5.8-.1-9.8 1.9-11.2 6.3z" fill="{{ $hair }}"/>
            @break
        @case('woman')
            <circle cx="32" cy="32" r="32" fill="#F1E6F6"/>
            <path d="M8 64c2-12.5 11.5-19 24-19s22 6.5 24 19z" fill="#7E2A55"/>
            <path d="M15.5 34c-1.4-13.8 6.3-21.8 16.5-21.8S49.9 20.2 48.5 34c-.4 5.3-1.2 10.3-3.4 13.7L32 50l-13.1-2.3c-2.2-3.4-3-8.4-3.4-13.7z" fill="#9D3468"/>
            <rect x="28" y="37" width="8" height="8" rx="3" fill="{{ $skinShade }}"/>
            <ellipse cx="32" cy="30" rx="10.6" ry="12.2" fill="{{ $skin }}"/>
            <path d="M21.6 27.4c1-6.6 5.3-10 10.4-10s9.4 3.4 10.4 10c-2.6-3.4-6.2-5-10.4-5s-7.8 1.6-10.4 5z" fill="{{ $hair }}"/>
            @break
        @default
            <circle cx="32" cy="32" r="32" fill="#E5EAF2"/>
            <circle cx="32" cy="27" r="11" fill="#A9B5C8"/>
            <path d="M11 60c3-11 11-16.5 21-16.5S50 49 53 60c-5.6 2.6-13 4-21 4s-15.4-1.4-21-4z" fill="#A9B5C8"/>
    @endswitch
    @if ($kind !== 'person')
        <circle cx="27.6" cy="30.4" r="1.5" fill="#2A1C15"/><circle cx="36.4" cy="30.4" r="1.5" fill="#2A1C15"/>
        <path d="M28.6 35.6c2.2 1.7 4.6 1.7 6.8 0" fill="none" stroke="{{ $kind === 'man' ? '#E7B59A' : '#8A4B33' }}" stroke-width="1.5" stroke-linecap="round"/>
        <circle cx="24.6" cy="34" r="1.9" fill="#F0907A" opacity=".35"/><circle cx="39.4" cy="34" r="1.9" fill="#F0907A" opacity=".35"/>
    @endif
    </g>
</svg>
