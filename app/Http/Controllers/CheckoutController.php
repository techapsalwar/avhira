<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Mail\OrderConfirmation;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;

class CheckoutController extends Controller
{
    /**
     * Resolve the active payment mode ('upi' or 'razorpay')
     */
    private function paymentMode(): string
    {
        return config('services.payment.mode', 'upi') === 'razorpay' ? 'razorpay' : 'upi';
    }

    /**
     * Build a UPI payment intent URI
     */
    private function buildUpiUri(string $upiId, string $payeeName, float $amount, string $note = ''): string
    {
        $params = [
            'pa' => $upiId,
            'pn' => $payeeName,
            'am' => number_format($amount, 2, '.', ''),
            'cu' => 'INR',
        ];

        if ($note !== '') {
            $params['tn'] = $note;
        }

        return 'upi://pay?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Generate a QR code SVG for the given content
     */
    private function generateQrSvg(string $content): string
    {
        $writer = new Writer(
            new ImageRenderer(
                new RendererStyle(320, 2, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(0, 0, 0))),
                new SvgImageBackEnd
            )
        );

        $svg = $writer->writeString($content);

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }

    /**
     * Return a human readable stock error message if any cart item is unavailable.
     */
    private function cartStockError($cartItems): ?string
    {
        $quantities = [];

        foreach ($cartItems as $item) {
            $product = is_array($item) ? ($item['product'] ?? null) : ($item->product ?? null);
            $quantity = (int) (is_array($item) ? ($item['quantity'] ?? 0) : ($item->quantity ?? 0));

            if (!$product) {
                return 'One or more items in your cart are no longer available. Please remove them to continue.';
            }

            if (!isset($quantities[$product->id])) {
                $quantities[$product->id] = [
                    'product' => $product,
                    'quantity' => 0,
                ];
            }

            $quantities[$product->id]['quantity'] += $quantity;
        }

        foreach ($quantities as $entry) {
            $product = $entry['product'];
            $stock = (int) $product->stock_quantity;

            if ($stock <= 0) {
                return "{$product->name} is out of stock. Please remove it from your cart to continue.";
            }

            if ($entry['quantity'] > $stock) {
                return "Only {$stock} unit(s) of {$product->name} are available. Please update your cart.";
            }
        }

        return null;
    }

