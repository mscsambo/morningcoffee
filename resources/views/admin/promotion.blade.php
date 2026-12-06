@extends('admin.layout')
@section('title', 'Promotion preview')
@section('content')
<a href="/admin?tab=promotions">Back to promotions</a>
<h1>Promotion preview</h1>
<section class="panel narrow">
<p class="message">{{ $promotion->message_en }}</p>
@if ($promotion->message_km) <p class="message" lang="km">{{ $promotion->message_km }}</p> @endif
<small>Every message includes instructions to opt out with /stopoffers.</small>
@if ($promotion->queued_at)
<dl>
@foreach (['pending' => 'Queued', 'sending' => 'In progress', 'sent' => 'Delivered', 'failed' => 'Failed', 'skipped' => 'Unsubscribed before delivery'] as $state => $label)
<div class="row"><dt>{{ $label }}</dt><dd>{{ $counts[$state] ?? 0 }}</dd></div>
@endforeach
</dl>
@else
<form action="/admin/promotions/{{ $promotion->id }}/queue" method="post" class="fields">
    @csrf
    <p>{{ $subscribers }} opted-in {{ Str::plural('subscriber', $subscribers) }}.</p>
    <button @disabled(!$subscribers)>Queue broadcast</button>
</form>
@endif
</section>
@endsection
