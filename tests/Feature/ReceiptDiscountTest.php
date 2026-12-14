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

test('testPrinter prints receipt with human-readable qty string', function () {
    $printer = new ReceiptPrinter;
    $printer->receiptData = [
        'app_name' => 'TOKO QTY',
        'full_name' => 'Kasir A',
        'transaction' => [
            'date_transaction' => '2026-12-13',
            'transaction' => 'TRX-QTY-001',
            'total_transaction' => 25450000,
            'payment' => 'Cash',
        ],
        'cart' => [
            [
                'item_name' => 'PATI SG',
                'price' => 254500,
                'qty' => '100 Sak',
                'sub_total' => 25450000,
            ],
            [
                'item_name' => 'GULA MERAH',
                'price' => 15000,
                'qty' => '2 pcs',
                'sub_total' => 30000,
            ],
        ],
    ];
    $printer->printerSettings = [
        'template' => 'epson',
    ];

    ob_start();
    try {
        $printer->testPrinter();
        $output = ob_get_clean();
    } catch (\Throwable $e) {
        ob_end_clean();

        throw $e;
    }

    expect($output)->toContain('TOKO QTY')
        ->and($output)->toContain('100 Sak')
        ->and($output)->toContain('2 pcs')
        ->and($output)->toContain('PATI SG');
});

test('testPrinter prints credit loan only when payload provides it', function () {
    $base = [
        'app_name' => 'TOKO KREDIT',
        'full_name' => 'Kasir A',
        'transaction' => [
            'date_transaction' => '2026-12-13',
            'transaction' => 'TRX-CREDIT-001',
            'total_transaction' => 100000,
            'payment' => 'Kredit',
            'deposit' => 20000,
            'due_date' => '2026-12-20',
        ],
        'cart' => [
            [
                'item_name' => 'Barang A',
                'price' => 100000,
                'qty' => 1,
                'sub_total' => 100000,
            ],
        ],
    ];

    $settings = ['template' => 'epson'];

    $withoutLoan = new ReceiptPrinter;
    $withoutLoan->receiptData = $base;
    $withoutLoan->printerSettings = $settings;

    ob_start();
    try {
        $withoutLoan->testPrinter();
        $outputWithoutLoan = ob_get_clean();
    } catch (\Throwable $e) {
        ob_end_clean();
        throw $e;
    }

    $withLoan = new ReceiptPrinter;
    $withLoan->receiptData = array_replace_recursive($base, [
        'transaction' => ['loan' => 80000],
    ]);
    $withLoan->printerSettings = $settings;

    ob_start();
    try {
        $withLoan->testPrinter();
        $outputWithLoan = ob_get_clean();
    } catch (\Throwable $e) {
        ob_end_clean();
        throw $e;
    }

    expect($outputWithoutLoan)->not->toContain('80.000')
        ->and($outputWithLoan)->toContain('80.000');
});
