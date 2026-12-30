<?php

namespace App\Services;

use App\Exceptions\InventoryException;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class OrderInventory
{
    public function commit(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->inventory_committed_at) {
                return;
            }

            $quantities = $locked->items()->get()
                ->groupBy('product_id')
                ->map(fn ($items): int => (int) $items->sum('quantity'))
                ->sortKeys();
            $products = [];
            foreach ($quantities as $productId => $quantity) {
                $product = Product::query()->lockForUpdate()->find($productId);
                if (! $product) {
                    throw new InventoryException("Product #{$productId} no longer exists.");
                }
                if ($product->stock_quantity < $quantity) {
                    throw new InventoryException("Insufficient stock for {$product->name} across all configurations.");
                }
                $products[] = [$product, $quantity];
            }

            foreach ($products as [$product, $quantity]) {
                $product->decrement('stock_quantity', $quantity);
            }
            $locked->forceFill(['inventory_committed_at' => now()])->save();
        });
    }

    public function restock(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->inventory_committed_at || $locked->inventory_restocked_at) {
                return;
            }
            $quantities = $locked->items()->get()
                ->groupBy('product_id')
                ->map(fn ($items): int => (int) $items->sum('quantity'))
                ->sortKeys();
            foreach ($quantities as $productId => $quantity) {
                Product::withTrashed()->whereKey($productId)->lockForUpdate()->first()
                    ?->increment('stock_quantity', $quantity);
            }
            $locked->forceFill(['inventory_restocked_at' => now()])->save();
        });
    }
}
