<?php $__env->startSection('title', 'Sign in'); ?>
<?php $__env->startSection('content'); ?>
<section class="panel narrow">
    <h1>Admin sign in</h1>
    <form method="post" action="/admin/login" class="fields">
        <?php echo csrf_field(); ?>
        <label>Email <input type="email" name="email" value="<?php echo e(old('email')); ?>" required autocomplete="username"></label>
        <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
        <button>Sign in</button>
    </form>
</section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/admin/login.blade.php ENDPATH**/ ?>