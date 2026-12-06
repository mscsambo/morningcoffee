<?php $__env->startSection('title', 'Menu items'); ?>
<?php $__env->startSection('content'); ?>
<div class="page-head"><h1>Menu items</h1><a class="button" href="/admin/menu/new">Add item</a></div>
<div class="panel table-wrap">
<table>
<thead><tr><th scope="col">Item</th><th scope="col">Category</th><th scope="col">Price</th><th scope="col">Availability</th><th scope="col">Edit</th></tr></thead>
<tbody>
<?php $__empty_1 = true; $__currentLoopData = $items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<tr><td><div class="item-name">
<?php if($item->posterUrl()): ?> <img src="<?php echo e($item->posterUrl()); ?>" alt="" width="54" height="54"> <?php endif; ?>
<div><strong><?php echo e($item->name_en); ?></strong><small lang="km"><?php echo e($item->name_km); ?></small></div>
</div></td><td><?php echo e($item->menuCategory?->name_en ?? $item->category); ?></td>
<td>
<?php $__empty_2 = true; $__currentLoopData = $item->sizePrices(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $size => $price): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_2 = false; ?>
<div><?php echo e($size); ?> $<?php echo e(number_format($price / 100, 2)); ?></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_2): ?>
$<?php echo e(number_format($item->priceForSize() / 100, 2)); ?>

<?php endif; ?>
</td>
<td><?php echo e($item->active ? 'Visible' : 'Hidden'); ?></td>
<td><a href="/admin/menu/<?php echo e($item->id); ?>/edit">Edit</a></td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
<tr><td colspan="5">No items yet.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
<?php echo $__env->make('admin.pagination', ['page' => $items], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/admin/menu.blade.php ENDPATH**/ ?>