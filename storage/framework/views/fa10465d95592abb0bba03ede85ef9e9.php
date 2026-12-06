<?php $__env->startSection('title', 'Orders'); ?>
<?php $__env->startSection('content'); ?>
<h1>Pickup orders</h1>
<div class="panel table-wrap">
<table>
<thead><tr><th scope="col">Order</th><th scope="col">Items</th><th scope="col">Total</th><th scope="col">Pickup (Phnom Penh)</th><th scope="col">Status</th></tr></thead>
<tbody>
<?php $__empty_1 = true; $__currentLoopData = $orders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $order): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<tr>
<td><strong>KC-<?php echo e($order->id); ?></strong><small><?php echo e(str_starts_with($order->customer_key, 'telegram:') ? 'Telegram' : 'Local test'); ?></small></td>
<td><?php $__currentLoopData = $order->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<div><?php echo e($item['qty']); ?> × <?php echo e($item['name_en']); ?> <?php if($item['size']): ?> <small><?php echo e($item['size']); ?> · <?php echo e($item['sugar']); ?>% sweetness</small> <?php endif; ?></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></td>
<td>$<?php echo e(number_format($order->total_cents / 100, 2)); ?></td>
<td><?php echo e($order->pickup_at->setTimezone('Asia/Phnom_Penh')->format('d M Y, H:i')); ?></td>
<td><form class="row" method="post" action="/admin/orders/<?php echo e($order->id); ?>"><?php echo csrf_field(); ?> <?php echo method_field('PATCH'); ?>
<select name="status" aria-label="Status for KC-<?php echo e($order->id); ?>">
<?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?> <option value="<?php echo e($status); ?>" <?php if($order->status === $status): echo 'selected'; endif; ?>><?php echo e(ucfirst($status)); ?></option> <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</select><button>Save</button></form></td>
</tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
<tr><td colspan="5">Orders will appear here after checkout.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
<?php echo $__env->make('admin.pagination', ['page' => $orders], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/admin/orders.blade.php ENDPATH**/ ?>