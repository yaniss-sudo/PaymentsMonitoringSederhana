<?php

namespace App\Http\Controllers;

use App\Models\GatewayTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GatewayController extends Controller
{
    // 0. Halaman utama daftar transaksi di Payment Gateway Simulator
    public function index()
    {
        $transactions = GatewayTransaction::latest()->get();
        return view('gateway-index', compact('transactions'));
    }

    // 1. Endpoint API dipanggil oleh Toko (Port 8080) saat pelanggan checkout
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

    // 2. Halaman Simulator Pembayaran QRIS (dibuka di browser/HP saat demo)
    public function showSimulator(string $trxId)
    {
        $trx = GatewayTransaction::where('trx_id', $trxId)->firstOrFail();
        return view('simulator', compact('trx'));
    }

    // 3. Aksi saat tombol "Simulasi Bayar Berhasil" ditekan -> tembak Webhook ke Port 8080
    public function simulatePay(string $trxId)
    {
        $trx = GatewayTransaction::where('trx_id', $trxId)->firstOrFail();

        if ($trx->status !== 'SETTLED') {
            $trx->update([
                'status'  => 'SETTLED',
                'paid_at' => now(),
            ]);
        }

        // Buat signature HMAC-SHA256 layaknya Midtrans/Xendit
        $signature = hash_hmac(
            'sha256',
            "{$trx->trx_id}|{$trx->order_code}|{$trx->amount}|SETTLED",
            env('GATEWAY_WEBHOOK_SECRET')
        );

        // Kirim Webhook POST ke proyek kedua (Port 8080)
        $response = Http::timeout(5)->post($trx->callback_url, [
            'trx_id'     => $trx->trx_id,
            'order_code' => $trx->order_code,
            'amount'     => $trx->amount,
            'status'     => 'SETTLED',
            'signature'  => $signature,
        ]);

        return back()->with('status', $response->successful()
            ? 'Pembayaran berhasil disimulasikan & Webhook terkirim ke Toko!'
            : 'Status lunas tersimpan, tetapi Webhook ke Toko gagal (' . $response->status() . ').');
    }
}
