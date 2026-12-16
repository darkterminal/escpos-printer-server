<?php
declare(strict_types=1);

namespace Darkterminal\EscposPrinterServer;

use Darkterminal\EscposPrinterServer\Utils\CommonTrait;
use Darkterminal\EscposPrinterServer\Utils\LoggerTrait;
use Mike42\Escpos\CapabilityProfile;
use Mike42\Escpos\PrintConnectors\CupsPrintConnector;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;

class ReceiptPrinter
{
    use CommonTrait;
    use LoggerTrait;

    public array $receiptData;
    public array $printerSettings;
    private string $printedAt = '';

    public function __construct() {}

    /**
     * Print receipt based on the provided data
     */
    public function printReceipt(): void
    {
        try {
            $this->printedAt = date('Y-m-d H:i:s');

            // Validate receipt data
            $this->validateReceiptData($this->receiptData);

            // Create printer connector
            $connector = $this->createPrinterConnector($this->printerSettings);
            $printer = new Printer($connector);

            // Print all sections
            $this->printHeader(
                $printer,
                $this->receiptData,
                $this->printerSettings
            );
            $this->printSubHeader(
                $printer,
                $this->receiptData,
                $this->printerSettings
            );
            $this->printOperatorDetails(
                $printer,
                $this->receiptData,
                $this->printerSettings
            );
            $this->printShoppingDetails(
                $printer, 
                $this->receiptData, 
                $this->printerSettings
            );
            $this->printPromoSection(
                $printer, 
                $this->receiptData, 
                $this->printerSettings
            );
            $this->printFooter(
                $printer, 
                $this->receiptData, 
                $this->printerSettings
            );
            $this->printSubFooter(
                $printer, 
                $this->printerSettings
            );

            // Cut and pulse if configured
            $printer->cut();
            if ($this->printerSettings['pull_cash_drawer'] ?? false) {
                $printer->pulse();
            }

            $printer->close();

            $this->info(message: 'Receipt printed successfully');
        } catch (\Exception $e) {
            $this->error('Failed to print receipt: ' . $e->getMessage());
            throw $e;
        }
    }

