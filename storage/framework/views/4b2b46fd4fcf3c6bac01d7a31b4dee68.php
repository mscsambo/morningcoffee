<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="Order <?php echo e(config('app.name')); ?> for pickup in Phnom Penh">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo e(config('app.name')); ?> | Pickup Menu</title>
    <link rel="stylesheet" href="/style.css?v=<?php echo e(filemtime(public_path('style.css'))); ?>">
</head>
<body>
<header class="top">
    <div class="container top-inner">
        <a href="/" class="brand"><span class="mark" aria-hidden="true">☕︎</span><span><?php echo e(config('app.name')); ?></span></a>
        <button type="button" id="language" class="language">ខ្មែរ</button>
    </div>
</header>

<main class="container storefront">
  <div id="shop-screen">
    <?php
        $featuredPoster = $featured?->posterUrl();
    ?>
    <section class="hero<?php echo e($featuredPoster ? ' has-photo' : ''); ?>" aria-labelledby="store-heading">
        <div class="hero-copy">
            <p class="hero-location" data-en="Pickup in BKK1, Phnom Penh" data-km="មកយកនៅបឹងកេងកង១ ភ្នំពេញ">Pickup in BKK1, Phnom Penh</p>
            <h1 id="store-heading" data-en="Coffee, on your way." data-km="កាហ្វេ សម្រាប់ដំណើររបស់អ្នក។">Coffee, on your way.</h1>
            <p class="hero-description" data-en="Order ahead and pay when you pick up." data-km="កម្មង់ជាមុន ហើយបង់ប្រាក់ពេលមកយក។">Order ahead and pay when you pick up.</p>
            <a href="#menu" class="hero-link">
                <span data-en="Browse menu" data-km="មើលម៉ឺនុយ">Browse menu</span><span aria-hidden="true">↓</span>
            </a>
        </div>
        <?php if($featuredPoster): ?>
        <?php
            $featuredSizePrices = $featured->sizePrices();
            $featuredPrice = $featuredSizePrices ? min($featuredSizePrices) : $featured->priceForSize();
        ?>
        <div class="hero-visual">
            <img class="hero-photo" src="<?php echo e($featuredPoster); ?>" alt="" fetchpriority="high">
            <button type="button" class="featured" id="featured" data-featured="<?php echo e($featured->id); ?>">
                <span data-en="<?php echo e($featured->name_en); ?>" data-km="<?php echo e($featured->name_km); ?>"><?php echo e($featured->name_en); ?></span>
                <span class="featured-price">
                    <?php if($featuredSizePrices && max($featuredSizePrices) > $featuredPrice): ?>
                        <span data-en="From" data-km="ចាប់ពី">From</span>
                    <?php endif; ?>
                    $<?php echo e(number_format($featuredPrice / 100, 2)); ?>

                </span>
                <span aria-hidden="true">↗</span>
            </button>
        </div>
        <?php endif; ?>
    </section>

    <section class="menu" id="menu" aria-labelledby="menu-title">
        <div class="menu-head">
            <h2 id="menu-title" data-en="The menu" data-km="ម៉ឺនុយ">The menu</h2>
            <nav class="filters" id="filters" aria-label="Menu categories"></nav>
        </div>
        <div class="products" id="products"></div>
    </section>
  </div>

    <section class="account-screen" id="order-screen" aria-labelledby="order-heading" hidden>
        <h1 id="order-heading" data-en="Your orders" data-km="ការកម្មង់របស់អ្នក">Your orders</h1>
        <p class="account-status" id="order-status" role="status"></p>
        <div class="order-history" id="order-history"></div>
        <button type="button" class="plain" id="order-more" hidden>Load older orders</button>
    </section>

    <section class="account-screen" id="profile-screen" aria-labelledby="profile-heading" hidden>
        <h1 id="profile-heading" data-en="Profile" data-km="ព័ត៌មានផ្ទាល់ខ្លួន">Profile</h1>
        <div id="profile-content"></div>
        <p class="account-status" id="profile-status" role="status"></p>
    </section>
</main>

<div class="cart" id="cart-tray" hidden>
    <button type="button" id="cart" disabled></button>
</div>
<nav class="bottom-nav" id="bottom-nav" aria-label="Mini App navigation">
    <div class="bottom-nav-inner">
        <button type="button" data-screen="shop" aria-controls="shop-screen" aria-current="page">
            <span class="nav-icon shop-icon" aria-hidden="true"></span>
            <span data-en="Shop" data-km="ហាង">Shop</span>
        </button>
        <button type="button" data-screen="order" aria-controls="order-screen">
            <span class="nav-icon order-icon" aria-hidden="true"></span>
            <span data-en="Order" data-km="ការកម្មង់">Order</span>
        </button>
        <button type="button" data-screen="profile" aria-controls="profile-screen">
            <span class="nav-icon profile-icon" aria-hidden="true"></span>
            <span data-en="Profile" data-km="គណនី">Profile</span>
        </button>
    </div>
</nav>
<dialog id="dialog"><div id="panel"></div></dialog>
<div id="notice" role="status" aria-live="polite"></div>
<script>
window.shopConfig = <?php echo e(Illuminate\Support\Js::from([
    'menu' => $menu, 'categories' => $categories, 'localCheckout' => $localCheckout,
    'servingOptions' => $servingOptions,
    'sizes' => $sizes, 'sweetness' => $sweetness,
    'pickupMinutes' => $pickupMinutes,
])); ?>;
</script>
<?php if(!$localCheckout): ?>
<script src="https://telegram.org/js/telegram-web-app.js" defer></script>
<?php endif; ?>
<script src="/app.js?v=<?php echo e(filemtime(public_path('app.js'))); ?>" defer></script>
</body>
</html>
<?php /**PATH D:\Yuth\Kroma_Coffee_Laravel\resources\views/shop.blade.php ENDPATH**/ ?>