<?php $__env->startSection('title', $item->exists ? 'Edit menu item' : 'New menu item'); ?>
<?php $__env->startSection('content'); ?>
<a href="/admin?tab=menu">Back to menu items</a>
<h1><?php echo e($item->exists ? 'Edit menu item' : 'Add menu item'); ?></h1>
<section class="panel narrow">
<form method="post" action="<?php echo e($item->exists ? '/admin/menu/'.$item->id : '/admin/menu'); ?>" enctype="multipart/form-data" class="fields">
    <?php echo csrf_field(); ?>
    <?php if($item->exists): ?> <?php echo method_field('PATCH'); ?> <?php endif; ?>
    <label>English name <input name="name_en" value="<?php echo e(old('name_en', $item->name_en)); ?>" maxlength="100" required></label>
    <label>Khmer name <input name="name_km" value="<?php echo e(old('name_km', $item->name_km)); ?>" maxlength="100" required lang="km"></label>
    <?php
        $currentCategory = old('category', $selectedCategory);
        $isDrink = ($categories->firstWhere('slug', $currentCategory) ?? $categories->first())?->is_drink;
    ?>
    <div class="row">
        <label>Category <select name="category" required>
            <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <option value="<?php echo e($category->slug); ?>" data-is-drink="<?php echo e($category->is_drink ? '1' : '0'); ?>" <?php if($currentCategory === $category->slug): echo 'selected'; endif; ?>><?php echo e($category->name_en); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select></label>
        <label>Served <select name="temperature">
            <option value="">Select serving option</option>
            <?php $__currentLoopData = $servingOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <option value="<?php echo e($option->slug); ?>" <?php if(old('temperature', $selectedServingOption) === $option->slug): echo 'selected'; endif; ?>><?php echo e($option->name_en); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select></label>
    </div>
    <fieldset class="item-prices">
        <legend>Prices (USD)</legend>
        <div class="row">
            <?php $__currentLoopData = ['S' => 'price_s', 'M' => 'price', 'L' => 'price_l']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $size => $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php
                    $sizeOnly = $size !== 'M';
                ?>
                <label <?php if($sizeOnly): ?> data-size-price <?php endif; ?> <?php if($sizeOnly && !$isDrink): ?> hidden <?php endif; ?>>
                    <?php if($sizeOnly): ?>
                        <?php echo e($size); ?>

                    <?php else: ?>
                        <span data-primary-price-label><?php echo e($isDrink ? 'M' : 'Price'); ?></span>
                    <?php endif; ?>
                    <input name="<?php echo e($field); ?>" type="number" step="0.01" min="0" max="99999.99"
                        value="<?php echo e(old($field, $item->exists && (!$sizeOnly || $item->temperature !== null) ? number_format($item->priceForSize($size) / 100, 2, '.', '') : '')); ?>"
                        <?php if($sizeOnly && !$isDrink): echo 'disabled'; endif; ?> <?php if(!$sizeOnly || $isDrink): echo 'required'; endif; ?>>
                </label>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </fieldset>
    <?php
        $addOptions = [
            'item' => $item->exists ? $item : null,
            'category' => old('category', $selectedCategory),
            'served' => old('temperature', $selectedServingOption),
        ];
    ?>
    <details class="item-add">
        <summary class="button secondary">Add</summary>
        <div class="row">
            <a href="<?php echo e(route('admin.menu.categories.new', $addOptions)); ?>">Category</a>
            <a href="<?php echo e(route('admin.menu.serving-options.new', $addOptions)); ?>">Serving</a>
        </div>
    </details>
    <?php if($item->posterUrl()): ?> <img class="poster" src="<?php echo e($item->posterUrl()); ?>" alt="Current menu poster"> <?php endif; ?>
    <label>Poster image <input type="file" name="poster" accept="image/jpeg,image/png,image/webp">
    <small>JPG, PNG, or WebP. Maximum 4 MB.</small></label>
    <input type="hidden" name="active" value="0">
    <label class="check"><input type="checkbox" name="active" value="1" <?php if(old('active', $item->active)): echo 'checked'; endif; ?>> Visible in the Mini App</label>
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
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/admin/item.blade.php ENDPATH**/ ?>