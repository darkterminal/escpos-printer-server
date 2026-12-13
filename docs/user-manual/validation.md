---
title: Validation
description: Strict payload validation and single timestamped responses per print job.
section: Reference
eyebrow: Reference
---

## Validation

Every message is validated before it reaches the printer engine.

- Required: `from`, `printer_name`, `printer_settings`.
- Required for `posclient` and `testprinter`: `receipt_data`.
- Required within `receipt_data`: `app_name`, `full_name`, `transaction`, `transaction.date_transaction`, `transaction.transaction`, `transaction.total_transaction`, `cart`.
- Optional numeric transaction fields are normalized when present: `tax`, `discount`, `member_discount`, `paid`, `paid_return`, `deposit` (and `total_transaction` is required).
- Optional cart numeric fields are normalized when present: `price`, `qty`, `sub_total`.
- Unknown keys are preserved so payload extensions remain compatible.
- Legacy payload aliases/shapes are normalized before validation (for example `uang_kembali` -> `paid_return`, `diskon` -> `discount`, `Non Tunai` -> `Kredit`). Use the canonical `receipt_data.*` shape for new integrations.

Invalid payloads produce a single timestamped error response:

```text
[2026/11/26 15:00:00][ERROR] Invalid payload: from must be a non-empty string
```

A valid job produces exactly one timestamped success response:

```text
[2026/11/26 15:00:00][SUCCESS] Receipt printed successfully
```

## Next steps

* 👉 [Overview](index.md)
* 👉 [Getting started](installation.md)
