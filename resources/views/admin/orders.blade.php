@extends('admin.layout')
@section('title', 'Orders')
@section('content')
<h1>Pickup orders</h1>
<div class="panel table-wrap">
<table>
<thead><tr><th scope="col">Order</th><th scope="col">Items</th><th scope="col">Total</th><th scope="col">Pickup (Phnom Penh)</th><th scope="col">Status</th></tr></thead>
<tbody>
@forelse ($orders as $order)
<tr>
<td><strong>{{ $order->number() }}</strong><small>{{ str_starts_with($order->customer_key, 'telegram:') ? 'Telegram' : 'Local test' }}</small></td>
<td>@foreach ($order->items as $item)
<div>{{ $item['qty'] }} × {{ $item['name_en'] }} @if ($item['size']) <small>{{ $item['size'] }} · {{ $item['sugar'] }}% sweetness</small> @endif</div>
@endforeach</td>
<td>${{ number_format($order->total_cents / 100, 2) }}</td>
<td>{{ $order->pickup_at->setTimezone('Asia/Phnom_Penh')->format('d M Y, H:i') }}</td>
<td>
    <strong>{{ $order->status === 'ready' ? 'Ready for pickup' : ucfirst($order->status) }}</strong>
    @if ($next = $order->nextStaffStatus())
    <form class="order-actions" method="post" action="/admin/orders/{{ $order->id }}">
        @csrf
        @method('PATCH')
        <button type="submit" name="status" value="{{ $next }}">
            {{ $order::STAFF_ACTIONS[$next][0] }} <span lang="km">{{ $order::STAFF_ACTIONS[$next][1] }}</span>
        </button>
        <button type="submit" class="secondary" name="status" value="cancelled">Cancel</button>
    </form>
    @endif
</td>
</tr>
@empty
<tr><td colspan="5">Orders will appear here after checkout.</td></tr>
@endforelse
</tbody>
</table>
</div>
@include('admin.pagination', ['page' => $orders])
@endsection
