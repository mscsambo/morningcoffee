<?php if($page->hasPages()): ?>
<nav class="pager" aria-label="Pagination">
    <?php if($page->previousPageUrl()): ?> <a href="<?php echo e($page->withQueryString()->previousPageUrl()); ?>">Previous</a> <?php endif; ?>
    <span>Page <?php echo e($page->currentPage()); ?> of <?php echo e($page->lastPage()); ?></span>
    <?php if($page->nextPageUrl()): ?> <a href="<?php echo e($page->withQueryString()->nextPageUrl()); ?>">Next</a> <?php endif; ?>
</nav>
<?php endif; ?>
<?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/admin/pagination.blade.php ENDPATH**/ ?>