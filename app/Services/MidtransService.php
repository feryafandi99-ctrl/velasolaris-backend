<?php

namespace App\Services;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Midtrans\Config;

class MidtransService
{
    public function configure(): void
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = filter_var(
            config('services.midtrans.is_production', false),
            FILTER_VALIDATE_BOOLEAN
        );
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    public function verifyWebhookSignature(array $notification): bool
    {
        $incoming = (string) ($notification['signature_key'] ?? '');
        if ($incoming === '') {
            return false;
        }

        $base =
            (string) ($notification['order_id'] ?? '') .
            (string) ($notification['status_code'] ?? '') .
            (string) ($notification['gross_amount'] ?? '');

        $candidateSecrets = array_values(array_unique(array_filter([
            (string) config('services.midtrans.signature_key'),
            (string) config('services.midtrans.server_key'),
        ], static fn (string $secret): bool => $secret !== '')));

        foreach ($candidateSecrets as $secret) {
            if (hash_equals(hash('sha512', $base . $secret), $incoming)) {
                return true;
            }
        }

        return false;
    }

    public function applyMidtransPayload(array $payload, ?Order $lockedTarget = null): Order
    {
        return DB::transaction(function () use ($payload, $lockedTarget) {
            $incomingOrderId = (string) ($payload['order_id'] ?? '');
            $order = $lockedTarget
                ? Order::where('order_id', $lockedTarget->order_id)->lockForUpdate()->first()
                : Order::where('midtrans_order_id', $incomingOrderId)
                    ->orWhere('order_number', $incomingOrderId)
                    ->lockForUpdate()
                    ->first();

            if (!$order) {
                throw new \RuntimeException('Pesanan tidak ditemukan.');
            }

            if (isset($payload['gross_amount']) && $payload['gross_amount'] !== '') {
                $notificationAmount = (int) round((float) $payload['gross_amount'] * 100);
                $orderAmount = (int) round((float) $order->total * 100);

                if ($notificationAmount !== $orderAmount) {
                    throw new \RuntimeException('Nominal pembayaran tidak sesuai.');
                }
            }

            // Jangan ubah status pesanan yang sudah lunas akibat notifikasi susulan.
            if ($order->payment_status === 'paid') {
                return $order;
            }

            $transactionStatus = strtolower((string) ($payload['transaction_status'] ?? ''));

            // Abaikan notifikasi cancel/expire dari percobaan pembayaran lama jika user sudah beralih ke sesi baru.
            $activeRef = $order->midtrans_order_id ?: $order->order_number;
            if (
                $incomingOrderId !== '' &&
                $activeRef !== '' &&
                $incomingOrderId !== $activeRef &&
                in_array($transactionStatus, ['cancel', 'expire', 'deny'], true)
            ) {
                return $order;
            }
            $fraudStatus = strtolower((string) ($payload['fraud_status'] ?? ''));
            $paymentStatus = $this->resolvePaymentStatus(
                $transactionStatus,
                $fraudStatus,
                $order->payment_status
            );

            $expiredAt = $order->payment_expired_at;
            if ($transactionStatus === 'expire') {
                $expiredAt = now();
            } elseif (!empty($payload['expiry_time'])) {
                try {
                    $expiredAt = Carbon::parse((string) $payload['expiry_time']);
                } catch (\Throwable) {
                    // Biarkan nilai lama bila format tanggal expiry tidak valid.
                }
            }

            $order->update([
                'payment_status' => $paymentStatus,
                'midtrans_transaction_id' => $payload['transaction_id'] ?? $order->midtrans_transaction_id,
                'midtrans_payment_type' => $payload['payment_type'] ?? $order->midtrans_payment_type,
                'payment_expired_at' => $expiredAt,
            ]);

            return $order->fresh();
        });
    }

    private function resolvePaymentStatus(
        string $transactionStatus,
        string $fraudStatus,
        string $currentStatus
    ): string {
        if (
            $transactionStatus === 'settlement' ||
            (
                $transactionStatus === 'capture' &&
                ($fraudStatus === '' || $fraudStatus === 'accept')
            )
        ) {
            return 'paid';
        }

        if (in_array($transactionStatus, ['deny', 'cancel', 'expire'], true)) {
            return 'failed';
        }

        return $currentStatus;
    }
}
