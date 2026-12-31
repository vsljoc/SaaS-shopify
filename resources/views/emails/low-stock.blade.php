<p>Hello {{ $name }},</p>
<p>Since the last email {{ $count === 1 ? 'this product of '.$business.' has' : 'these products of '.$business.' have' }} run low or sold out:</p>
<table cellpadding="6" cellspacing="0" style="border-collapse:collapse">
@foreach ($rows as $row)
<tr>
<td style="border-bottom:1px solid #dddddd"><a href="{{ $row['url'] }}">{{ $row['name'] }}</a><br><small>{{ $row['sku'] }}</small></td>
<td style="border-bottom:1px solid #dddddd"><strong>{{ $row['left'] === 0 ? 'Sold out' : number_format($row['left']).' left' }}</strong></td>
<td style="border-bottom:1px solid #dddddd">@if ($row['coming'])<small>{{ number_format($row['coming']) }} on the way</small> @endif @if ($row['order'])<small>Order {{ number_format($row['order']) }}{{ $row['coming'] ? ' more' : '' }}</small>@endif</td>
</tr>
@endforeach
</table>
@if ($count > count($rows))<p>And {{ number_format($count - count($rows)) }} more.</p>@endif
@if ($still)<p>{{ number_format($still) }} other {{ $still === 1 ? 'product is' : 'products are' }} still low, as before.</p>@endif
<p><a href="{{ $link }}"><strong>See everything that runs low</strong></a></p>
<p><small>You get this on mornings when something new runs low. You can switch it off on the same page, under “Low-stock email”.</small></p>
