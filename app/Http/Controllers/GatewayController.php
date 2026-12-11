<?php

namespace App\Http\Controllers;

use App\Models\GatewayTransaction;
use App\Services\ProofOcrVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GatewayController extends Controller
{
    public function index()
    {
        $transactions = GatewayTransaction::latest()->get();
        return view('gateway-index', compact('transactions'));
    }

    public function createTransaction(Request $request)
    {
        if ($request->bearerToken() !== env('GATEWAY_API_KEY')) {
            return response()->json(['message' => 'Unauthorized Gateway Key'], 401);
        }

        $data = $request->validate([
            'order_code'    => 'required|string',
            'amount'        => 'required|integer|min:100',
            'callback_url'  => 'required|url',
            'customer_name' => 'nullable|string',
            'package_name'  => 'nullable|string',
        ]);

        $trx = GatewayTransaction::create([
            'trx_id'        => 'TRX-' . strtoupper(Str::random(10)),
            'order_code'    => $data['order_code'],
            'customer_name' => $data['customer_name'] ?? 'Pelanggan AXEN',
            'package_name'  => $data['package_name'] ?? 'Paket Wi-Fi',
            'amount'        => $data['amount'],
            'status'        => 'PENDING',
            'callback_url'  => $data['callback_url'],
        ]);

        return response()->json([
            'trx_id'        => $trx->trx_id,
            'status'        => $trx->status,
            'simulator_url' => url("/pay/{$trx->trx_id}"),
        ], 201);
    }

    public function showSimulator(string $trxId)
    {
        $trx = GatewayTransaction::where('trx_id', $trxId)->firstOrFail();
        return view('simulator', compact('trx'));
    }

    public function simulatePay(string $trxId)
    {
        $trx = GatewayTransaction::where('trx_id', $trxId)->firstOrFail();
        $response = $this->settleAndDispatchWebhook($trx);

        return back()->with('status', $response->successful()
            ? 'Pembayaran berhasil disimulasikan & Webhook terkirim ke Toko!'
            : 'Status lunas tersimpan, tetapi Webhook ke Toko gagal (' . $response->status() . ').');
    }

    public function apiConfirmPay(Request $request, string $trxId)
    {
        if ($request->bearerToken() !== env('GATEWAY_API_KEY')) {
            return response()->json(['message' => 'Unauthorized Gateway Key'], 401);
        }

        $trx = GatewayTransaction::where('trx_id', $trxId)->firstOrFail();
        $response = $this->settleAndDispatchWebhook($trx);

        return response()->json([
            'trx_id'            => $trx->trx_id,
            'status'            => $trx->status,
            'webhook_delivered' => $response->successful(),
            'webhook_response'  => $response->json(),
        ], $response->successful() ? 200 : 502);
    }

    // Endpoint utama: terima foto bukti dari Toko (8080), validasi OCR & akun kasir, lalu kirim webhook
    public function submitProof(Request $request, string $trxId, ProofOcrVerifier $verifier)
    {
        if ($request->bearerToken() !== env('GATEWAY_API_KEY')) {
            return response()->json(['message' => 'Unauthorized Gateway Key'], 401);
        }

        $trx = GatewayTransaction::where('trx_id', $trxId)->firstOrFail();

        if ($trx->status === 'SETTLED') {
            return response()->json([
                'trx_id'  => $trx->trx_id,
                'status'  => 'SETTLED',
                'message' => 'Transaksi sudah lunas sebelumnya.',
            ]);
        }

        $request->validate([
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $file = $request->file('proof');
        $hash = hash_file('sha256', $file->getRealPath());

        // Tolak jika file gambar bukti yang sama pernah dipakai pada transaksi lain
        if (GatewayTransaction::where('proof_hash', $hash)->where('id', '!=', $trx->id)->exists()) {
            return response()->json([
                'message' => 'Bukti pembayaran ini sudah pernah digunakan pada transaksi lain.',
            ], 422);
        }

        $path = $file->store('gateway-proofs', 'public');
        $fullPath = storage_path('app/public/' . $path);

        // Jalankan pembacaan OCR & pengecekan akun kasir
        $check = $verifier->verify($fullPath, (int) $trx->amount, $trx->order_code);

        if (!$check['valid']) {
            $trx->update([
                'status'            => 'REJECTED',
                'proof_path'        => $path,
                'proof_hash'        => $hash,
                'proof_uploaded_at' => now(),
                'notes'             => $check['reason'],
            ]);

            return response()->json([
                'trx_id'   => $trx->trx_id,
                'status'   => 'REJECTED',
                'message'  => $check['reason'],
                'ocr_text' => $check['raw_text'],
            ], 422);
        }

        $trx->update([
            'proof_path'        => $path,
            'proof_hash'        => $hash,
            'proof_uploaded_at' => now(),
            'notes'             => $check['reason'],
        ]);

        $response = $this->settleAndDispatchWebhook($trx);

        return response()->json([
            'trx_id'            => $trx->trx_id,
            'status'            => $trx->status,
            'message'           => $check['reason'],
            'webhook_delivered' => $response->successful(),
        ], $response->successful() ? 200 : 502);
    }

    private function settleAndDispatchWebhook(GatewayTransaction $trx)
    {
        if ($trx->status !== 'SETTLED') {
            $trx->update([
                'status'  => 'SETTLED',
                'paid_at' => now(),
            ]);
        }

        $signature = hash_hmac(
            'sha256',
            "{$trx->trx_id}|{$trx->order_code}|{$trx->amount}|SETTLED",
            env('GATEWAY_WEBHOOK_SECRET')
        );

        return Http::timeout(8)->post($trx->callback_url, [
            'trx_id'     => $trx->trx_id,
            'order_code' => $trx->order_code,
            'amount'     => $trx->amount,
            'status'     => 'SETTLED',
            'signature'  => $signature,
        ]);
    }
}
