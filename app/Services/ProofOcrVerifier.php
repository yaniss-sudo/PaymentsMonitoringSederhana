<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;

class ProofOcrVerifier
{
    public function verify(string $imagePath, int $expectedAmount, string $orderCode): array
    {
        $result = Process::timeout(10)->run([
            'tesseract',
            $imagePath,
            'stdout',
            '-l',
            'ind+eng',
            '--psm',
            '6',
        ]);

        if (!$result->successful()) {
            return [
                'valid'    => false,
                'reason'   => 'Mesin OCR gagal membaca gambar bukti pembayaran.',
                'raw_text' => '',
            ];
        }

        $rawText = trim($result->output());
        $lower   = mb_strtolower($rawText);

        // 1. Cek kelayakan teks hasil OCR
        if (mb_strlen($lower) < 10) {
            return [
                'valid'    => false,
                'reason'   => 'Gambar tidak mengandung teks struk transaksi yang jelas.',
                'raw_text' => $rawText,
            ];
        }

        // 2. Cek kata kunci bukti transaksi / QRIS / transfer
        $keywords = [
            'berhasil', 'sukses', 'lunas', 'selesai', 'paid', 'success',
            'pembayaran', 'transfer', 'qris', 'transaksi', 'nominal', 'total', 'rp',
        ];

        $matchedKeywords = array_values(array_filter(
            $keywords,
            fn (string $kw) => str_contains($lower, $kw)
        ));

        if (count($matchedKeywords) < 2) {
            return [
                'valid'    => false,
                'reason'   => 'Gambar tidak dikenali sebagai bukti transfer atau pembayaran QRIS.',
                'raw_text' => $rawText,
            ];
        }

        // 3. Cek kecocokan nominal pembayaran
        $formattedDot   = number_format($expectedAmount, 0, ',', '.');
        $formattedComma = number_format($expectedAmount, 0, '.', ',');
        $plainDigits    = (string) $expectedAmount;

        $normalizedNumbers = preg_replace('/(?<=\d)[.,](?=\d{3}\b)/', '', $lower);
        $amountMatched = str_contains($lower, $formattedDot)
            || str_contains($lower, $formattedComma)
            || preg_match('/\b' . preg_quote($plainDigits, '/') . '\b/', $normalizedNumbers) === 1;

        if (!$amountMatched) {
            return [
                'valid'    => false,
                'reason'   => "Nominal Rp {$formattedDot} tidak ditemukan pada bukti pembayaran.",
                'raw_text' => $rawText,
            ];
        }

        // 4. Wajib cocok dengan salah satu akun kasir / penerima terdaftar
        $recipientsRaw = (string) env('GATEWAY_RECIPIENT_ACCOUNTS', 'AXEN');
        $recipients = array_filter(array_map('trim', explode(',', $recipientsRaw)));

        $compactText = preg_replace('/[\s\-\.]/', '', $lower);
        $matchedRecipient = null;

        foreach ($recipients as $account) {
            $accLower   = mb_strtolower($account);
            $accCompact = preg_replace('/[\s\-\.]/', '', $accLower);

            if ($accCompact !== '' && (str_contains($lower, $accLower) || str_contains($compactText, $accCompact))) {
                $matchedRecipient = $account;
                break;
            }
        }

        if ($matchedRecipient === null) {
            return [
                'valid'    => false,
                'reason'   => 'Penerima pada bukti transfer tidak cocok dengan akun kasir resmi.',
                'raw_text' => $rawText,
            ];
        }

        return [
            'valid'             => true,
            'reason'            => "Bukti terverifikasi otomatis (Penerima: {$matchedRecipient}).",
            'matched_recipient' => $matchedRecipient,
            'matched_keywords'  => $matchedKeywords,
            'raw_text'          => $rawText,
        ];
    }
}
