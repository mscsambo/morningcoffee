@extends('admin.layout')
@section('title', 'Import items')
@section('content')
<div class="page-head">
    <h1>Import items</h1>
    <a href="/admin?tab=menu">Back to menu items</a>
</div>
<section class="panel narrow">
    <a class="button secondary" href="{{ route('admin.menu.import.template') }}">Download sample Excel file</a>
    <p>Replace the sample rows on the <strong>Items</strong> sheet with your products. Keep the first row as it is. You can upload up to 500 new items at a time.</p>
    <form class="fields" method="post" action="{{ route('admin.menu.import.store') }}" enctype="multipart/form-data">
        @csrf
        <label>Excel workbook (.xlsx)
            <input type="file" name="workbook" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
        </label>
        <button type="submit">Import items</button>
    </form>
</section>
<section class="panel narrow import-guide">
    <h2>Category and serving values</h2>
    <ul>
        @foreach ($categories as $category)
        <li>{{ $category->name_en }} (<code>{{ $category->slug }}</code>) · {{ $category->is_drink ? 'drink' : 'standard' }}</li>
        @endforeach
    </ul>
    <p>Use the English category name or slug. New categories use the supplied type and Khmer category name, if provided.</p>
    <p>Available serving values: <strong>{{ $servingOptions->implode(', ') }}</strong>.</p>
</section>
@endsection