    /**
     * Show the checkout page
     */
    public function index(Request $request)
    {
        // Get cart items (from DB if logged in, from session/guest cart if guest)
        if (auth()->check()) {
            $cartItems = Cart::with('product')
                ->where('user_id', auth()->id())
                ->get()
                ->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'product' => $item->product,
                        'quantity' => $item->quantity,
                        'size' => $item->size,
                    ];
                });
        } else {
            $sessionCart = session('cart', []);
            $cartItems = collect($sessionCart)->map(function ($item) {
                $product = \App\Models\Product::find($item['product_id']);
                return [
                    'product' => $product,
                    'quantity' => $item['quantity'],
                    'size' => $item['size'] ?? null,
                ];
            })->filter(fn($item) => $item['product'] !== null)->values();

            if ($cartItems->isEmpty()) {
                $cartItems = Cart::with('product')
                    ->where('session_id', session()->getId())
                    ->get()
                    ->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'product' => $item->product,
                            'quantity' => $item->quantity,
                            'size' => $item->size,
                        ];
                    })
                    ->filter(fn($item) => $item['product'] !== null)
                    ->values();
            }
        }

        // Redirect if cart is empty
        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty');
        }

        // Guests must sign in before checkout
        if (!auth()->check()) {
            return redirect()->route('cart.index')->with('error', 'Please sign in to continue to checkout.');
        }

        // Redirect if any cart item is out of stock or exceeds available stock
        if ($stockError = $this->cartStockError($cartItems)) {
            return redirect()->route('cart.index')->with('error', $stockError);
        }

        // Calculate total server-side so the QR amount always matches the order total
        $total = $cartItems->sum(function ($item) {
            $price = $item['product']->sale_price ?? $item['product']->price;
            return $price * $item['quantity'];
        });

        $paymentMode = $this->paymentMode();
        $upiId = config('services.payment.upi.id');
        $upiPayeeName = config('services.payment.upi.payee_name', 'Avhira');
        $upiUri = null;
        $upiQrSvg = null;

        if ($paymentMode === 'upi' && !empty($upiId)) {
            $upiUri = $this->buildUpiUri($upiId, $upiPayeeName, (float) $total, 'Avhira Order');
            $upiQrSvg = $this->generateQrSvg($upiUri);
        } elseif ($paymentMode === 'upi') {
            \Log::warning('UPI payment mode is active but UPI_ID is not configured. Check UPI_ID in .env and run php artisan config:clear && php artisan config:cache.');
        }

        return Inertia::render('Checkout/Index', [
            'cartItems' => $cartItems,
            'razorpayKey' => $paymentMode === 'razorpay' ? config('services.razorpay.key') : null,
            'paymentMode' => $paymentMode,
            'upiId' => $upiId,
            'upiPayeeName' => $upiPayeeName,
            'upiUri' => $upiUri,
            'upiQrSvg' => $upiQrSvg,
        ]);
    }

    /**
     * Process the checkout and create order
     */
    public function store(Request $request)
    {
        $paymentMode = $this->paymentMode();

        // Validate the request
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:15',
            'address' => 'required|string|max:500',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'pincode' => 'required|string|max:10',
            'country' => 'required|string|max:100',
            'password' => 'nullable|string|min:8',
        ];

        if ($paymentMode === 'razorpay') {
            $rules['razorpay_payment_id'] = 'required|string';
            $rules['razorpay_order_id'] = 'required|string';
            $rules['razorpay_signature'] = 'required|string';
        } else {
            $rules['upi_utr'] = 'nullable|string|max:100';
        }

        $validated = $request->validate($rules);

        // Verify Razorpay signature (gateway mode only)
        if ($paymentMode === 'razorpay') {
            $signature = hash_hmac('sha256',
                $validated['razorpay_order_id'] . '|' . $validated['razorpay_payment_id'],
                config('services.razorpay.secret')
            );

            if ($signature !== $validated['razorpay_signature']) {
                return back()->withErrors(['payment' => 'Payment verification failed. Please try again.']);
            }
        }

        // Validate stock availability before creating or updating any records
        $previewCartItems = auth()->check()
            ? Cart::with('product')->where('user_id', auth()->id())->get()
            : collect(session('cart', []))->map(function ($item) {
                return (object) [
                    'product' => \App\Models\Product::find($item['product_id'] ?? null),
                    'quantity' => $item['quantity'] ?? 0,
                ];
            })->filter(fn ($item) => $item->product !== null);

        if ($previewCartItems->isEmpty()) {
            return back()->withErrors(['error' => 'Your cart is empty.']);
        }

        if ($stockError = $this->cartStockError($previewCartItems)) {
            return back()->withErrors(['error' => $stockError]);
        }

        DB::beginTransaction();

        try {
            // Handle user creation/login for guests
            $user = auth()->user();

            if (!$user) {
                // Check if user exists with this email
                $user = User::where('email', $validated['email'])->first();

                if ($user) {
                    // User exists, log them in
                    auth()->login($user);
                } else {
                    // Create new user
                    if (!$validated['password']) {
                        return back()->withErrors(['password' => 'Password is required for new accounts']);
                    }

                    $user = User::create([
                        'name' => $validated['name'],
                        'email' => $validated['email'],
                        'password' => Hash::make($validated['password']),
                        'phone' => $validated['phone'],
                        'address' => $validated['address'],
                        'city' => $validated['city'],
                        'state' => $validated['state'],
                        'pincode' => $validated['pincode'],
                        'country' => $validated['country'],
                    ]);

                    auth()->login($user);
                }
            }

            // Update user address if it's their first order or they changed it
            // Always update to ensure data is saved
            \Log::info('Updating user address', [
                'user_id' => $user->id,
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'city' => $validated['city'],
                'state' => $validated['state'],
                'pincode' => $validated['pincode'],
                'country' => $validated['country'],
            ]);

            $user->update([
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'city' => $validated['city'],
                'state' => $validated['state'],
                'pincode' => $validated['pincode'],
                'country' => $validated['country'],
            ]);

            \Log::info('User updated successfully', ['user_id' => $user->id]);

            // Get cart items
            if (auth()->check()) {
                $cartItems = Cart::with('product')->where('user_id', $user->id)->get();
            } else {
                // This shouldn't happen now, but keep as fallback
                $sessionCart = session('cart', []);
                $cartItems = collect($sessionCart)->map(function ($item) {
                    return (object)[
                        'product' => \App\Models\Product::find($item['product_id']),
                        'quantity' => $item['quantity'],
                        'size' => $item['size'] ?? null,
                    ];
                })->filter(fn($item) => $item->product !== null);
            }

            if ($cartItems->isEmpty()) {
                throw new \Exception('Cart is empty');
            }

            // Re-check stock inside the transaction to guard against race conditions
            if ($stockError = $this->cartStockError($cartItems)) {
                DB::rollBack();
                return back()->withErrors(['error' => $stockError]);
            }

            // Calculate total
            $total = $cartItems->sum(function ($item) {
                $price = $item->product->sale_price ?? $item->product->price;
                return $price * $item->quantity;
            });

            // Prepare order payload (payment fields depend on active mode)
            $orderData = [
                'user_id' => $user->id,
                'order_number' => 'ORD-' . strtoupper(Str::random(10)),
                'total_amount' => $total,
                'status' => 'pending',
                'shipping_address' => $validated['address'],
                'shipping_city' => $validated['city'],
                'shipping_state' => $validated['state'],
                'shipping_pincode' => $validated['pincode'],
                'phone' => $validated['phone'],
            ];

            if ($paymentMode === 'razorpay') {
                $orderData['payment_method'] = 'razorpay';
                $orderData['payment_status'] = 'paid';
                $orderData['notes'] = 'Payment ID: ' . $validated['razorpay_payment_id'];
            } else {
                $notes = 'Paid via UPI (awaiting verification)';
                if (!empty($validated['upi_utr'])) {
                    $notes .= ' | UTR: ' . $validated['upi_utr'];
                }
                $orderData['payment_method'] = 'upi';
                $orderData['payment_status'] = 'pending';
                $orderData['notes'] = $notes;
            }

            // Create order
            $order = Order::create($orderData);

            // Create order items
            foreach ($cartItems as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item->product->id,
                    'product_name' => $item->product->name,
                    'quantity' => $item->quantity,
                    'price' => $item->product->sale_price ?? $item->product->price,
                    'size' => $item->size ?? null,
                ]);
            }

            // Clear cart
            Cart::where('user_id', $user->id)->delete();
            session()->forget('cart');

            DB::commit();

            // Send order confirmation email
            try {
                Mail::to($user->email)->send(new OrderConfirmation($order));
            } catch (\Exception $e) {
                // Log email error but don't fail the order
                \Log::error('Failed to send order confirmation email: ' . $e->getMessage());
            }

            $successMessage = $paymentMode === 'razorpay'
                ? 'Order placed successfully! Check your email for order confirmation.'
                : 'Order placed successfully! We will verify your UPI payment shortly. Check your email for order confirmation.';

            // Redirect to the order confirmation page
            return redirect()->route('order.success', $order->id)
                ->with('success', $successMessage);

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Failed to process order: ' . $e->getMessage()]);
        }
    }

    /**
     * Create Razorpay order
     */
    public function createRazorpayOrder(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        try {
            $api = new \Razorpay\Api\Api(
                config('services.razorpay.key'),
                config('services.razorpay.secret')
            );

            $orderData = [
                'receipt' => 'order_' . time(),
                'amount' => $request->amount * 100, // Amount in paise
                'currency' => 'INR',
                'payment_capture' => 1
            ];

            $razorpayOrder = $api->order->create($orderData);

            return response()->json([
                'order_id' => $razorpayOrder['id'],
                'amount' => $razorpayOrder['amount'],
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Show order success page
     */
    public function success($orderId)
    {
        $order = Order::with(['orderItems.product', 'user'])->findOrFail($orderId);

        // Make sure the order belongs to the current user
        if ($order->user_id !== auth()->id()) {
            abort(403);
        }

        return Inertia::render('Checkout/Success', [
            'order' => $order,
        ]);
    }
}
