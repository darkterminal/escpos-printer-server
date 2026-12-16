---
title: WebSocket protocol
description: Single JSON object print job contract, printer settings, receipt data, and client examples.
section: Guide
eyebrow: API
---

## Protocol

The WebSocket server expects a **single JSON object** as the print job request.

## Top-level fields

| Key                | Type     | Required | Description |
| ------------------ | -------- | -------- | ----------- |
| `from`             | `string` | Yes      | Source id: `posclient`, `testprinter`, `checkprinter`, `pullcashdrawer`. |
| `printer_name`     | `string` | Yes      | The system-recognized printer name. |
| `printer_settings` | `object` | Yes      | Printer configuration and behavior options. |
| `receipt_data`     | `object` | Conditional | Required for `posclient` and `testprinter`; optional for others. |

## printer_settings

| Key                       | Type            | Required | Description |
| ------------------------- | --------------- | -------- | ----------- |
| `interface`               | `string`        | Yes      | One of: `cups`, `ethernet`, `linux-usb`, `smb`, `windows-usb`, `windows-lpt`. |
| `printer_host`            | `string`        | No       | Hostname or IP of the printer. |
| `printer_port`            | `integer`       | No       | TCP port of the printer. Default `9100`. |
| `template`                | `string`        | Yes      | Printer profile (`epson` or `custom`) for font/column width. |
| `layout`                  | `string`        | No       | Receipt layout. `receipt` (default) or `delivery_order`. Aliases: `surat_perintah_kirim`, `spk`, `delivery-order`. |
| `pull_cash_drawer`        | `boolean`       | No       | When `true`, sends a pulse to open the cash drawer after printing. Default `false`. |
| `line_feed_each_in_items` | `integer`       | No       | Empty lines after each cart item. Default `1`. |
| `more_new_line`           | `integer`       | No       | Extra empty lines between sections. Default `0`. |
| `custom_print_header`     | `array[string]` | No       | Custom header lines. |
| `custom_print_footer`     | `array[string]` | No       | Custom footer lines. |
| `custom_language`         | `object`        | No       | Overrides receipt field labels. |

## receipt_data

| Key             | Type            | Required | Description |
| --------------- | --------------- | -------- | ----------- |
| `app_name`      | `string`        | Yes      | Store or POS system name in the header. |
| `store_address` | `string`        | No       | Physical store address. |
| `full_name`     | `string`        | Yes      | Cashier/operator name. |
| `transaction`   | `object`        | Yes      | Transaction-level information. |
| `cart`          | `array[object]` | Yes      | List of purchased items. |
| `promo`         | `array[string]` | No       | Promotional text near the footer. |

## transaction

| Key                 | Type                  | Required | Description |
| ------------------- | --------------------- | -------- | ----------- |
| `date_transaction`  | `string (YYYY-MM-DD)` | Yes      | Transaction date. |
| `time_transaction`  | `string`              | No       | Transaction time (`HH:mm` / `HH:mm:ss`). When provided, the receipt detail time uses this value instead of print time. |
| `transaction`       | `string`              | Yes      | Transaction number / invoice code. |
| `total_transaction` | `number`              | Yes      | Grand total. |
| `customer_name`     | `string`              | No       | Customer name. Defaults to `Walk-in Customer` when printed. |
| `tax`               | `number`              | No       | Tax amount. Printed when not zero. |
| `discount`          | `number`              | No       | General discount amount. Printed when not zero. |
| `member_discount`   | `number`              | No       | Member discount amount. Printed when not zero. |
| `paid`              | `number`              | No       | Amount paid by customer. |
| `paid_return`       | `number`              | No       | Change/return amount (kembalian). Printed when payment is not credit. |
| `payment`           | `string`              | No       | Payment type (for example `Cash`, `Credit`). |
| `spk_number`        | `string`              | No       | Delivery order number. Printed when `layout` is `delivery_order`. |
| `spk_sender`        | `string`              | No       | Delivery sender name. Printed when `layout` is `delivery_order`. |
| `spk_date`          | `string`              | No       | Delivery order date. Printed when `layout` is `delivery_order`. |
| `spk_time`          | `string`              | No       | Delivery order time. Printed with `spk_date` when `layout` is `delivery_order`. |
| `deposit`           | `number`              | No       | Deposit amount for credit transactions. |
| `due_date`          | `string (YYYY-MM-DD)` | No       | Due date for credit transactions. |
| `loan`              | `number`              | No       | Loan/remaining amount for credit transactions. Printed only when provided. |

> The server does not calculate totals, subtotals, change, or loan values. Send the final values you want printed.

## cart item

| Key           | Type             | Required | Description |
| ------------- | ---------------- | -------- | ----------- |
| `item_name`   | `string`         | Yes      | Product name. |
| `price`       | `number`         | Yes      | Unit price. |
| `qty`         | `number\|string` | Yes      | Quantity. Accepts a number or a human-readable string (for example `"2 pcs"`, `"100 Sak"`). Numeric values are normalized to numbers. |
| `sub_total`   | `number`         | No       | Line total as sent by client. Printed when provided (server does not calculate it). |
| `qty_display` | `string`         | No       | Optional display label for quantity. When set, it is used for printed quantity text. |

