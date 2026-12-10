<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;
use Throwable;

class PaymentController extends Controller
{
    private function configureMidtrans(): void
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    public function createSnapToken(Request $request, int $order)
    {
        // Ambil pesanan milik customer yang sedang login
        $orderData = Order::with(['items', 'user'])
            ->where('order_id', $order)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        // Pastikan pesanan belum dibayar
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

        // Gunakan token yang sudah ada jika sebelumnya berhasil dibuat
        if ($orderData->midtrans_snap_token) {
            return response()->json([
                'message' => 'Token pembayaran berhasil ditemukan.',
                'order_number' => $orderData->order_number,
                'snap_token' => $orderData->midtrans_snap_token,
                'payment_url' => $orderData->midtrans_payment_url,
                'client_key' => config('services.midtrans.client_key'),
            ]);
        }

        try {
            $this->configureMidtrans();

            $grossAmount = (int) round((float) $orderData->total);

            if ($grossAmount < 1) {
                return response()->json([
                    'message' => 'Total pembayaran tidak valid.',
                ], 422);
            }

            $params = [
                'transaction_details' => [
                    'order_id' => $orderData->order_number,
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

            $transaction = Snap::createTransaction($params);

            $orderData->update([
                'payment_method' => 'midtrans',
                'midtrans_transaction_id' => $orderData->order_number,
                'midtrans_snap_token' => $transaction->token,
                'midtrans_payment_url' => $transaction->redirect_url,
            ]);

            return response()->json([
                'message' => 'Token pembayaran berhasil dibuat.',
                'order_number' => $orderData->order_number,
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
}
