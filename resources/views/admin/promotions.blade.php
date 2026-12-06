@extends('admin.layout')
@section('title', 'Promotions')
@section('content')
<h1>Promotion broadcasts</h1>
<p>{{ $subscribers }} Telegram {{ Str::plural('subscriber', $subscribers) }} opted in to offers.</p>
<section class="panel narrow">
<h2>New promotion</h2>
<form method="post" action="/admin/promotions" class="fields">
    @csrf
    <label>English message <textarea name="message_en" maxlength="1600" rows="4" required>{{ old('message_en') }}</textarea></label>
    <label>Khmer message (optional) <textarea name="message_km" maxlength="1600" rows="4" lang="km">{{ old('message_km') }}</textarea></label>
    <button>Save draft and preview</button>
</form>
</section>
<h2>Saved promotions</h2>
<div class="panel table-wrap"><table>
<thead><tr><th scope="col">Promotion</th><th scope="col">State</th><th scope="col">Details</th></tr></thead>
<tbody>
@forelse ($promotions as $promotion)
<tr><td>{{ Str::limit($promotion->message_en, 90) }}</td><td>{{ $promotion->queued_at ? 'Queued' : 'Draft' }}</td><td><a href="/admin/promotions/{{ $promotion->id }}">View</a></td></tr>
@empty
<tr><td colspan="3">No promotions yet.</td></tr>
@endforelse
</tbody></table></div>
@include('admin.pagination', ['page' => $promotions])
@endsection
