<?php

namespace App\Http\Controllers;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\ServingOption;
use App\Services\OrderWorkflow;
use App\Services\PromotionQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminController
{
    public function login(Request $request)
    {
        return $this->signedIn($request) ? redirect('/admin') : view('admin.login');
    }

    public function authenticate(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255']);
        $admin = DB::table('shop_admins')->where('email', strtolower($data['email']))->first();
        if (!$admin || !Hash::check($data['password'], $admin->password)) {
            return back()->withErrors(['email' => 'The email or password is incorrect.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->put('shop_admin_id', $admin->id);

        return redirect('/admin');
    }

    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }

    public function dashboard(Request $request)
    {
        $tab = $request->query('tab', 'orders');
        return match ($tab) {
            'menu' => view('admin.menu', ['items' => MenuItem::with('menuCategory')->orderBy('id')->paginate(40)]),
            'promotions' => view('admin.promotions', [
                'promotions' => DB::table('promotions')->latest('id')->paginate(20),
                'subscribers' => DB::table('offer_subscribers')->where('subscribed', true)->count(),
            ]),
            default => view('admin.orders', ['orders' => Order::latest('id')->paginate(25)]),
        };
    }

    public function orderStatus(Request $request, Order $order, OrderWorkflow $workflow)
    {
        $data = $request->validate(['status' => ['required', Rule::in([...array_keys(Order::STAFF_ACTIONS), 'cancelled'])]]);
        $status = $data['status'];
        $number = $order->number();
        if (!$workflow->change($order, $status)) {
            return back()->with('notice', "Order {$number} is already {$status}.");
        }
        $notifications = $workflow->notify($order);
        $failed = array_keys(array_filter($notifications, fn ($sent) => $sent === false));
        $notice = "Order {$number} marked {$status}.";
        if ($failed) {
            return back()->withErrors(['status' => $notice.' Telegram notification failed for: '.implode(', ', $failed).'.']);
        }

        return back()->with('notice', $notice.($notifications['customer'] ? ' Customer notified in Telegram.' : ''));
    }

    public function newItem(Request $request)
    {
        return $this->itemForm($request, new MenuItem(['active' => true]));
    }

    public function editItem(Request $request, MenuItem $item)
    {
        return $this->itemForm($request, $item);
    }

    private function itemForm(Request $request, MenuItem $item)
    {
        return view('admin.item', [
            'item' => $item,
            'categories' => MenuCategory::orderBy('id')->get(),
            'servingOptions' => ServingOption::orderBy('id')->get(),
            'selectedCategory' => $request->query('category', $item->category ?? 'coffee'),
            'selectedServingOption' => $request->query('served', $item->temperature),
        ]);
    }

    public function newCategory(Request $request, ?MenuItem $item = null)
    {
        $options = $this->menuItemOptions($request, $item);
        return view('admin.category', [
            'backUrl' => $this->menuItemFormUrl($item, $options),
            'saveUrl' => route('admin.menu.categories.store', $options),
        ]);
    }

    public function storeCategory(Request $request, ?MenuItem $item = null)
    {
        $data = $request->validate([
            'name_en' => 'required|string|max:100',
            'name_km' => 'required|string|max:100',
            'is_drink' => 'required|boolean',
        ]);
        $slug = Str::slug($data['name_en'], '-', null, []);
        if ($slug === '') {
            throw ValidationException::withMessages(['name_en' => 'Use at least one letter or number in the English name.']);
        }

        $duplicateName = 'A category with a similar English name already exists.';
        if (MenuCategory::whereRaw('LOWER(name_en) = ?', [Str::lower($data['name_en'])])->exists()) {
            throw ValidationException::withMessages(['name_en' => $duplicateName]);
        }

        try {
            MenuCategory::create($data + ['slug' => $slug]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name_en' => $duplicateName]);
        }

        $options = $this->menuItemOptions($request, $item);
        $options['category'] = $slug;
        return redirect($this->menuItemFormUrl($item, $options))
            ->with('notice', 'Category added and selected below.');
    }

    public function newServingOption(Request $request, ?MenuItem $item = null)
    {
        $options = $this->menuItemOptions($request, $item);
        return view('admin.serving-option', [
            'backUrl' => $this->menuItemFormUrl($item, $options),
            'saveUrl' => route('admin.menu.serving-options.store', $options),
        ]);
    }

    public function storeServingOption(Request $request, ?MenuItem $item = null)
    {
        $data = $request->validate([
            'name_en' => 'required|string|max:100',
            'name_km' => 'required|string|max:100',
        ]);
        $slug = Str::slug($data['name_en'], '-', null, []);
        if ($slug === '') {
            throw ValidationException::withMessages(['name_en' => 'Use at least one letter or number in the English name.']);
        }

        try {
            ServingOption::create($data + ['slug' => $slug]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name_en' => 'A serving option with a similar English name already exists.']);
        }

        $options = $this->menuItemOptions($request, $item);
        $options['served'] = $slug;
        return redirect($this->menuItemFormUrl($item, $options))
            ->with('notice', 'Serving option added and selected below.');
    }

    private function menuItemOptions(Request $request, ?MenuItem $item): array
    {
        return ['item' => $item, 'category' => $request->query('category'), 'served' => $request->query('served')];
    }

    private function menuItemFormUrl(?MenuItem $item, array $options): string
    {
        return route($item ? 'admin.menu.edit' : 'admin.menu.new', $options);
    }

    public function storeItem(Request $request)
    {
        return $this->saveItem($request, new MenuItem);
    }

    public function updateItem(Request $request, MenuItem $item)
    {
        return $this->saveItem($request, $item);
    }

    public function poster(MenuItem $item)
    {
        abort_unless($item->poster && Storage::disk('local')->exists($item->poster), 404);

        return response()->file(Storage::disk('local')->path($item->poster), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function createPromotion(Request $request)
    {
        $data = $request->validate(['message_en' => 'required|string|max:1600', 'message_km' => 'nullable|string|max:1600']);
        $id = DB::table('promotions')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        return redirect('/admin/promotions/'.$id)->with('notice', 'Promotion saved as a draft.');
    }

    public function promotion(int $promotion)
    {
        $draft = DB::table('promotions')->find($promotion);
        abort_unless($draft, 404);
        return view('admin.promotion', [
            'promotion' => $draft,
            'subscribers' => DB::table('offer_subscribers')->where('subscribed', true)->count(),
            'counts' => DB::table('promotion_deliveries')->where('promotion_id', $promotion)
                ->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state'),
        ]);
    }

    public function queuePromotion(int $promotion, PromotionQueue $queue)
    {
        if (!config('shop.telegram_token')) {
            return back()->withErrors(['promotion' => 'Configure the Telegram bot before queueing a promotion.']);
        }

        return $queue->queue($promotion) ? back()->with('notice', 'Promotion queued for delivery.') : back()->withErrors([
            'promotion' => 'This promotion was already queued or there are no subscribers.',
        ]);
    }

    public function signedIn(Request $request): bool
    {
        return $request->session()->has('shop_admin_id')
            && DB::table('shop_admins')->where('id', $request->session()->get('shop_admin_id'))->exists();
    }

    private function saveItem(Request $request, MenuItem $item)
    {
        $data = $request->validate([
            'name_en' => 'required|string|max:100',
            'name_km' => 'required|string|max:100',
            'category' => ['required', 'string', 'max:150'],
            'temperature' => ['nullable', 'string', 'max:100'],
            'poster' => ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp'])->max('4mb')],
            'active' => 'required|boolean',
        ]);

        $category = MenuCategory::where('slug', $data['category'])->first();
        if (!$category) {
            throw ValidationException::withMessages(['category' => 'Select a valid category.']);
        }
        $amount = MenuItem::PRICE_RULE;
        $prices = $request->validate([
            'price' => ['required', $amount],
            'price_s' => [Rule::excludeIf(!$category->is_drink), 'required', $amount],
            'price_l' => [Rule::excludeIf(!$category->is_drink), 'required', $amount],
        ], [], [
            'price' => $category->is_drink ? 'M price' : 'price',
            'price_s' => 'S price',
            'price_l' => 'L price',
        ]);
        $servingOption = isset($data['temperature'])
            ? ServingOption::where('slug', $data['temperature'])->first()
            : null;
        if (($category->is_drink || isset($data['temperature'])) && !$servingOption) {
            throw ValidationException::withMessages(['temperature' => 'Select a valid serving option.']);
        }

        $poster = $request->file('poster')?->store('menu-posters', 'local');
        if ($poster === false) {
            return back()->withInput()->withErrors(['poster' => 'The poster could not be saved.']);
        }

        $old = $item->poster;
        try {
            $item->fill([
                'name_en' => $data['name_en'],
                'name_km' => $data['name_km'],
                'price_cents' => MenuItem::priceToCents($prices['price']),
                'small_price_cents' => $category->is_drink ? MenuItem::priceToCents($prices['price_s']) : null,
                'large_price_cents' => $category->is_drink ? MenuItem::priceToCents($prices['price_l']) : null,
                'category' => $category->slug,
                'temperature' => $category->is_drink ? $servingOption->slug : null,
                'active' => $request->boolean('active'),
            ]);
            if ($poster) {
                $item->poster = $poster;
            }
            $item->save();
        } catch (Throwable $error) {
            if ($poster) {
                Storage::disk('local')->delete($poster);
            }
            throw $error;
        }

        if ($poster && $old) {
            Storage::disk('local')->delete($old);
        }

        return redirect('/admin?tab=menu')->with('notice', 'Menu item saved.');
    }
}
