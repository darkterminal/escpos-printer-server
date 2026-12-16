<?php

declare(strict_types=1);

namespace Tests\Unit;

use Darkterminal\EscposPrinterServer\Support\PayloadNormalizer;
use Darkterminal\EscposPrinterServer\Support\PayloadValidator;

test('legacy payload shape normalizes to canonical receipt_data', function () {
    $legacy = [
        'from' => 'posclient',
        'printer_name' => 'EPSON TM-U220 Receipt',
        'printer_settings' => [
            'interface' => 'linux-usb',
            'template' => 'epson',
            'pull_cash_drawer' => false,
            'line_feed_each_in_items' => 1,
            'more_new_line' => 0,
            'custom_print_header' => ['TOKO A'],
            'custom_print_footer' => ['TERIMA KASIH'],
            'custom_language' => [
                'operator' => 'Operator',
                'time' => 'Waktu',
                'trx_number' => 'No TRX',
                'costumer_name' => 'Pelanggan',
                'tax' => 'Pajak',
                'member' => 'Diskon Member',
                'discount' => 'Diskon',
                'total' => 'Total',
                'paid' => 'Tunai',
                'return' => 'Kembali',
                'tempo' => 'Jatuh Tempo',
                'saving' => 'Titipan',
                'loan' => 'Piutang',
            ],
        ],
        'trx' => [
            'tgl_transaksi' => '2026-12-13',
            'trx' => 'TRX001',
            'nama_pelanggan' => 'Budi',
            'pajak' => '1000',
            'diskon' => '2000',
            'potongan_member' => '3000',
            'total_transaksi' => '90000',
            'uang_diterima' => '100000',
            'uang_kembali' => '10000',
            'jenis_pembayaran' => 'Tunai',
        ],
        'belanja' => [
            [
                'barang_nama' => 'Kopi Robusta 250gr',
                'harga' => '45000',
                'jumlah' => '2',
                'sub_total' => '90000',
            ],
        ],
        'promo' => ['Promo akhir tahun'],
        'alamat_gudang' => 'Jl. Merdeka No. 1',
        'app_name' => 'TOKO A',
        'nama_lengkap' => 'Kasir A',
    ];

    $normalized = PayloadNormalizer::normalize($legacy);
    $validated = PayloadValidator::validate($normalized);

    expect($validated['receipt_data']['app_name'])->toBe('TOKO A')
        ->and($validated['receipt_data']['full_name'])->toBe('Kasir A')
        ->and($validated['receipt_data']['store_address'])->toBe('Jl. Merdeka No. 1')
        ->and($validated['receipt_data']['promo'])->toBe(['Promo akhir tahun'])
        ->and($validated['receipt_data']['transaction']['date_transaction'])->toBe('2026-12-13')
        ->and($validated['receipt_data']['transaction']['transaction'])->toBe('TRX001')
        ->and($validated['receipt_data']['transaction']['customer_name'])->toBe('Budi')
        ->and($validated['receipt_data']['transaction']['tax'])->toBe(1000)
        ->and($validated['receipt_data']['transaction']['discount'])->toBe(2000)
        ->and($validated['receipt_data']['transaction']['member_discount'])->toBe(3000)
        ->and($validated['receipt_data']['transaction']['total_transaction'])->toBe(90000)
        ->and($validated['receipt_data']['transaction']['paid'])->toBe(100000)
        ->and($validated['receipt_data']['transaction']['paid_return'])->toBe(10000)
        ->and($validated['receipt_data']['transaction']['payment'])->toBe('Tunai')
        ->and($validated['receipt_data']['cart'][0]['item_name'])->toBe('Kopi Robusta 250gr')
        ->and($validated['receipt_data']['cart'][0]['price'])->toBe(45000)
        ->and($validated['receipt_data']['cart'][0]['qty'])->toBe(2)
        ->and($validated['receipt_data']['cart'][0]['sub_total'])->toBe(90000)
        ->and($validated['printer_settings']['custom_language']['transaction_number'])->toBe('No TRX')
        ->and($validated['printer_settings']['custom_language']['customer_name'])->toBe('Pelanggan')
        ->and($validated['printer_settings']['custom_language']['due_date'])->toBe('Jatuh Tempo');
});

test('legacy non cash payment maps to kredit and credit fields normalize', function () {
    $legacy = [
        'from' => 'posclient',
        'printer_name' => 'IW-8001',
        'printer_settings' => [
            'interface' => 'ethernet',
            'template' => 'epson',
        ],
        'trx' => [
            'tgl_transaksi' => '2026-12-13',
            'trx' => 'TRX002',
            'total_transaksi' => 90000,
            'jenis_pembayaran' => 'Non Tunai',
            'jatuh_tempo' => '2026-12-20',
            'uang_titip' => 20000,
            'piutang' => 70000,
        ],
        'belanja' => [
            [
                'barang_nama' => 'PATI SG',
                'harga' => 254500,
                'jumlah' => '100 Sak',
                'sub_total' => 25450000,
            ],
        ],
        'nama_lengkap' => 'Kasir B',
        'app_name' => 'TOKO B',
    ];

    $normalized = PayloadNormalizer::normalize($legacy);
    $validated = PayloadValidator::validate($normalized);

    expect($validated['receipt_data']['transaction']['payment'])->toBe('Kredit')
        ->and($validated['receipt_data']['transaction']['due_date'])->toBe('2026-12-20')
        ->and($validated['receipt_data']['transaction']['deposit'])->toBe(20000)
        ->and($validated['receipt_data']['transaction']['loan'])->toBe(70000)
        ->and($validated['receipt_data']['cart'][0]['qty'])->toBe(100)
        ->and($validated['receipt_data']['cart'][0]['qty_display'])->toBe('100 Sak');
});

