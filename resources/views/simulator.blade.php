<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AXEN Pay Simulator — {{ $trx->trx_id }}</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #0f172a; color: #f8fafc; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 16px; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 16px; max-width: 380px; width: 100%; padding: 24px; text-align: center; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; margin-bottom: 12px; }
        .pending { background: rgba(245,158,11,.15); color: #fbbf24; border: 1px solid #f59e0b; }
        .settled { background: rgba(16,185,129,.15); color: #34d399; border: 1px solid #10b981; }
        .qris-box { background: #fff; padding: 12px; border-radius: 12px; margin: 16px auto; width: 210px; }
        .qris-box img { width: 100%; display: block; }
        .amount { font-size: 26px; font-weight: 800; margin: 8px 0; color: #38bdf8; }
        .btn { width: 100%; padding: 12px; border: none; border-radius: 10px; background: #10b981; color: #052e16; font-weight: 700; font-size: 15px; cursor: pointer; margin-top: 12px; }
        .info { font-size: 13px; color: #94a3b8; margin-top: 12px; }
    </style>
</head>
<body>
    <div class="card">
        <span class="badge {{ $trx->status === 'SETTLED' ? 'settled' : 'pending' }}">{{ $trx->status }}</span>
        <h3 style="margin:0;">AXEN Payment Gateway</h3>
        <div class="info">{{ $trx->trx_id }} &bull; Order: {{ $trx->order_code }}</div>
        <div class="amount">Rp {{ number_format($trx->amount, 0, ',', '.') }}</div>

        <div class="qris-box">
            <img src="{{ asset('qris-simulasi.png') }}" alt="QRIS Simulasi">
        </div>

        @if(session('status'))
            <p style="font-size:13px; color:#34d399;">{{ session('status') }}</p>
        @endif

        @if($trx->status !== 'SETTLED')
            <form method="POST" action="{{ url('/pay/' . $trx->trx_id . '/confirm') }}">
                @csrf
                <button type="submit" class="btn">Simulasi Pembayaran QRIS Berhasil</button>
            </form>
        @else
            <p style="color:#34d399; font-weight:600; font-size:14px;">Transaksi Selesai & Voucher Sudah Diterbitkan</p>
        @endif
    </div>
</body>
</html>
