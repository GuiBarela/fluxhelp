@props(['url'])
@php($logoUrl = \App\Support\Brand::logoUrl())
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logoUrl)
<img src="{{ $logoUrl }}" class="logo" alt="{{ \App\Support\Brand::name() }}" height="48" style="height: 48px; width: auto; max-height: 48px;">
@else
<span style="color: {{ \App\Support\Brand::color() }}; font-size: 24px; font-weight: bold;">{{ $slot }}</span>
@endif
</a>
</td>
</tr>
