@extends('admin.layout')
@section('title', 'Add serving option')
@section('content')
<a href="{{ $backUrl }}">Back to menu item</a>
<h1>Add serving option</h1>
<section class="panel narrow">
<form method="post" action="{{ $saveUrl }}" class="fields">
    @csrf
    <label>English name <input name="name_en" value="{{ old('name_en') }}" maxlength="100" required></label>
    <label>Khmer name <input name="name_km" value="{{ old('name_km') }}" maxlength="100" required lang="km"></label>
    <button>Save serving option</button>
</form>
</section>
@endsection
