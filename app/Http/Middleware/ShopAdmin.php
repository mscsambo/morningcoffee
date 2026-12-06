<?php

namespace App\Http\Middleware;

use App\Http\Controllers\AdminController;
use Closure;
use Illuminate\Http\Request;

class ShopAdmin
{
    public function handle(Request $request, Closure $next)
    {
        return app(AdminController::class)->signedIn($request) ? $next($request) : redirect('/admin/login');
    }
}
