<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    public function __construct(private readonly MidtransService $midtransService)
    {
    }

    public function handle(Request $request)
    {
        $notification = $request->all();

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

        if (!$this->midtransService->verifyWebhookSignature($notification)) {
            Log::warning('Midtrans webhook signature tidak valid.', [
                'order_id' => $notification['order_id'] ?? null,
            ]);

            return response()->json([
                'message' => 'Signature tidak valid.',
            ], 403);
        }

        $configuredMerchantId = (string) config('services.midtrans.merchant_id');
        if (
            $configuredMerchantId !== '' &&
            (string) ($notification['merchant_id'] ?? '') !== $configuredMerchantId
        ) {
            return response()->json([
                'message' => 'Merchant ID tidak sesuai.',
            ], 403);
        }

        try {
            $order = $this->midtransService->applyMidtransPayload($notification);

            return response()->json([
                'message' => 'Notifikasi pembayaran berhasil diproses.',
                'payment_status' => $order->payment_status,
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
