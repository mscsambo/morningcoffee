<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') · {{ config('app.name') }}</title>
<link rel="stylesheet" href="/admin.css">
</head>
<body>
<header class="top"><a href="/admin" class="brand">{{ config('app.name') }} <span>Admin</span></a>
@if (session()->has('shop_admin_id'))
<nav aria-label="Admin sections"><a href="/admin">Orders</a><a href="/admin?tab=menu">Menu items</a><a href="/admin?tab=promotions">Promotions</a></nav>
<form action="/admin/logout" method="post">@csrf <button class="secondary">Sign out</button></form>
@endif
</header>
<main>
@if (session('notice')) <p class="notice" role="status">{{ session('notice') }}</p> @endif
@if ($errors->any())
<div class="error" role="alert"><ul>@foreach ($errors->all() as $message) <li>{{ $message }}</li> @endforeach</ul></div>
@endif
@yield('content')
</main>
</body>
</html>
