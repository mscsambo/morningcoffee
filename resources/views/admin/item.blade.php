@extends('admin.layout')
@section('title', $item->exists ? 'Edit menu item' : 'New menu item')
@section('content')
<a href="/admin?tab=menu">Back to menu items</a>
<h1>{{ $item->exists ? 'Edit menu item' : 'Add menu item' }}</h1>
<section class="panel narrow">
<form method="post" action="{{ $item->exists ? '/admin/menu/'.$item->id : '/admin/menu' }}" enctype="multipart/form-data" class="fields">
    @csrf
    @if ($item->exists) @method('PATCH') @endif
    <label>English name <input name="name_en" value="{{ old('name_en', $item->name_en) }}" maxlength="100" required></label>
    <label>Khmer name <input name="name_km" value="{{ old('name_km', $item->name_km) }}" maxlength="100" required lang="km"></label>
    @php
        $currentCategory = old('category', $selectedCategory);
        $isDrink = ($categories->firstWhere('slug', $currentCategory) ?? $categories->first())?->is_drink;
    @endphp
    <div class="row">
        <label>Category <select name="category" required>
            @foreach ($categories as $category)
            <option value="{{ $category->slug }}" data-is-drink="{{ $category->is_drink ? '1' : '0' }}" @selected($currentCategory === $category->slug)>{{ $category->name_en }}</option>
            @endforeach
        </select></label>
        <label>Served <select name="temperature">
            <option value="">Select serving option</option>
            @foreach ($servingOptions as $option)
            <option value="{{ $option->slug }}" @selected(old('temperature', $selectedServingOption) === $option->slug)>{{ $option->name_en }}</option>
            @endforeach
        </select></label>
    </div>
    <fieldset class="item-prices">
        <legend>Prices (USD)</legend>
        <div class="row">
            @foreach (['S' => 'price_s', 'M' => 'price', 'L' => 'price_l'] as $size => $field)
                @php
                    $sizeOnly = $size !== 'M';
                @endphp
                <label @if ($sizeOnly) data-size-price @endif @if ($sizeOnly && !$isDrink) hidden @endif>
                    @if ($sizeOnly)
                        {{ $size }}
                    @else
                        <span data-primary-price-label>{{ $isDrink ? 'M' : 'Price' }}</span>
                    @endif
                    <input name="{{ $field }}" type="number" step="0.01" min="0" max="99999.99"
                        value="{{ old($field, $item->exists && (!$sizeOnly || $item->temperature !== null) ? number_format($item->priceForSize($size) / 100, 2, '.', '') : '') }}"
                        @disabled($sizeOnly && !$isDrink) @required(!$sizeOnly || $isDrink)>
                </label>
            @endforeach
        </div>
    </fieldset>
    @php
        $addOptions = [
            'item' => $item->exists ? $item : null,
            'category' => old('category', $selectedCategory),
            'served' => old('temperature', $selectedServingOption),
        ];
    @endphp
    <details class="item-add">
        <summary class="button secondary">Add</summary>
        <div class="row">
            <a href="{{ route('admin.menu.categories.new', $addOptions) }}">Category</a>
            <a href="{{ route('admin.menu.serving-options.new', $addOptions) }}">Serving</a>
        </div>
    </details>
    @if ($item->posterUrl()) <img class="poster" src="{{ $item->posterUrl() }}" alt="Current menu poster"> @endif
    <label>Poster image <input type="file" name="poster" accept="image/jpeg,image/png,image/webp">
    <small>JPG, PNG, or WebP. Maximum 4 MB.</small></label>
    <input type="hidden" name="active" value="0">
    <label class="check"><input type="checkbox" name="active" value="1" @checked(old('active', $item->active))> Visible in the Mini App</label>
    <button>Save menu item</button>
</form>
</section>
<script>
    const categorySelect = document.querySelector('select[name="category"]');
    const sizePrices = document.querySelectorAll('[data-size-price]');
    const primaryPriceLabel = document.querySelector('[data-primary-price-label]');

    function updatePriceFields() {
        const isDrink = categorySelect.selectedOptions[0]?.dataset.isDrink === '1';
        primaryPriceLabel.textContent = isDrink ? 'M' : 'Price';
        sizePrices.forEach(label => {
            const input = label.querySelector('input');
            label.hidden = !isDrink;
            input.disabled = !isDrink;
            input.required = isDrink;
        });
    }

    categorySelect.addEventListener('change', updatePriceFields);
    updatePriceFields();
</script>
@endsection
