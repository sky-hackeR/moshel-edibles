<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Mail\Store\OrderReceived;
use App\Jobs\DispatchOutboxMessage;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\IdempotencyPayloadMismatchException;
use App\Models\IdempotencyKey;
use App\Models\OutboxMessage;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Notifications\CustomerPaymentFailed;
use App\Notifications\CustomerOrderConfirmed;
use App\Services\Paystack\PaystackService;
use App\Services\Store\CartService;
use App\Support\UserFacingError;
use App\Services\Idempotency\IdempotencyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

class CheckoutController extends Controller
{
    public function index(CartService $cart)
    {
        if (!auth('customer')->check()) {
            return redirect()->route('store.cart')->with('auth_modal', 'login');
        }

        if ($cart->items()->isEmpty()) {
            return redirect()->route('store.cart')->with('info', 'Your basket is currently empty. Please select treats to continue.');
        }

        $customer = auth('customer')->user();
        $pastAddresses = Sale::where('customer_id', $customer->id)
            ->whereNotNull('delivery_address')
            ->where('delivery_address', '!=', '')
            ->latest()
            ->get(['delivery_address', 'delivery_phone', 'created_at'])
            ->unique('delivery_address')
            ->values();

        $lastOrder = Sale::where('customer_id', $customer->id)
            ->whereNotNull('delivery_address')
            ->latest()
            ->first();

        $defaultAddress = $customer->address ?: ($lastOrder?->delivery_address ?? '');
        $defaultPhone = $customer->phone ?: ($lastOrder?->delivery_phone ?? '');

        $subtotal = $cart->total();
        $shippingFee = (float) config('services.store.shipping_fee', 0);

        return view('store.checkout.index', [
            'items' => $cart->items(),
            'subtotal' => $subtotal,
            'shippingFee' => $shippingFee,
            'total' => round($subtotal + $shippingFee, 2),
            'customer' => $customer,
            'defaultAddress' => $defaultAddress,
            'defaultPhone' => $defaultPhone,
            'pastAddresses' => $pastAddresses,
        ]);
    }

    public function initialize(Request $request, CartService $cart, PaystackService $paystack, IdempotencyService $idempotency)
    {
        $data = $request->validate([
            'delivery_address' => 'required|string|max:1000',
            'delivery_phone' => 'required|string|max:30',
            'save_address' => 'nullable',
        ]);
        $items = $cart->items();
        abort_if($items->isEmpty(), 422, 'Your cart is empty.');
        $subtotal = round((float) $items->sum('subtotal'), 2);
        $shippingFee = (float) config('services.store.shipping_fee', 0);
        $total = round($subtotal + $shippingFee, 2);

        // The storefront form supplies this value. Keep non-browser integrations and
        // older clients compatible while still making normal browser retries safe.
        if (!$request->header('Idempotency-Key') && !$request->filled('idempotency_key')) {
            $request->merge(['idempotency_key' => (string) Str::uuid()]);
        }

        try {
            $claim = $idempotency->claim(
                $request,
                'checkout:customer:' . auth('customer')->id(),
                180,
                false
            );
            $idempotencyRecord = $claim['record'];
            if ($claim['state'] === 'completed') {
                return $this->replayCheckout($idempotencyRecord);
            }
            $leaseToken = $claim['lease_token'];

            $customer = auth('customer')->user();
            if ($customer && (empty($customer->address) || empty($customer->phone) || $request->has('save_address'))) {
                $customer->update([
                    'address' => $data['delivery_address'],
                    'phone' => $data['delivery_phone'],
                ]);
            }

            // The sale and its idempotency resource link commit together. If the
            // process dies after this point, a retry resumes this sale instead of
            // creating a second checkout or payment attempt.
            $sale = DB::transaction(function () use ($items, $subtotal, $shippingFee, $total, $data, $idempotency, $idempotencyRecord, $leaseToken) {
                $lockedKey = IdempotencyKey::query()
                    ->whereKey($idempotencyRecord->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedKey->resource_id !== null) {
                    return Sale::findOrFail($lockedKey->resource_id);
                }

                if ($lockedKey->status !== 'processing' || !hash_equals((string) $lockedKey->lease_token, $leaseToken)) {
                    throw new IdempotencyConflictException(
                        $lockedKey->scope,
                        $lockedKey->key,
                        $lockedKey->resource_id ? (int) $lockedKey->resource_id : null
                    );
                }

                $sale = Sale::create([
                    'reference_no' => 'MOS-' . strtoupper(Str::random(12)),
                    'user_id' => auth('customer')->id(),
                    'user_type' => 'customer',
                    'customer_id' => auth('customer')->id(),
                    'total_amount' => $subtotal,
                    'shipping_fee' => $shippingFee,
                    'discount_amount' => 0,
                    'payable_amount' => $total,
                    'payment_method' => 'Paystack',
                    'order_status' => 'pending_payment',
                    'payment_status' => 'pending',
                    'delivery_address' => $data['delivery_address'],
                    'delivery_phone' => $data['delivery_phone'],
                ]);

                foreach ($items as $item) {
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $item['product']->id,
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'subtotal' => $item['subtotal'],
                    ]);
                }

                if (!$idempotency->attachResource($lockedKey, $leaseToken, $sale->id)) {
                    throw new IdempotencyConflictException($lockedKey->scope, $lockedKey->key, $sale->id);
                }

                return $sale;
            });

