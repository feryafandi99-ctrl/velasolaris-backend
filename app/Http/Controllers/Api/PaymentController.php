<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Midtrans\Snap;
use Midtrans\Transaction;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(private readonly MidtransService $midtransService)
    {
    }

    public function createSnapToken(Request $request, int $order)
    {
        $validated = $request->validate([
            'payment_method' => 'nullable|in:virtual_account,qris,credit_card,online_all,midtrans',
            'force_new' => 'nullable|boolean',
        ]);

        $orderData = Order::with(['items', 'user'])
            ->where('order_id', $order)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($orderData->payment_status === 'paid') {
            return response()->json([
                'message' => 'Pesanan ini sudah dibayar.',
            ], 422);
        }

        if ($orderData->payment_status !== 'unpaid') {
            return response()->json([
                'message' => 'Pesanan tidak berada dalam status pembayaran yang valid.',
            ], 422);
        }

        $forceNew = (bool) ($validated['force_new'] ?? false);
        $requestedMethod = $validated['payment_method'] ?? null;

        if (
            $orderData->midtrans_snap_token &&
            !$forceNew &&
            (!$requestedMethod || $requestedMethod === $orderData->payment_method)
        ) {
            return response()->json([
                'message' => 'Token pembayaran berhasil ditemukan.',
                'order_id' => $orderData->order_id,
                'order_number' => $orderData->order_number,
                'payment_method' => $orderData->payment_method,
                'snap_token' => $orderData->midtrans_snap_token,
                'payment_url' => $orderData->midtrans_payment_url,
                'client_key' => config('services.midtrans.client_key'),
            ]);
        }

        $chosenMethod = $requestedMethod
            ?? ($orderData->payment_method ?: 'online_all');

        try {
            $this->midtransService->configure();

            if ($orderData->midtrans_snap_token) {
                $previousRef = $orderData->midtrans_order_id ?: $orderData->order_number;
                try {
                    Transaction::cancel($previousRef);
                } catch (Throwable) {
                    // Abaikan bila transaksi lama belum dibuat di ledger channel Midtrans.
                }
                $midtransOrderId = $orderData->order_number . '-R' . substr(strtoupper(uniqid()), -5);
            } else {
                $midtransOrderId = $orderData->order_number;
            }

            $grossAmount = (int) round((float) $orderData->total);

            if ($grossAmount < 1) {
                return response()->json([
                    'message' => 'Total pembayaran tidak valid.',
                ], 422);
            }

            $params = [
                'transaction_details' => [
                    'order_id' => $midtransOrderId,
                    'gross_amount' => $grossAmount,
                ],
                'customer_details' => [
                    'first_name' => $orderData->customer_name,
                    'email' => $orderData->user->email,
                    'phone' => $orderData->phone,
                    'shipping_address' => [
                        'first_name' => $orderData->customer_name,
                        'phone' => $orderData->phone,
                        'address' => $orderData->address,
                        'city' => $orderData->city,
                        'postal_code' => $orderData->postal_code,
                        'country_code' => 'IDN',
                    ],
                ],
            ];

            $enabledPayments = match ($chosenMethod) {
                'virtual_account' => ['bca_va', 'bni_va', 'bri_va', 'permata_va', 'echannel'],
                'qris' => ['qris', 'gopay', 'shopeepay'],
                'credit_card' => ['credit_card'],
                default => null,
            };

            if ($enabledPayments !== null) {
                $params['enabled_payments'] = $enabledPayments;
            }

            $transaction = Snap::createTransaction($params);

            $orderData->update([
                'payment_method' => $chosenMethod,
                'midtrans_order_id' => $midtransOrderId,
                'midtrans_transaction_id' => $midtransOrderId,
                'midtrans_snap_token' => $transaction->token,
                'midtrans_payment_url' => $transaction->redirect_url,
                'midtrans_payment_type' => null,
            ]);

            return response()->json([
                'message' => 'Token pembayaran berhasil dibuat.',
                'order_id' => $orderData->order_id,
                'order_number' => $orderData->order_number,
                'payment_method' => $chosenMethod,
                'snap_token' => $transaction->token,
                'payment_url' => $transaction->redirect_url,
                'client_key' => config('services.midtrans.client_key'),
            ]);
        } catch (Throwable $e) {
            Log::error('Midtrans Snap Token Error', [
                'order_id' => $orderData->order_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Gagal membuat pembayaran. Silakan coba kembali.',
            ], 500);
        }
    }

    public function syncStatus(Request $request, int $order)
    {
        $query = Order::with('items')->where('order_id', $order);
        if (($request->user()->role ?? 'customer') !== 'admin') {
            $query->where('user_id', $request->user()->id);
        }
        $orderData = $query->firstOrFail();

        if ($orderData->payment_status === 'paid') {
            return response()->json([
                'message' => 'Pembayaran pesanan sudah terkonfirmasi.',
                'midtrans_status' => 'settlement',
                'order' => $orderData,
            ]);
        }

        try {
            $this->midtransService->configure();
            $lookupOrderId = $orderData->midtrans_order_id ?: $orderData->order_number;
            $statusResponse = Transaction::status($lookupOrderId);
            $statusPayload = json_decode(json_encode($statusResponse), true);

            if (!is_array($statusPayload) || empty($statusPayload['transaction_status'])) {
                return response()->json([
                    'message' => 'Status transaksi belum tersedia di Midtrans.',
                    'midtrans_status' => 'unknown',
                    'order' => $orderData,
                ]);
            }

            $statusPayload['order_id'] = $statusPayload['order_id'] ?? $lookupOrderId;
            $updatedOrder = $this->midtransService->applyMidtransPayload($statusPayload, $orderData);
            $updatedOrder->load('items.product:product_id,product_type,slug,img');

            return response()->json([
                'message' => 'Status pembayaran berhasil diperbarui.',
                'midtrans_status' => strtolower((string) $statusPayload['transaction_status']),
                'order' => $updatedOrder,
            ]);
        } catch (Throwable $e) {
            if ((int) $e->getCode() === 404) {
                return response()->json([
                    'message' => 'Menunggu pemilihan metode pembayaran di Midtrans.',
                    'midtrans_status' => 'not_selected',
                    'order' => $orderData,
                ]);
            }

            Log::error('Midtrans Sync Status Error', [
                'order_id' => $orderData->order_id,
                'order_number' => $orderData->order_number,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Gagal memeriksa status pembayaran ke Midtrans.',
            ], 502);
        }
    }
}