Example with human-readable quantity:

```json
{
  "item_name": "PATI SG",
  "price": 254500,
  "qty": "100 Sak",
  "sub_total": 25450000
}
```

## custom_language

`printer_settings.custom_language` can override receipt labels. Common keys:

| Key                  | Default / meaning |
| -------------------- | ----------------- |
| `operator`           | Cashier/operator label |
| `time`               | Transaction time label |
| `printed_at`         | Print time label (footer) |
| `transaction_number` | Transaction number label |
| `customer_name`      | Customer label |
| `tax`                | Tax label |
| `discount`           | General discount label |
| `member`             | Member discount label |
| `total`              | Total label |
| `paid`               | Paid label |
| `return`             | Change/return (kembalian) label |
| `due_date`           | Due date label |
| `saving`             | Deposit/saving label |
| `loan`               | Loan label |
| `spk_number`         | Delivery order number label (`delivery_order` layout) |
| `spk_sender`         | Delivery sender label (`delivery_order` layout) |
| `spk_date`           | Delivery order date label (`delivery_order` layout) |

## Delivery order layout

Set `printer_settings.layout` to `delivery_order` (or alias `surat_perintah_kirim`) to print SPK fields after the operator name.

```json
{
  "printer_settings": {
    "interface": "windows-usb",
    "template": "epson",
    "layout": "delivery_order"
  },
  "receipt_data": {
    "full_name": "Zahwan Umam Latif",
    "transaction": {
      "date_transaction": "2026-12-10",
      "transaction": "SPKG1-000000142",
      "customer_name": "PAK YOYOK",
      "spk_number": "SPKG1-000000142",
      "spk_sender": "FERDO",
      "spk_date": "2026-12-10"
    }
  }
}
```

## Examples

### Print receipt (`posclient`)

```json
{
    "from": "posclient",
    "printer_name": "IW-8001",
    "printer_settings": {
        "interface": "ethernet",
        "printer_host": "192.168.1.150",
        "printer_port": 9100,
        "template": "epson",
        "pull_cash_drawer": false
    },
    "receipt_data": {
        "app_name": "Coffee POS",
        "store_address": "Jl. Industrial No. 1",
        "full_name": "Operator Name",
        "transaction": {
            "date_transaction": "2026-11-26",
            "transaction": "INV-00123",
            "tax": 0,
            "total_transaction": 15000,
            "paid": 20000,
            "payment": "Cash"
        },
        "cart": [
            {
                "item_name": "Espresso",
                "price": 5000,
                "qty": 2,
                "sub_total": 10000
            }
        ]
    }
}
```

### Print receipt with discount, change, and promo

```json
{
    "from": "posclient",
    "printer_name": "IW-8001",
    "printer_settings": {
        "interface": "ethernet",
        "printer_host": "192.168.1.150",
        "printer_port": 9100,
        "template": "epson",
        "custom_language": {
            "discount": "Diskon",
            "member": "Diskon Member",
            "paid": "Tunai",
            "return": "Kembalian"
        }
    },
    "receipt_data": {
        "app_name": "Coffee POS",
        "store_address": "Jl. Industrial No. 1",
        "full_name": "Operator Name",
        "transaction": {
            "date_transaction": "2026-11-26",
            "transaction": "INV-00124",
            "customer_name": "Walk-in Customer",
            "tax": 1000,
            "discount": 2000,
            "member_discount": 0,
            "total_transaction": 14000,
            "paid": 20000,
            "paid_return": 6000,
            "payment": "Cash"
        },
        "cart": [
            {
                "item_name": "Espresso",
                "price": 5000,
                "qty": 2,
                "sub_total": 10000
            },
            {
                "item_name": "Mineral Water",
                "price": 5000,
                "qty": 1,
                "sub_total": 5000
            }
        ],
        "promo": [
            "Buy 2 get 1 free for selected items",
            "Member discount 10% for local coffee"
        ]
    }
}
```

### Check printer (`checkprinter`)

```json
{
    "from": "checkprinter",
    "printer_name": "IW-8001",
    "printer_settings": {
        "interface": "ethernet",
        "printer_host": "192.168.1.150",
        "printer_port": 9100,
        "template": "epson"
    }
}
```

### Pull cash drawer (`pullcashdrawer`)

```json
{
    "from": "pullcashdrawer",
    "printer_name": "IW-8001",
    "printer_settings": {
        "interface": "ethernet",
        "printer_host": "192.168.1.150",
        "printer_port": 9100,
        "template": "epson",
        "pull_cash_drawer": true
    }
}
```

## Legacy payload compatibility

For backward compatibility, the server also normalizes legacy payload shapes before validation (for example top-level `trx`/`belanja`/`nama_lengkap`/`alamat_gudang` and legacy keys like `uang_kembali`, `diskon`, `jenis_pembayaran: "Non Tunai"`). New integrations should use the canonical `receipt_data.*` shape documented above.

## Next steps

* 👉 [Validation](validation.md)
