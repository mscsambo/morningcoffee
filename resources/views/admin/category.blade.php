@extends('admin.layout')
@section('title', 'Add category')
@section('content')
<a href="{{ $backUrl }}">Back to menu item</a>
<h1>Add category</h1>
<section class="panel narrow">
<form method="post" action="{{ $saveUrl }}" class="fields">
    @csrf
    <label>English name <input name="name_en" value="{{ old('name_en') }}" maxlength="100" required></label>
    <label>Khmer name <input name="name_km" value="{{ old('name_km') }}" maxlength="100" required lang="km"></label>
    <label>Category type
        <select name="is_drink" required>
            <option value="">Choose a type</option>
            <option value="1" @selected(old('is_drink') === '1')>Drinks</option>
            <option value="0" @selected(old('is_drink') === '0')>Food</option>
        </select>
    </label>
    <button>Save category</button>
</form>
</section>
@endsection
