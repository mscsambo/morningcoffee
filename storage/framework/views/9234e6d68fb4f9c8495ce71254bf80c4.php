<?php $__env->startSection('title', 'Add category'); ?>
<?php $__env->startSection('content'); ?>
<a href="<?php echo e($backUrl); ?>">Back to menu item</a>
<h1>Add category</h1>
<section class="panel narrow">
<form method="post" action="<?php echo e($saveUrl); ?>" class="fields">
    <?php echo csrf_field(); ?>
    <label>English name <input name="name_en" value="<?php echo e(old('name_en')); ?>" maxlength="100" required></label>
    <label>Khmer name <input name="name_km" value="<?php echo e(old('name_km')); ?>" maxlength="100" required lang="km"></label>
    <label>Category type
        <select name="is_drink" required>
            <option value="">Choose a type</option>
            <option value="1" <?php if(old('is_drink') === '1'): echo 'selected'; endif; ?>>Drinks</option>
            <option value="0" <?php if(old('is_drink') === '0'): echo 'selected'; endif; ?>>Food</option>
        </select>
    </label>
    <button>Save category</button>
</form>
</section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/admin/category.blade.php ENDPATH**/ ?>