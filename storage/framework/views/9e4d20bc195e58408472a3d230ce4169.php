<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $__env->yieldContent('title'); ?> · <?php echo e(config('app.name')); ?></title>
<link rel="stylesheet" href="/admin.css">
</head>
<body>
<header class="top"><a href="/admin" class="brand"><?php echo e(config('app.name')); ?> <span>Admin</span></a>
<?php if(session()->has('shop_admin_id')): ?>
<nav aria-label="Admin sections"><a href="/admin">Orders</a><a href="/admin?tab=menu">Menu items</a><a href="/admin?tab=promotions">Promotions</a></nav>
<form action="/admin/logout" method="post"><?php echo csrf_field(); ?> <button class="secondary">Sign out</button></form>
<?php endif; ?>
</header>
<main>
<?php if(session('notice')): ?> <p class="notice" role="status"><?php echo e(session('notice')); ?></p> <?php endif; ?>
<?php if($errors->any()): ?>
<div class="error" role="alert"><ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $message): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?> <li><?php echo e($message); ?></li> <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div>
<?php endif; ?>
<?php echo $__env->yieldContent('content'); ?>
</main>
</body>
</html>
<?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/admin/layout.blade.php ENDPATH**/ ?>