test('normalizer does not overwrite canonical values', function () {
    $payload = [
        'from' => 'posclient',
        'printer_name' => 'IW-8001',
        'printer_settings' => [
            'interface' => 'ethernet',
            'template' => 'epson',
            'custom_language' => [
                'transaction_number' => 'Nomor',
                'trx_number' => 'Legacy',
            ],
        ],
        'receipt_data' => [
            'app_name' => 'NEW APP',
            'full_name' => 'New Cashier',
            'transaction' => [
                'date_transaction' => '2026-12-13',
                'transaction' => 'NEWTRX',
                'total_transaction' => 1000,
                'paid_return' => 50,
            ],
            'cart' => [
                [
                    'item_name' => 'Item',
                    'price' => 1000,
                    'qty' => 1,
                ],
            ],
        ],
        'trx' => [
            'tgl_transaksi' => '2000-01-01',
            'trx' => 'OLDTRX',
            'total_transaksi' => 9999,
            'uang_kembali' => 9999,
        ],
        'nama_lengkap' => 'Old Cashier',
        'app_name' => 'OLD APP',
    ];

    $normalized = PayloadNormalizer::normalize($payload);

    expect($normalized['receipt_data']['app_name'])->toBe('NEW APP')
        ->and($normalized['receipt_data']['full_name'])->toBe('New Cashier')
        ->and($normalized['receipt_data']['transaction']['transaction'])->toBe('NEWTRX')
        ->and($normalized['receipt_data']['transaction']['date_transaction'])->toBe('2026-12-13')
        ->and($normalized['receipt_data']['transaction']['total_transaction'])->toBe(1000)
        ->and($normalized['receipt_data']['transaction']['paid_return'])->toBe(50)
        ->and($normalized['printer_settings']['custom_language']['transaction_number'])->toBe('Nomor');
});

test('testprinter without receipt_data gets a default receipt for web ui', function () {
    $payload = [
        'from' => 'testprinter',
        'printer_name' => 'IW-8001',
        'printer_settings' => [
            'interface' => 'ethernet',
            'printer_host' => '192.168.1.150',
            'printer_port' => 9100,
            'template' => 'epson',
        ],
    ];

    $normalized = PayloadNormalizer::normalize($payload);
    $validated = PayloadValidator::validate($normalized);

    expect($validated['from'])->toBe('testprinter')
        ->and($validated['receipt_data']['app_name'])->toBe('ESC/POS Printer Server')
        ->and($validated['receipt_data']['transaction']['transaction'])->toBe('TEST-PRINT')
        ->and($validated['receipt_data']['cart'])->toHaveCount(1);
});

test('top-level printer_name is copied into printer_settings when missing', function () {
    $payload = [
        'from' => 'posclient',
        'printer_name' => 'EPSON TM-U220 Receipt',
        'printer_settings' => [
            'interface' => 'windows-usb',
            'printer_host' => '192.168.110.46',
            'template' => 'epson',
            'pull_cash_drawer' => false,
            'line_feed_each_in_items' => 1,
            'more_new_line' => 1,
        ],
        'receipt_data' => [
            'app_name' => 'TOKO A',
            'full_name' => 'Kasir A',
            'transaction' => [
                'date_transaction' => '2026-12-10',
                'transaction' => 'SPKG1-000000142',
                'total_transaction' => 760000,
            ],
            'cart' => [
                ['item_name' => 'TEPUNG COKRO', 'price' => 220000, 'qty' => 2],
            ],
        ],
    ];

    $normalized = PayloadNormalizer::normalize($payload);

    expect($normalized['printer_settings']['printer_name'])->toBe('EPSON TM-U220 Receipt');
});

test('layout aliases normalize to delivery_order', function () {
    $payload = [
        'from' => 'posclient',
        'printer_name' => 'EPSON TM-U220 Receipt',
        'printer_settings' => [
            'interface' => 'windows-usb',
            'template' => 'epson',
            'layout' => 'surat_perintah_kirim',
        ],
        'receipt_data' => [
            'app_name' => 'TOKO A',
            'full_name' => 'Kasir A',
            'transaction' => [
                'date_transaction' => '2026-12-10',
                'transaction' => 'SPKG1-000000142',
                'total_transaction' => 760000,
            ],
            'cart' => [
                ['item_name' => 'TEPUNG COKRO', 'price' => 220000, 'qty' => 2],
            ],
        ],
    ];

    $normalized = PayloadNormalizer::normalize($payload);
    $validated = PayloadValidator::validate($normalized);

    expect($validated['printer_settings']['layout'])->toBe('delivery_order');
});
