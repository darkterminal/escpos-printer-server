<?php

declare(strict_types=1);

namespace Tests\Feature;

use Darkterminal\EscposPrinterServer\ReceiptPrinter;

test('testPrinter prints receipt with discount promo and change', function () {
    $printer = new ReceiptPrinter;
    $printer->receiptData = [
        'app_name' => 'TOKO DISKON',
        'full_name' => 'Kasir A',
        'transaction' => [
            'date_transaction' => '2026-12-13',
            'transaction' => 'TRX-DISC-001',
            'total_transaction' => 14000,
            'tax' => 1000,
            'discount' => 2000,
            'member_discount' => 500,
            'paid' => 20000,
            'paid_return' => 6000,
            'payment' => 'Cash',
        ],
        'cart' => [
            [
                'item_name' => 'Kopi Robusta 250gr',
                'price' => 5000,
                'qty' => 2,
                'sub_total' => 10000,
            ],
        ],
        'promo' => ['Promo akhir tahun'],
    ];
    $printer->printerSettings = [
        'template' => 'epson',
        'custom_language' => [
            'discount' => 'Diskon',
            'member' => 'Diskon Member',
            'return' => 'Kembalian',
        ],
    ];

    ob_start();
    try {
        $printer->testPrinter();
        $output = ob_get_clean();
    } catch (\Throwable $e) {
        ob_end_clean();

        throw $e;
    }

    expect($output)->toContain('TOKO DISKON')
        ->and($output)->toContain('Kembalian')
        ->and($output)->toContain('Diskon')
        ->and($output)->toContain('Promo akhir tahun');
});
