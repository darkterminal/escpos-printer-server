<?php

declare(strict_types=1);

namespace Darkterminal\EscposPrinterServer\Support;

/**
 * Normalizes legacy thermal-printer-server payloads into the canonical
 * escpos-printer-server shape.
 *
 * This normalizer is additive: it fills canonical fields when missing and
 * preserves unknown/original keys.
 */
final class PayloadNormalizer
{
    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function normalize(array $payload): array
    {
        $normalized = $payload;

        $normalized = self::normalizeLegacyReceipt($normalized);
        $normalized = self::normalizePrinterSettings($normalized);
        $normalized = self::normalizeTestPrinterPayload($normalized);

        return $normalized;
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    private static function normalizeLegacyReceipt(array $payload): array
    {
        $receipt = is_array($payload['receipt_data'] ?? null) ? $payload['receipt_data'] : [];

        $hasLegacyShape = isset($payload['trx']) || isset($payload['belanja']) || isset($payload['nama_lengkap']) || isset($payload['alamat_gudang']);
        if (! $hasLegacyShape && ! isset($payload['receipt_data'])) {
            return $payload;
        }

        if (! isset($receipt['app_name']) && isset($payload['app_name']) && is_string($payload['app_name'])) {
            $receipt['app_name'] = $payload['app_name'];
        }

        if (! isset($receipt['full_name'])) {
            $fullName = $payload['nama_lengkap'] ?? $payload['full_name'] ?? null;
            if (is_string($fullName) && $fullName !== '') {
                $receipt['full_name'] = $fullName;
            }
        }

        if (! isset($receipt['store_address'])) {
            $address = $payload['alamat_gudang'] ?? $payload['store_address'] ?? null;
            if (is_string($address) && $address !== '') {
                $receipt['store_address'] = $address;
            }
        }

        if (! isset($receipt['promo']) && isset($payload['promo']) && is_array($payload['promo'])) {
            $receipt['promo'] = $payload['promo'];
        }

        $transaction = is_array($receipt['transaction'] ?? null) ? $receipt['transaction'] : [];
        $legacyTrx = is_array($payload['trx'] ?? null) ? $payload['trx'] : [];
        $transaction = self::normalizeTransaction($transaction, $legacyTrx);
        if ($transaction !== []) {
            $receipt['transaction'] = $transaction;
        }

        $cart = is_array($receipt['cart'] ?? null) ? $receipt['cart'] : [];
        $legacyCart = is_array($payload['belanja'] ?? null) ? $payload['belanja'] : null;
        if ($cart === [] && is_array($legacyCart)) {
            $receipt['cart'] = self::normalizeCart($legacyCart);
        }

        if ($receipt !== []) {
            $payload['receipt_data'] = $receipt;
        }

        return $payload;
    }

    /**
     * @param  array<mixed>  $transaction
     * @param  array<mixed>  $legacy
     * @return array<mixed>
     */
    private static function normalizeTransaction(array $transaction, array $legacy): array
    {
        $map = [
            'date_transaction' => ['date_transaction', 'tgl_transaksi'],
            'transaction' => ['transaction', 'trx', 'no_transaksi'],
            'customer_name' => ['customer_name', 'nama_pelanggan'],
            'tax' => ['tax', 'pajak'],
            'member_discount' => ['member_discount', 'potongan_member'],
            'discount' => ['discount', 'diskon'],
            'total_transaction' => ['total_transaction', 'total_transaksi'],
            'paid' => ['paid', 'uang_diterima'],
            'paid_return' => ['paid_return', 'uang_kembali'],
            'payment' => ['payment', 'jenis_pembayaran'],
            'deposit' => ['deposit', 'uang_titip'],
            'due_date' => ['due_date', 'jatuh_tempo'],
            'loan' => ['loan', 'piutang'],
        ];

        foreach ($map as $canonical => $aliases) {
            if (array_key_exists($canonical, $transaction) && $transaction[$canonical] !== null && $transaction[$canonical] !== '') {
                continue;
            }

            foreach ($aliases as $alias) {
                if (array_key_exists($alias, $legacy) && $legacy[$alias] !== null && $legacy[$alias] !== '') {
                    $transaction[$canonical] = $legacy[$alias];
                    break;
                }
                if (array_key_exists($alias, $transaction) && $transaction[$alias] !== null && $transaction[$alias] !== '') {
                    $transaction[$canonical] = $transaction[$alias];
                    break;
                }
            }
        }

        if (isset($transaction['payment']) && is_string($transaction['payment'])) {
            $payment = trim($transaction['payment']);
            if (strcasecmp($payment, 'Non Tunai') === 0) {
                $transaction['payment'] = 'Kredit';
            }
        }

        return $transaction;
    }

    /**
     * @param  array<mixed>  $legacyCart
     * @return array<mixed>
     */
    private static function normalizeCart(array $legacyCart): array
    {
        $items = [];

        foreach ($legacyCart as $item) {
            if (! is_array($item)) {
                $items[] = $item;

                continue;
            }

            $normalized = $item;

            if (! isset($normalized['item_name']) && isset($item['barang_nama'])) {
                $normalized['item_name'] = $item['barang_nama'];
            }

            if (! isset($normalized['qty']) && isset($item['jumlah'])) {
                $normalized['qty'] = self::normalizeQuantity($item['jumlah']);
                if (is_string($item['jumlah']) && ! is_numeric(trim($item['jumlah']))) {
                    $normalized['qty_display'] = $item['jumlah'];
                }
            }

            if (! isset($normalized['price']) && isset($item['harga'])) {
                $normalized['price'] = $item['harga'];
            }

            if (! isset($normalized['sub_total']) && isset($item['sub_total'])) {
                $normalized['sub_total'] = $item['sub_total'];
            }

            $items[] = $normalized;
        }

        return $items;
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    private static function normalizePrinterSettings(array $payload): array
    {
        if (! isset($payload['printer_settings']) || ! is_array($payload['printer_settings'])) {
            return $payload;
        }

        $settings = $payload['printer_settings'];

        if ((! isset($settings['printer_name']) || ! is_string($settings['printer_name']) || trim($settings['printer_name']) === '')
            && isset($payload['printer_name']) && is_string($payload['printer_name']) && trim($payload['printer_name']) !== '') {
            $settings['printer_name'] = $payload['printer_name'];
        }

        if (isset($settings['layout']) && is_string($settings['layout'])) {
            $layout = strtolower(trim($settings['layout']));
            $layoutAliases = [
                'receipt' => 'receipt',
                'delivery_order' => 'delivery_order',
                'delivery-order' => 'delivery_order',
                'surat_perintah_kirim' => 'delivery_order',
                'spk' => 'delivery_order',
            ];
            if (isset($layoutAliases[$layout])) {
                $settings['layout'] = $layoutAliases[$layout];
            }
        }

        $language = is_array($settings['custom_language'] ?? null) ? $settings['custom_language'] : null;
        if ($language === null) {
            $payload['printer_settings'] = $settings;

            return $payload;
        }

        $aliases = [
            'transaction_number' => ['transaction_number', 'trx_number'],
            'customer_name' => ['customer_name', 'costumer_name'],
            'due_date' => ['due_date', 'tempo'],
            'discount' => ['discount', 'diskon', 'total_discount'],
        ];

        foreach ($aliases as $canonical => $keys) {
            if (array_key_exists($canonical, $language) && is_string($language[$canonical]) && $language[$canonical] !== '') {
                continue;
            }

            foreach ($keys as $key) {
                if (array_key_exists($key, $language) && is_string($language[$key]) && $language[$key] !== '') {
                    $language[$canonical] = $language[$key];
                    break;
                }
            }
        }

        $settings['custom_language'] = $language;
        $payload['printer_settings'] = $settings;

        return $payload;
    }

    /**
     * Web UI test print sends only printer settings; provide a safe default
     * receipt so validation and preview rendering can run.
     *
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    private static function normalizeTestPrinterPayload(array $payload): array
    {
        if (($payload['from'] ?? null) !== 'testprinter') {
            return $payload;
        }

        $receipt = $payload['receipt_data'] ?? null;
        if (is_array($receipt) && $receipt !== []) {
            return $payload;
        }

        $payload['receipt_data'] = [
            'app_name' => 'ESC/POS Printer Server',
            'store_address' => 'Test Print',
            'full_name' => 'Operator',
            'transaction' => [
                'date_transaction' => date('Y-m-d'),
                'transaction' => 'TEST-PRINT',
                'customer_name' => 'Walk-in Customer',
                'total_transaction' => 10000,
                'paid' => 10000,
                'paid_return' => 0,
                'payment' => 'Cash',
            ],
            'cart' => [
                [
                    'item_name' => 'Test Item',
                    'price' => 10000,
                    'qty' => 1,
                    'sub_total' => 10000,
                ],
            ],
        ];

        return $payload;
    }

    private static function normalizeQuantity(mixed $value): mixed
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);
        if (is_numeric($trimmed)) {
            return $trimmed;
        }

        if (preg_match('/^-?\d+(?:[\.,]\d+)?/', $trimmed, $matches) === 1) {
            $number = str_replace(',', '.', $matches[0]);

            return is_numeric($number) ? $number : $value;
        }

        return $value;
    }
}
