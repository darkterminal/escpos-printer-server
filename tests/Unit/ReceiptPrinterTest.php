<?php

declare(strict_types=1);

use Darkterminal\EscposPrinterServer\ReceiptPrinter;

test('spk date is formatted as yyyy-mm-dd', function () {
    $printer = new class extends ReceiptPrinter
    {
        public function expose(string $value): string
        {
            return $this->formatSpkDate($value);
        }
    };

    expect($printer->expose('2026-12-10T00:00:00.000Z'))->toBe('2026-12-10')
        ->and($printer->expose('2026-12-10'))->toBe('2026-12-10')
        ->and($printer->expose('2026-12-10 08:30:00'))->toBe('2026-12-10');
});

test('delivery order layout filters duplicate spk promo lines', function () {
    $printer = new class extends ReceiptPrinter
    {
        /**
         * @param  array<string,mixed>  $receiptData
         * @param  array<string,mixed>  $printerSettings
         * @return list<string>
         */
        public function expose(array $receiptData, array $printerSettings): array
        {
            return $this->filterPromoLines($receiptData, $printerSettings);
        }
    };

    $receiptData = [
        'transaction' => [
            'spk_number' => 'SPKG1-000000142',
            'spk_sender' => 'FERDO',
        ],
        'promo' => [
            'SPK: SPKG1-000000142',
            'Pengirim: FERDO',
            'Promo akhir tahun',
        ],
    ];

    $filtered = $printer->expose($receiptData, ['layout' => 'delivery_order']);

    expect($filtered)->toBe(['Promo akhir tahun']);
});

test('receipt layout keeps promo lines unchanged', function () {
    $printer = new class extends ReceiptPrinter
    {
        /**
         * @param  array<string,mixed>  $receiptData
         * @param  array<string,mixed>  $printerSettings
         * @return list<string>
         */
        public function expose(array $receiptData, array $printerSettings): array
        {
            return $this->filterPromoLines($receiptData, $printerSettings);
        }
    };

    $receiptData = [
        'transaction' => [
            'spk_number' => 'SPKG1-000000142',
            'spk_sender' => 'FERDO',
        ],
        'promo' => [
            'SPK: SPKG1-000000142',
            'Pengirim: FERDO',
        ],
    ];

    $filtered = $printer->expose($receiptData, ['layout' => 'receipt']);

    expect($filtered)->toBe([
        'SPK: SPKG1-000000142',
        'Pengirim: FERDO',
    ]);
});
