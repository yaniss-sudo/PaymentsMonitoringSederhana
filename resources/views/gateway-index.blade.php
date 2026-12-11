<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AXEN Payment Gateway Simulator</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #0f172a; color: #f8fafc; margin: 0; padding: 32px 16px; }
        .container { max-width: 820px; margin: 0 auto; }
        h1 { font-size: 22px; margin-bottom: 4px; }
        p { color: #94a3b8; font-size: 14px; margin-top: 0; }
        table { width: 100%; border-collapse: collapse; background: #1e293b; border-radius: 12px; overflow: hidden; margin-top: 20px; }
        th, td { padding: 12px 16px; text-align: left; border-bottom: 1px solid #334155; font-size: 14px; }
        th { background: #0f172a; color: #94a3b8; font-weight: 600; }
        .badge { padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .pending { background: rgba(245,158,11,.15); color: #fbbf24; }
        .settled { background: rgba(16,185,129,.15); color: #34d399; }
        a.btn { display: inline-block; padding: 6px 12px; background: #38bdf8; color: #0f172a; text-decoration: none; border-radius: 6px; font-weight: 700; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>AXEN Payment Gateway Simulator</h1>
        <p>Server simulasi pembayaran QRIS & Webhook untuk Toko AXEN (Port 8080)</p>

        <table>
            <thead>
                <tr>
                    <th>ID Transaksi</th>
                    <th>Kode Order</th>
                    <th>Nominal</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $trx)
                <tr>
                    <td><b>{{ $trx->trx_id }}</b></td>
                    <td>{{ $trx->order_code }}</td>
                    <td>Rp {{ number_format($trx->amount, 0, ',', '.') }}</td>
                    <td>
                        <span class="badge {{ $trx->status === 'SETTLED' ? 'settled' : 'pending' }}">
                            {{ $trx->status }}
                        </span>
                    </td>
                    <td><a href="{{ url('/pay/' . $trx->trx_id) }}" class="btn">Buka Halaman Bayar</a></td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" style="text-align:center; color:#94a3b8; padding:24px;">
                        Belum ada transaksi masuk dari Toko AXEN.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
