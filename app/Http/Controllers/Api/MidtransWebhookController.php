<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $notification = $request->all();

        // Pastikan data utama notifikasi tersedia
        $required = [
            'order_id',
            'status_code',
            'gross_amount',
            'signature_key',
            'transaction_status',
        ];

        foreach ($required as $field) {
            if (empty($notification[$field])) {
                return response()->json([
                    'message' => 'Data notifikasi tidak lengkap.',
                ], 400);
            }
        }

        // Verifikasi Signature Secret Key
        $signatureKey = hash(
            'sha512',
            $notification['order_id'] .
            $notification['status_code'] .
            $notification['gross_amount'] .
            config('services.midtrans.signature_key')
        );

        if (!hash_equals(
            $signatureKey,
            $notification['signature_key']
        )) {
            Log::warning('Midtrans webhook signature tidak valid.');

            return response()->json([
                'message' => 'Signature tidak valid.',
            ], 403);
        }

        // Pastikan notifikasi berasal dari merchant VelaSolaris
        if (
            $notification['merchant_id'] !==
            config('services.midtrans.merchant_id')
        ) {
            return response()->json([
                'message' => 'Merchant ID tidak sesuai.',
            ], 403);
        }

        if ($notification['status_code'] !== '200') {
            return response()->json([
                'message' => 'Status transaksi belum berhasil.',
            ], 200);
        }

        try {
            DB::transaction(function () use ($notification) {

                $order = Order::where(
                    'order_number',
                    $notification['order_id']
                )
                ->lockForUpdate()
                ->first();

                if (!$order) {
                    throw new \RuntimeException(
                        'Pesanan tidak ditemukan.'
                    );
                }

                // Cocokkan nominal notifikasi dengan total pesanan
                $notificationAmount = (int) round(
                    (float) $notification['gross_amount'] * 100
                );

                $orderAmount = (int) round(
                    (float) $order->total * 100
                );

                if ($notificationAmount !== $orderAmount) {
                    throw new \RuntimeException(
                        'Nominal pembayaran tidak sesuai.'
                    );
                }

                // Jangan mengubah pesanan yang sudah dibayar
                // menjadi gagal akibat notifikasi yang datang terlambat.
                if ($order->payment_status === 'paid') {
                    return;
                }

                $transactionStatus =
                    $notification['transaction_status'];

                $fraudStatus = strtolower(
                    $notification['fraud_status'] ?? ''
                );

                $paymentStatus = $order->payment_status;

                // Pembayaran berhasil
                if (
                    $transactionStatus === 'settlement' ||
                    (
                        $transactionStatus === 'capture' &&
                        (
                            empty($notification['fraud_status']) ||
                            $fraudStatus === 'accept'
                        )
                    )
                ) {
                    $paymentStatus = 'paid';
                }

                // Pembayaran gagal, dibatalkan, atau kedaluwarsa
                elseif (in_array($transactionStatus, [
                    'deny',
                    'cancel',
                    'expire',
                ], true)) {
                    $paymentStatus = 'failed';
                }

                // Status pending tidak mengubah unpaid
                // Status challenge/authorize tidak dianggap lunas

                $order->update([
                    'payment_status' => $paymentStatus,
                    'midtrans_transaction_id' =>
                        $notification['transaction_id']
                        ?? $order->midtrans_transaction_id,
                    'midtrans_payment_type' =>
                        $notification['payment_type']
                        ?? $order->midtrans_payment_type,
                    'payment_expired_at' =>
                        $transactionStatus === 'expire'
                            ? now()
                            : $order->payment_expired_at,
                ]);
            });

            return response()->json([
                'message' => 'Notifikasi pembayaran berhasil diproses.',
            ], 200);

        } catch (\Throwable $e) {
            Log::error('Midtrans webhook gagal diproses.', [
                'order_id' => $notification['order_id'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Notifikasi gagal diproses.',
            ], 500);
        }
    }
}