    public function pullCashDrawer(): void
    {
        try {
            $connector = $this->createPrinterConnector($this->printerSettings);
            $printer = new Printer($connector);
            $printer->pulse();
            $printer->close();
            $this->info('Cash drawer pulled successfully');
        } catch (\Exception $e) {
            $this->error('Failed to pull cash drawer: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Test printer functionality
     */
    public function testPrinter(): void
    {
        try {
            $this->printedAt = date('Y-m-d H:i:s');

            $connector = new DummyPrintConnector();
            CapabilityProfile::load("TSP600");
            $printer = new Printer($connector);
            
            // Validate receipt data
            $this->validateReceiptData($this->receiptData);

            // Print all sections
            $this->printHeader(
                $printer,
                $this->receiptData,
                $this->printerSettings
            );
            $this->printSubHeader(
                $printer,
                $this->receiptData,
                $this->printerSettings
            );
            $this->printOperatorDetails(
                $printer,
                $this->receiptData,
                $this->printerSettings
            );
            $this->printShoppingDetails(
                $printer, 
                $this->receiptData, 
                $this->printerSettings
            );
            $this->printPromoSection(
                $printer, 
                $this->receiptData, 
                $this->printerSettings
            );
            $this->printFooter(
                $printer, 
                $this->receiptData, 
                $this->printerSettings
            );
            $this->printSubFooter(
                $printer, 
                $this->printerSettings
            );

            $printer->feed(2);
            $printer->cut();

            $data = $connector->getData();

            echo $data . PHP_EOL;
            
            $this->debug($data);

            $printer->close();

            $this->info('Printer test completed');
        } catch (\Exception $e) {
            $this->error('Printer test failed: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Check the configured printer connection without printing a receipt.
     *
     * A connector may be injected for testing; production calls use the
     * connector built from the current printer settings.
     */
    public function checkPrinter(?PrintConnector $connector = null): array
    {
        try {
            $connector ??= $this->createPrinterConnector($this->printerSettings);
            $printer = new Printer($connector);
            $printer->initialize();
            $printer->close();

            $this->info('Printer check succeeded (' . $this->printerSettings['interface'] . ')');

            return [
                'ok' => true,
                'interface' => $this->printerSettings['interface'],
                'host' => $this->printerSettings['printer_host'] ?? '',
            ];
        } catch (\Throwable $e) {
            $this->error('Printer check failed: ' . $e->getMessage());
            throw new \RuntimeException('Printer check failed: ' . $e->getMessage(), 0, $e);
        }
    }

    protected function formatSpkDate(string $value): string
    {
        $trimmed = trim($value);

        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        $timestamp = strtotime($trimmed);
        if ($timestamp !== false) {
            return date('Y-m-d', $timestamp);
        }

        return $trimmed;
    }

    /**
     * Create printer connector based on settings
     */
    private function createPrinterConnector(array $settings): CupsPrintConnector|FilePrintConnector|NetworkPrintConnector|WindowsPrintConnector
    {
        $allowed_interfaces = ['cups', 'ethernet', 'linux-usb', 'smb', 'windows-usb', 'windows-lpt'];

        if (!in_array($settings['interface'] ?? '', $allowed_interfaces)) {
            throw new \Exception('Invalid printer interface: ' . ($settings['interface'] ?? 'none'));
        }

        $printerName = $settings['printer_name'] ?? '';
        if (!is_string($printerName) || trim($printerName) === '') {
            $printerName = is_string($this->receiptData['printer_name'] ?? null) ? $this->receiptData['printer_name'] : '';
        }
        $printerName = is_string($printerName) ? trim($printerName) : '';

        switch ($settings['interface']) {
            case 'cups':
                if ($printerName === '') {
                    throw new \InvalidArgumentException('Invalid payload: printer_settings.printer_name is required for cups interface');
                }
                return new CupsPrintConnector($printerName);
            case 'ethernet':
                $host = $settings['printer_host'] ?? $printerName;
                $port = $settings['printer_port'] ?? 9100;
                if (!is_string($host) || trim($host) === '') {
                    throw new \InvalidArgumentException('Invalid payload: printer_settings.printer_host is required for ethernet interface');
                }
                return new NetworkPrintConnector($host, (int) $port);
            case 'linux-usb':
                if ($printerName === '') {
                    throw new \InvalidArgumentException('Invalid payload: printer_settings.printer_name is required for linux-usb interface');
                }
                return new FilePrintConnector($printerName);
            case 'smb':
            case 'windows-usb':
            case 'windows-lpt':
            default:
                if ($printerName === '') {
                    throw new \InvalidArgumentException('Invalid payload: printer_settings.printer_name is required for ' . $settings['interface'] . ' interface');
                }
                return new WindowsPrintConnector($printerName);
        }
    }

    /**
     * Validate receipt data structure
     */
    private function validateReceiptData(array $receiptData): void
    {
        $required_fields = ['app_name', 'full_name', 'transaction', 'cart'];

        foreach ($required_fields as $field) {
            if (!isset($receiptData[$field])) {
                throw new \Exception("Missing required receipt field: $field");
            }
        }

        if (isset($receiptData['transaction'])) {
            $required_transaction_fields = ['date_transaction', 'transaction', 'total_transaction'];
            foreach ($required_transaction_fields as $field) {
                if (!isset($receiptData['transaction'][$field])) {
                    throw new \Exception("Missing required transaction field: $field");
                }
            }
        }
    }

    /**
     * Get font settings based on template
     */
    private function getFontSettings(string $template): array
    {
        $selectPrinterFont = [
            'A' => Printer::FONT_A,
            'B' => Printer::FONT_B,
            'C' => Printer::FONT_C
        ];

        if ($template === 'epson') {
            return [
                'header_receipt' => $selectPrinterFont['B'],
                'sub_header_receipt' => $selectPrinterFont['B'],
                'detail_operator' => $selectPrinterFont['C'],
                'detail_cart' => $selectPrinterFont['C'],
                'sub_promo' => $selectPrinterFont['B'],
                'footer' => $selectPrinterFont['C'],
                'sub_footer' => $selectPrinterFont['B']
            ];
        } else {
            return [
                'header_receipt' => $selectPrinterFont['C'],
                'sub_header_receipt' => $selectPrinterFont['C'],
                'detail_operator' => $selectPrinterFont['C'],
                'detail_cart' => $selectPrinterFont['C'],
                'sub_promo' => $selectPrinterFont['C'],
                'footer' => $selectPrinterFont['C'],
                'sub_footer' => $selectPrinterFont['C']
            ];
        }
    }

    /**
     * Print receipt header
     */
    private function printHeader(Printer $printer, array $receiptData, array $printerSettings): void
    {
        $fontSettings = $this->getFontSettings($printerSettings['template']);
        $column_width = ($printerSettings['template'] === 'epson') ? 40 : 48;

        $printer->initialize();
        $printer->selectPrintMode(Printer::MODE_DOUBLE_HEIGHT);
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setFont($fontSettings['header_receipt']);
        $printer->setEmphasis(true);
        $printer->text($receiptData['app_name'] . "\n");
        $printer->setEmphasis(false);
        $printer->feed(1);
    }

    /**
     * Print receipt sub header
     */
    private function printSubHeader(Printer $printer, array $receiptData, array $printerSettings): void
    {
        $fontSettings = $this->getFontSettings($printerSettings['template']);

        $printer->initialize();
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setFont($fontSettings['sub_header_receipt']);
        $printer->setEmphasis(true);

        if (!empty($printerSettings['custom_print_header'])) {
            foreach ($printerSettings['custom_print_header'] as $header_line) {
                $header_text = str_replace(['\r\n', '<br>', '<br/>'], "\n", $header_line);
                $printer->text(strtoupper($header_text) . "\n");
            }
        } else {
            $printer->text("SERVING WHOLEHEARTEDLY\n");
            $printer->text(strtoupper(str_replace(["<br>", "<br/>"], "", $receiptData['store_address'] ?? "Default Address")) . "\n");
            $printer->text("Open 07:30 - 16:30\n");
        }

        $printer->setEmphasis(false);
        $printer->feed(1);
    }

    /**
     * Print operator details
     */
    private function printOperatorDetails(Printer $printer, array $receiptData, array $printerSettings): void
    {
        $fontSettings = $this->getFontSettings($printerSettings['template']);
        $column_width = ($printerSettings['template'] === 'epson') ? 40 : 48;
        $optnl = ($printerSettings['template'] === 'epson') ? 0 : ($printerSettings['more_new_line'] ?? 0);
        $more_new_line = str_repeat("\n", $optnl);
        $divider = str_repeat("-", $column_width) . "\n";

        $printer->initialize();
        $printer->setLineSpacing(20);
        $printer->setFont($fontSettings['detail_operator']);
        $printer->setEmphasis(true);
        $printer->text($divider);

        $custom_lang = $printerSettings['custom_language'] ?? [];
        $layout = $printerSettings['layout'] ?? 'receipt';

        $printer->text($this->makeWrappedAlignText(
            ($custom_lang['operator'] ?? 'Operator') . " : ",
            $receiptData['full_name'],
            $column_width
        ));
        $printer->text($more_new_line);

        if ($layout === 'delivery_order') {
            $spkNumber = $receiptData['transaction']['spk_number'] ?? null;
            if (is_string($spkNumber) && trim($spkNumber) !== '') {
                $printer->text($this->makeWrappedAlignText(
                    ($custom_lang['spk_number'] ?? 'No. Surat Kirim') . " : ",
                    $spkNumber,
                    $column_width
                ));
                $printer->text($more_new_line);
            }

            $spkSender = $receiptData['transaction']['spk_sender'] ?? null;
            if (is_string($spkSender) && trim($spkSender) !== '') {
                $printer->text($this->makeWrappedAlignText(
                    ($custom_lang['spk_sender'] ?? 'Nama Pengirim') . " : ",
                    $spkSender,
                    $column_width
                ));
                $printer->text($more_new_line);
            }

            $spkDate = $receiptData['transaction']['spk_date'] ?? null;
            if (is_string($spkDate) && trim($spkDate) !== '') {
                $spkTime = $receiptData['transaction']['spk_time'] ?? null;
                $spkDateTime = $this->formatSpkDate($spkDate);
                if (is_string($spkTime) && trim($spkTime) !== '') {
                    $spkDateTime .= ' ' . trim($spkTime);
                }

                $printer->text($this->makeWrappedAlignText(
                    ($custom_lang['spk_date'] ?? 'Tanggal SPK') . " : ",
                    $spkDateTime,
                    $column_width
                ));
                $printer->text($more_new_line);
            }
        }

        $date_transaction = $receiptData['transaction']['date_transaction'];

        $transactionTime = $receiptData['transaction']['time_transaction']
            ?? $receiptData['transaction']['transaction_time']
            ?? null;
        $transactionDateTime = is_string($transactionTime) && trim($transactionTime) !== ''
            ? $date_transaction . ' ' . trim($transactionTime)
            : $date_transaction;

        $printer->text($this->makeWrappedAlignText(
            ($custom_lang['time'] ?? 'Time') . " : ",
            $transactionDateTime,
            $column_width
        ));
        $printer->text($more_new_line);

        $printer->text($this->makeWrappedAlignText(
            ($custom_lang['transaction_number'] ?? 'Transaction Number') . " : ",
            $receiptData['transaction']['transaction'],
            $column_width
        ));
        $printer->text($more_new_line);

        $printer->text($this->makeWrappedAlignText(
            ($custom_lang['customer_name'] ?? 'Customer Name') . " : ",
            ($receiptData['transaction']['customer_name'] ?? 'Walk-in Customer'),
            $column_width
        ));
        $printer->text($more_new_line);

        $printer->text($divider);
        $printer->setEmphasis(false);
        $printer->feed(1);
    }

    /**
     * Print shopping details
     */
    private function printShoppingDetails(Printer $printer, array $receiptData, array $printerSettings): void
    {
        $fontSettings = $this->getFontSettings($printerSettings['template']);

        $printer->initialize();
        $printer->setLineSpacing(20);
        $printer->setFont($fontSettings['detail_cart']);
        $printer->setEmphasis(true);

        foreach ($receiptData['cart'] as $item) {
            $subTotalDisplay = array_key_exists('sub_total', $item) && $item['sub_total'] !== null && $item['sub_total'] !== ''
                ? $this->toIDR($item['sub_total'], false)
                : '';
            $printer->text($this->makeWrapText(
                $item['item_name'],
                $subTotalDisplay,
                $printerSettings['template']
            ));
            $qtyDisplay = $item['qty_display'] ?? $item['qty'];
            $printer->text('@ ' . $this->toIDR($item['price'], true) . " x " . $qtyDisplay . "\n");
            $printer->feed($printerSettings['line_feed_each_in_items'] ?? 1);
        }

        $printer->setEmphasis(false);
        $printer->feed(1);
    }

    /**
     * Print promotional section
     */
    private function printPromoSection(Printer $printer, array $receiptData, array $printerSettings): void
    {
        if (empty($receiptData['promo'])) {
            return;
        }

        $promoLines = $this->filterPromoLines($receiptData, $printerSettings);
        if ($promoLines === []) {
            return;
        }

        $fontSettings = $this->getFontSettings($printerSettings['template']);
        $column_width = ($printerSettings['template'] === 'epson') ? 40 : 48;
        $divider = str_repeat("-", $column_width) . "\n";

        $printer->initialize();
        $printer->setLineSpacing(20);
        $printer->feed(1);
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setFont($fontSettings['sub_promo']);
        $printer->setEmphasis(true);
        $printer->text($divider);

        foreach ($promoLines as $promo) {
            $printer->text(wordwrap($promo, 35, "\n") . "\n\n");
        }

        $printer->setEmphasis(false);
        $printer->feed(3);
    }

    /**
     * @param array<string,mixed> $receiptData
     * @param array<string,mixed> $printerSettings
     * @return list<string>
     */
    protected function filterPromoLines(array $receiptData, array $printerSettings): array
    {
        $lines = [];
        $layout = $printerSettings['layout'] ?? 'receipt';
        $transaction = is_array($receiptData['transaction'] ?? null) ? $receiptData['transaction'] : [];

        $spkNumber = is_string($transaction['spk_number'] ?? null) ? trim($transaction['spk_number']) : '';
        $spkSender = is_string($transaction['spk_sender'] ?? null) ? trim($transaction['spk_sender']) : '';

        foreach (($receiptData['promo'] ?? []) as $promo) {
            if (!is_string($promo)) {
                continue;
            }

            $trimmed = trim($promo);
            if ($trimmed === '') {
                continue;
            }

            if ($layout === 'delivery_order') {
                $normalized = strtolower($trimmed);

                if ($spkNumber !== '' && str_contains($normalized, strtolower($spkNumber))) {
                    if (str_starts_with($normalized, 'spk') || str_contains($normalized, 'surat kirim') || str_contains($normalized, 'no surat')) {
                        continue;
                    }
                }

                if ($spkSender !== '' && str_contains($normalized, strtolower($spkSender))) {
                    if (str_starts_with($normalized, 'pengirim') || str_contains($normalized, 'nama pengirim')) {
                        continue;
                    }
                }
            }

            $lines[] = $promo;
        }

        return $lines;
    }

    /**
     * Print receipt footer
     */
    private function printFooter(Printer $printer, array $receiptData, array $printerSettings): void
    {
        $fontSettings = $this->getFontSettings($printerSettings['template']);
        $column_width = ($printerSettings['template'] === 'epson') ? 40 : 48;
        $optnl = ($printerSettings['template'] === 'epson') ? 0 : ($printerSettings['more_new_line'] ?? 0);
        $more_new_line = str_repeat("\n", $optnl);
        $divider = str_repeat("-", $column_width) . "\n";

        $printer->initialize();
        $printer->setLineSpacing(20);
        $printer->setFont($fontSettings['footer']);
        $printer->setEmphasis(true);
        $printer->text($divider);

        $custom_lang = $printerSettings['custom_language'] ?? [];

        // Tax
        if (($receiptData['transaction']['tax'] ?? 0) != 0) {
            $printer->text($this->makeAlignText(
                $custom_lang['tax'] ?? 'Tax',
                $this->toIDR($receiptData['transaction']['tax']),
                $column_width
            ) . $more_new_line);
        }

        // Discount
        if (($receiptData['transaction']['discount'] ?? 0) != 0) {
            $printer->text($this->makeAlignText(
                $custom_lang['discount'] ?? 'Discount',
                $this->toIDR($receiptData['transaction']['discount']),
                $column_width
            ) . $more_new_line);
        }

        // Member discount
        if (($receiptData['transaction']['member_discount'] ?? 0) != 0) {
            $printer->text($this->makeAlignText(
                $custom_lang['member'] ?? 'Member Discount',
                $this->toIDR($receiptData['transaction']['member_discount']),
                $column_width
            ) . $more_new_line);
        }

        // Total
        $printer->text($this->makeAlignText(
            $custom_lang['total'] ?? 'Total',
            $this->toIDR($receiptData['transaction']['total_transaction']),
            $column_width
        ) . $more_new_line);

        // Paid amount
        $bayar = ($receiptData['transaction']['paid'] ?? 0) != 0
            ? $this->toIDR($receiptData['transaction']['paid'])
            : '-';
        $printer->text($this->makeAlignText(
            $custom_lang['paid'] ?? 'Paid',
            $bayar,
            $column_width
        ) . $more_new_line);

        // Return amount
        $text_kembalian = ($receiptData['transaction']['payment'] ?? '') != 'Kredit'
            ? $this->toIDR($receiptData['transaction']['paid_return'] ?? 0)
            : '-';
        $printer->text($this->makeAlignText(
            $custom_lang['return'] ?? 'Return',
            $text_kembalian,
            $column_width
        ) . $more_new_line);

        // Credit transaction details
        if (($receiptData['transaction']['payment'] ?? '') == 'Kredit') {
            $printer->text($this->makeAlignText(
                $custom_lang['due_date'] ?? 'Due Date',
                date('d/m/Y', strtotime($receiptData['transaction']['due_date'] ?? date('Y-m-d'))),
                $column_width
            ) . $more_new_line);

            $printer->text($this->makeAlignText(
                $custom_lang['saving'] ?? 'Deposit',
                $this->toIDR($receiptData['transaction']['deposit'] ?? 0),
                $column_width
            ) . $more_new_line);

            if (array_key_exists('loan', $receiptData['transaction']) && $receiptData['transaction']['loan'] !== null && $receiptData['transaction']['loan'] !== '') {
                $printer->text($this->makeAlignText(
                    $custom_lang['loan'] ?? 'Loan',
                    $this->toIDR($receiptData['transaction']['loan']),
                    $column_width
                ) . $more_new_line);
            }
        }

        $printedAt = $this->printedAt !== '' ? $this->printedAt : date('Y-m-d H:i:s');
        $printer->text($this->makeAlignText(
            $custom_lang['printed_at'] ?? 'Printed At',
            $printedAt,
            $column_width
        ) . $more_new_line);

        $printer->setEmphasis(false);
        $printer->feed(1);
    }

    /**
     * Print receipt sub footer
     */
    private function printSubFooter(Printer $printer, $printerSettings): void
    {
        $fontSettings = $this->getFontSettings($printerSettings['template']);

        $printer->initialize();
        $printer->feed(1);
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setFont($fontSettings['sub_footer']);
        $printer->setEmphasis(true);

        if (!empty($printerSettings['custom_print_footer'])) {
            $printer->text("Thank you for shopping at\n");
            foreach ($printerSettings['custom_print_footer'] as $footer_line) {
                $printer->text("{$footer_line}\n");
            }
        } else {
            $printer->text("Thank you for shopping at\n");
            $printer->text("Your Store Name\n");
            $printer->text("Items that have been purchased cannot be\n");
            $printer->text("returned. Please take your receipt.\n");
        }

        $printer->setEmphasis(false);
        $printer->feed(3);
    }
}