            $payment = $paystack->initialize(
                auth('customer')->user()->email,
                (float) $sale->payable_amount,
                $sale->reference_no,
                route('store.checkout.callback')
            );
            $sale->update(['paystack_reference' => $payment['reference'] ?? $sale->reference_no]);
            if (!$idempotency->complete($idempotencyRecord, $leaseToken, $sale->id, [
                'reference' => $sale->reference_no,
                'authorization_url' => $payment['authorization_url'],
            ])) {
                throw new IdempotencyConflictException(
                    $idempotencyRecord->scope,
                    $idempotencyRecord->key,
                    $sale->id
                );
            }

            return redirect()->away($payment['authorization_url']);
        } catch (IdempotencyConflictException $exception) {
            return $this->redirectToExistingCheckout($exception->resourceId);
        } catch (IdempotencyPayloadMismatchException $exception) {
            UserFacingError::log($exception, 'Checkout request did not match its original attempt', ['customer_id' => auth('customer')->id()]);
            return back()->withInput()->with('error', 'This checkout request changed before it could be completed. Please refresh the page and try again.');
        } catch (\Throwable $exception) {
            report($exception);
            if (isset($sale, $idempotencyRecord, $leaseToken)) {
                $sale->update(['order_status' => 'payment_failed', 'payment_status' => 'failed']);
                $this->notifySafely(function () use ($sale) {
                    $this->notifyCustomer($sale, new CustomerPaymentFailed($sale));
                });
                $idempotency->complete($idempotencyRecord, $leaseToken, $sale->id, ['reference' => $sale->reference_no]);
            } elseif (isset($idempotencyRecord, $leaseToken)) {
                $idempotency->releaseWithoutResource($idempotencyRecord, $leaseToken);
            }

            return redirect()->route('store.checkout')->with('error', 'Payment could not be started. Please try again.');
        }
    }

    private function replayCheckout(IdempotencyKey $record)
    {
        $previous = $record->response ?? [];
        if (!empty($previous['authorization_url'])) {
            return redirect()->away($previous['authorization_url']);
        }

        return $this->redirectToExistingCheckout(
            $record->resource_id ? (int) $record->resource_id : null,
            'Your previous checkout is being resumed.'
        );
    }

    private function redirectToExistingCheckout(?int $saleId, string $message = 'Your checkout is already being processed. Please wait a moment.')
    {
        if ($saleId) {
            $sale = Sale::query()
                ->whereKey($saleId)
                ->where('customer_id', auth('customer')->id())
                ->where('user_type', 'customer')
                ->first();

            if ($sale) {
                if ($sale->payment_status === 'paid' && $sale->order_status !== 'payment_review') {
                    return redirect()->route('store.checkout.success', $sale->reference_no)->with('info', $message);
                }

                if ($sale->payment_status === 'failed') {
                    return redirect()->route('store.checkout.failed', $sale->reference_no)->with('info', $message);
                }

                return redirect()->route('customer.account.orders.show', $sale->reference_no)->with('info', $message);
            }
        }

        return back()->withInput()->with('warning', $message);
    }

    public function callback(Request $request, PaystackService $paystack)
    {
        $reference = $request->query('reference', $request->query('trxref'));
        abort_unless($reference, 404);
        $sale = Sale::where('reference_no', $reference)->orWhere('paystack_reference', $reference)->firstOrFail();

        try {
            $payment = $paystack->verify($reference);
            $outcome = $this->processVerifiedPayment($sale, $payment);
            if (in_array($outcome, ['paid', 'review'], true)) {
                app(CartService::class)->clear();
            }

            return $outcome === 'paid'
                ? redirect()->route('store.checkout.success', $sale->reference_no)
                : redirect()->route('store.checkout.failed', $sale->reference_no);
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('store.checkout.failed', $sale->reference_no);
        }
    }

    public function webhook(Request $request, PaystackService $paystack)
    {
        $signature = $request->header('x-paystack-signature');
        $secret = config('services.paystack.secret_key');
        abort_unless(is_string($secret) && $secret !== '', 503);

        $expected = hash_hmac('sha512', $request->getContent(), $secret);
        abort_unless($signature && hash_equals($expected, $signature), 401);

        $payload = $request->all();
        if (($payload['event'] ?? null) === 'charge.success') {
            $reference = $payload['data']['reference'] ?? null;
            $sale = Sale::where('reference_no', $reference)->orWhere('paystack_reference', $reference)->first();
            if ($sale) {
                try {
                    $outcome = $this->processVerifiedPayment($sale, $paystack->verify($reference));
                    if ($outcome === 'pending') {
                        return response()->json(['status' => false], 422);
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                    return response()->json(['status' => false], 422);
                }
            }
        }

        return response()->json(['status' => true]);
    }

    public function requery(Sale $sale, PaystackService $paystack)
    {
        abort_unless(
            $sale->customer_id === auth('customer')->id() && $sale->user_type === 'customer',
            404
        );

        abort_unless(in_array($sale->payment_status, ['pending', 'failed'], true), 409);

        try {
            $reference = $sale->paystack_reference ?: $sale->reference_no;
            $outcome = $this->processVerifiedPayment($sale, $paystack->verify($reference));
            $message = [
                'paid' => 'Payment confirmed. Your order is now being processed.',
                'review' => 'Payment received. Your order needs a review; please do not pay again.',
                'failed' => 'Paystack confirms that this payment was not completed.',
                'pending' => 'Paystack has not confirmed this payment yet. You can check again shortly.',
            ][$outcome];

            return redirect()->route('customer.account.orders.show', $sale->reference_no)
                ->with($outcome === 'failed' ? 'error' : 'status', $message);
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('customer.account.orders.show', $sale->reference_no)
                ->with('error', 'Paystack could not be reached. Your order status has not changed; please try again shortly.');
        }
    }

    public function success(string $reference)
    {
        $sale = Sale::with('items.product')->where('reference_no', $reference)->firstOrFail();
        if ($sale->payment_status !== 'paid' || $sale->order_status === 'payment_review') {
            return redirect()->route('store.checkout.failed', $sale->reference_no);
        }

        return view('store.checkout.success', ['sale' => $sale]);
    }

    public function failed(string $reference)
    {
        return view('store.checkout.failed', ['sale' => Sale::where('reference_no', $reference)->firstOrFail()]);
    }

    private function processVerifiedPayment(Sale $sale, array $payment): string
    {
        $status = $payment['status'] ?? null;
        if (in_array($status, ['failed', 'abandoned'], true)) {
            $this->markPaymentFailed($sale);
            return 'failed';
        }

        if ($status !== 'success') {
            return 'pending';
        }

        $verifiedReference = (string) ($payment['reference'] ?? '');
        $gatewayAmount = filter_var($payment['amount'] ?? null, FILTER_VALIDATE_INT);
        if ($gatewayAmount !== false && $gatewayAmount < 0) {
            $gatewayAmount = false;
        }
        $gatewayCurrency = strtoupper((string) ($payment['currency'] ?? ''));
        $adminEmail = config('services.paystack.admin_email', config('mail.contacts.order', config('mail.from.address')));
        $result = DB::transaction(function () use ($sale, $verifiedReference, $gatewayAmount, $gatewayCurrency, $adminEmail) {
            $lockedSale = Sale::with('items')->lockForUpdate()->findOrFail($sale->id);
            if (in_array($lockedSale->payment_status, ['paid', 'review'], true)) {
                return [
                    'outcome' => $lockedSale->order_status === 'payment_review' ? 'review' : 'paid',
                    'newly_processed' => false,
                ];
            }

            $expectedReference = $lockedSale->paystack_reference ?: $lockedSale->reference_no;
            $referenceMatches = $verifiedReference !== '' && hash_equals($expectedReference, $verifiedReference);
            $amountMatches = $gatewayAmount !== false
                && $gatewayAmount === (int) round((float) $lockedSale->payable_amount * 100);
            $currencyMatches = $gatewayCurrency === 'NGN';
            $paymentMatchesOrder = $referenceMatches && $amountMatches && $currencyMatches;
            $legacyInventoryAlreadyDeducted = $lockedSale->payment_status === 'failed'
                && $lockedSale->paid_at !== null;
            $inventoryAlreadyDeducted = $lockedSale->inventory_deducted_at !== null
                || $legacyInventoryAlreadyDeducted;
            $products = [];
            $stockAvailable = $paymentMatchesOrder;

            if ($stockAvailable && !$inventoryAlreadyDeducted) {
                foreach ($lockedSale->items->sortBy('product_id') as $item) {
                    $product = $item->product()->lockForUpdate()->first();
                    if (!$product || !$product->is_active || $product->stock_on_hand < $item->quantity) {
                        $stockAvailable = false;
                        break;
                    }
                    $products[] = [$product, $item->quantity];
                }
            }

            if ($stockAvailable && !$inventoryAlreadyDeducted) {
                foreach ($products as [$product, $quantity]) {
                    $product->decrement('stock_on_hand', $quantity);
                }
            }

            $requiresReview = !$paymentMatchesOrder || !$stockAvailable;
            $inventoryDeductedAt = $lockedSale->inventory_deducted_at;
            if ($paymentMatchesOrder && $stockAvailable && !$inventoryDeductedAt) {
                $inventoryDeductedAt = $legacyInventoryAlreadyDeducted
                    ? $lockedSale->paid_at
                    : now();
            }
            $lockedSale->update([
                'payment_status' => $paymentMatchesOrder ? 'paid' : 'review',
                'order_status' => $requiresReview ? 'payment_review' : 'processing',
                'paid_at' => $lockedSale->paid_at ?: now(),
                'inventory_deducted_at' => $inventoryDeductedAt,
                'paystack_reference' => $referenceMatches ? $verifiedReference : $lockedSale->paystack_reference,
                'paystack_amount' => $gatewayAmount === false ? null : $gatewayAmount,
                'paystack_currency' => $gatewayCurrency ?: null,
            ]);

            $outboxIds = [];
            $customerOutbox = OutboxMessage::firstOrCreate([
                'deduplication_key' => "sale:{$lockedSale->id}:customer-order-confirmed",
            ], [
                'type' => 'customer.order-confirmed',
                'payload' => ['sale_id' => $lockedSale->id],
            ]);
            $outboxIds[] = $customerOutbox->id;
            if ($adminEmail) {
                $adminOutbox = OutboxMessage::firstOrCreate([
                    'deduplication_key' => "sale:{$lockedSale->id}:admin-order-received",
                ], [
                    'type' => 'admin.order-received',
                    'payload' => ['sale_id' => $lockedSale->id, 'email' => $adminEmail],
                ]);
                $outboxIds[] = $adminOutbox->id;
            }

            return [
                'outcome' => $requiresReview ? 'review' : 'paid',
                'newly_processed' => true,
                'outbox_ids' => $outboxIds,
            ];
        });

        if ($result['newly_processed']) {
            foreach ($result['outbox_ids'] ?? [] as $outboxId) {
                DispatchOutboxMessage::dispatch($outboxId)->onQueue('mail');
            }
        }

        return $result['outcome'];
    }

    private function markPaymentFailed(Sale $sale): void
    {
        $wasMarkedFailed = DB::transaction(function () use ($sale) {
            $lockedSale = Sale::lockForUpdate()->findOrFail($sale->id);
            if (in_array($lockedSale->payment_status, ['paid', 'review', 'failed'], true)) {
                return false;
            }

            $lockedSale->update(['order_status' => 'payment_failed', 'payment_status' => 'failed']);
            return true;
        });

        if ($wasMarkedFailed) {
            $sale->refresh();
            $this->notifySafely(function () use ($sale) {
                $this->notifyCustomer($sale, new CustomerPaymentFailed($sale));
            });
        }
    }

    private function notifyCustomer(Sale $sale, $notification): void
    {
        if ($sale->customer) {
            $sale->customer->notify($notification);
        }
    }

    private function notifySafely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
