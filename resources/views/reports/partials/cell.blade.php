@php
    $text = is_array($cell) ? $cell['text'] : $cell;
    $display = match (true) {
        $text === null || $text === '' => '',
        $type === 'money' => App\Support\Money::inr($text),
        $type === 'int' => is_numeric($text) ? number_format((int) $text) : $text,
        $type === 'pct' => is_numeric($text) ? rtrim(rtrim(number_format((float) $text, 1), '0'), '.').'%' : $text,
        $type === 'date' && $text instanceof Carbon\CarbonInterface => $text->format('d M Y'),
        default => $text,
    };
@endphp
@if (is_array($cell) && ! empty($cell['url']))<a href="{{ $cell['url'] }}" class="text-brand-700 hover:underline print:text-inherit print:no-underline">{{ $display }}</a>@else{{ $display }}@endif
