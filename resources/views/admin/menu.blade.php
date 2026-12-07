@extends('admin.layout')
@section('title', 'Menu items')
@section('content')
<div class="page-head">
    <h1>Menu items</h1>
    <div class="row">
        <a class="button secondary" href="{{ route('admin.menu.import') }}">Import Excel</a>
        <a class="button" href="/admin/menu/new">Add item</a>
    </div>
</div>
<div class="panel table-wrap">
<table>
<thead><tr><th scope="col">Item</th><th scope="col">Category</th><th scope="col">Price</th><th scope="col">Availability</th><th scope="col">Edit</th></tr></thead>
<tbody>
@forelse ($items as $item)
<tr><td><div class="item-name">
@if ($item->posterUrl()) <img src="{{ $item->posterUrl() }}" alt="" width="54" height="54"> @endif
<div><strong>{{ $item->name_en }}</strong><small lang="km">{{ $item->name_km }}</small></div>
</div></td><td>{{ $item->menuCategory?->name_en ?? $item->category }}</td>
<td>
@forelse ($item->sizePrices() as $size => $price)
<div>{{ $size }} ${{ number_format($price / 100, 2) }}</div>
@empty
${{ number_format($item->priceForSize() / 100, 2) }}
@endforelse
</td>
<td>{{ $item->active ? 'Visible' : 'Hidden' }}</td>
<td><a href="/admin/menu/{{ $item->id }}/edit">Edit</a></td></tr>
@empty
<tr><td colspan="5">No items yet.</td></tr>
@endforelse
</tbody>
</table>
</div>
@include('admin.pagination', ['page' => $items])
@endsection
