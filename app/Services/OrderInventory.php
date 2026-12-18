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

            $items = $locked->items()->get();
            $products = [];
            foreach ($items as $item) {
                $product = Product::query()->lockForUpdate()->find($item->product_id);
                if (! $product) {
                    throw new InventoryException("Product #{$item->product_id} no longer exists.");
                }
                if ($product->stock_quantity < $item->quantity) {
                    throw new InventoryException("Insufficient stock for {$product->name}.");
                }
                $products[] = [$product, $item->quantity];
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
            foreach ($locked->items()->get() as $item) {
                Product::withTrashed()->whereKey($item->product_id)->lockForUpdate()->first()
                    ?->increment('stock_quantity', $item->quantity);
            }
            $locked->forceFill(['inventory_restocked_at' => now()])->save();
        });
    }
}
