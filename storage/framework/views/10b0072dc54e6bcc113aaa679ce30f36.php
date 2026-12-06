<?php $__env->startSection('title', 'Add serving option'); ?>
<?php $__env->startSection('content'); ?>
<a href="<?php echo e($backUrl); ?>">Back to menu item</a>
<h1>Add serving option</h1>
<section class="panel narrow">
<form method="post" action="<?php echo e($saveUrl); ?>" class="fields">
    <?php echo csrf_field(); ?>
    <label>English name <input name="name_en" value="<?php echo e(old('name_en')); ?>" maxlength="100" required></label>
    <label>Khmer name <input name="name_km" value="<?php echo e(old('name_km')); ?>" maxlength="100" required lang="km"></label>
    <button>Save serving option</button>
</form>
</section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/admin/serving-option.blade.php ENDPATH**/ ?>