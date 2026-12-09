<?php

namespace App\Providers;

use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Setting;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.panel', function ($view) {
            try {
                $threshold = (int) Setting::current()->low_stock_threshold;
                $pendingOrders = Order::query()->where('status', 'pending')->count();
                $lowStock = ProductVariant::query()
                    ->where('is_active', true)
                    ->where('stock', '<=', $threshold)
                    ->count();
            } catch (\Throwable) {
                $pendingOrders = 0;
                $lowStock = 0;
            }

            $view->with([
                'panelPendingOrdersCount' => $pendingOrders,
                'panelLowStockCount' => $lowStock,
            ]);
        });
    }
}
