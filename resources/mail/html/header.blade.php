@props(['url'])
@php($logo = 'assets/images/logo/wordmark.png')
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if (file_exists(public_path($logo)))
{{-- PNG rendered from wordmark.svg: most mail clients drop SVG. --}}
<img src="{{ asset($logo) }}" width="190" height="48" alt="{!! e(trim(strip_tags($slot)), false) !!}" style="border: none;">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
