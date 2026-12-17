<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CartController extends Controller
{
    /**
     * Add item to cart
     */
    public function add(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'size' => 'nullable|string',
        ]);

        $product = Product::findOrFail($request->product_id);

        $userId = Auth::id();
        $sessionId = $userId ? null : session()->getId();

        $ownerQuery = Cart::where('product_id', $product->id)
            ->where(function ($query) use ($userId, $sessionId) {
                if ($userId) {
                    $query->where('user_id', $userId);
                } else {
                    $query->where('session_id', $sessionId);
                }
            });

        $stock = (int) $product->stock_quantity;
        $currentQuantity = (int) (clone $ownerQuery)->sum('quantity');
        $requestedQuantity = (int) $request->quantity;

        if ($stock <= 0) {
            return response()->json(['message' => "{$product->name} is out of stock."], 422);
        }

        if ($currentQuantity + $requestedQuantity > $stock) {
            $remaining = max(0, $stock - $currentQuantity);

            return response()->json([
                'message' => $remaining > 0
                    ? "Only {$remaining} unit(s) of {$product->name} can be added to your cart."
                    : "You already have the maximum available quantity of {$product->name} in your cart.",
            ], 422);
        }

        // Check if item already exists in cart
        $existingCart = Cart::where('user_id', $userId)
            ->where('session_id', $sessionId)
            ->where('product_id', $request->product_id)
            ->where('size', $request->size)
            ->first();

        if ($existingCart) {
            // If exists, increment the quantity
            $existingCart->quantity += $request->quantity;
            $existingCart->save();
            $cart = $existingCart;
        } else {
            // If doesn't exist, create new cart item
            $cart = Cart::create([
                'user_id' => $userId,
                'session_id' => $sessionId,
                'product_id' => $request->product_id,
                'size' => $request->size,
                'quantity' => $request->quantity,
            ]);
        }

        return response()->json(['success' => true, 'cart' => $cart]);
    }

    /**
     * Merge guest cart items into authenticated user's cart (atomic)
     */
    public function mergeGuest(Request $request)
    {
        $userId = Auth::id();
        if (!$userId) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        Log::info('mergeGuest called', ['user_id' => $userId, 'payload' => $request->all()]);

        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.size' => 'nullable|string',
        ]);

        $items = $data['items'];

        // Validate stock availability for all incoming items before merging
        $productIds = collect($items)->pluck('product_id')->unique()->values();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');
        $existingTotals = Cart::where('user_id', $userId)
            ->whereIn('product_id', $productIds)
            ->selectRaw('product_id, SUM(quantity) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');

        foreach (collect($items)->groupBy('product_id') as $productId => $rows) {
            $product = $products->get($productId);
            if (!$product) {
                return response()->json(['message' => 'One or more products are no longer available.'], 422);
            }

            $stock = (int) $product->stock_quantity;
            $existingQuantity = (int) ($existingTotals[$productId] ?? 0);
            $incomingQuantity = (int) $rows->sum('quantity');

            if ($stock <= 0) {
                return response()->json(['message' => "{$product->name} is out of stock."], 422);
            }

            if ($existingQuantity + $incomingQuantity > $stock) {
                $remaining = max(0, $stock - $existingQuantity);

                return response()->json([
                    'message' => $remaining > 0
                        ? "Only {$remaining} unit(s) of {$product->name} can be added to your cart."
                        : "You already have the maximum available quantity of {$product->name} in your cart.",
                ], 422);
            }
        }

        DB::beginTransaction();
        try {
            foreach ($items as $it) {
                $existing = Cart::where('user_id', $userId)
                    ->where('product_id', $it['product_id'])
                    ->where('size', $it['size'] ?? null)
                    ->first();

                if ($existing) {
                    $existing->quantity += $it['quantity'];
                    $existing->save();
                } else {
                    Cart::create([
                        'user_id' => $userId,
                        'session_id' => null,
                        'product_id' => $it['product_id'],
                        'size' => $it['size'] ?? null,
                        'quantity' => $it['quantity'],
                    ]);
                }
            }

            DB::commit();
            Log::info('mergeGuest success', ['user_id' => $userId, 'merged_count' => count($items)]);
            return response()->json(['success' => true, 'merged_count' => count($items)]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Failed to merge guest cart: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to merge guest cart'], 500);
        }
    }

    /**
     * Get cart count
     */
    public function count()
    {
        $userId = Auth::id();
        $sessionId = $userId ? null : session()->getId();

        $count = Cart::where(function ($query) use ($userId, $sessionId) {
            if ($userId) {
                $query->where('user_id', $userId);
            } else {
                $query->where('session_id', $sessionId);
            }
        })->sum('quantity');

        return response()->json(['count' => $count]);
    }

    /**
     * Get cart items as JSON (for cart slider)
     */
    public function items()
    {
        $userId = Auth::id();
        $sessionId = $userId ? null : session()->getId();

        $cartItems = Cart::with('product')
            ->where(function ($query) use ($userId, $sessionId) {
                if ($userId) {
                    $query->where('user_id', $userId);
                } else {
                    $query->where('session_id', $sessionId);
                }
            })
            ->get();

        return response()->json(['items' => $cartItems]);
    }

    /**
     * Display cart page
     */
    public function index()
    {
        $userId = Auth::id();
        $sessionId = $userId ? null : session()->getId();

        $cartItems = Cart::with('product')
            ->where(function ($query) use ($userId, $sessionId) {
                if ($userId) {
                    $query->where('user_id', $userId);
                } else {
                    $query->where('session_id', $sessionId);
                }
            })
            ->get();

        return inertia('Cart/Index', [
            'cartItems' => $cartItems,
        ]);
    }

    /**
     * Update cart item quantity
     */
    public function update(Request $request, Cart $cart)
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $product = $cart->product;
        if (!$product) {
            return response()->json(['message' => 'This product is no longer available.'], 422);
        }

        $stock = (int) $product->stock_quantity;
        if ($stock <= 0) {
            return response()->json(['message' => "{$product->name} is out of stock."], 422);
        }

        $otherQuantity = (int) Cart::where('product_id', $cart->product_id)
            ->where('id', '!=', $cart->id)
            ->where(function ($query) use ($cart) {
                if ($cart->user_id) {
                    $query->where('user_id', $cart->user_id);
                } else {
                    $query->where('session_id', $cart->session_id);
                }
            })
            ->sum('quantity');

        if ($otherQuantity + (int) $validated['quantity'] > $stock) {
            $remaining = max(0, $stock - $otherQuantity);

            return response()->json([
                'message' => $remaining > 0
                    ? "Only {$remaining} unit(s) of {$product->name} are available."
                    : "{$product->name} is out of stock.",
            ], 422);
        }

        $cart->update(['quantity' => $validated['quantity']]);

        return response()->json(['success' => true]);
    }

    /**
     * Remove item from cart
     */
    public function remove(Cart $cart)
    {
        $cart->delete();

        return response()->json(['success' => true]);
    }
}
