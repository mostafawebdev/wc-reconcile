# wc-reconcile

Reconcile a WooCommerce order export against a payment gateway settlement file, and get back the short list of things that do not agree: the orders the gateway never paid, the payments that never became orders, the amounts that are off, the second charge for the same order.

No hosted demo: it is a CLI. Run it on two CSV files.

```
$ php bin/wc-reconcile --orders=examples/orders.csv --settlements=examples/settlements.csv
8 orders, 7 settlements, 5 matched, 2 ignored by status
3 difference(s):

MISSING SETTLEMENT (1)
  order 1043: 89.99 USD on 2026-12-02 for Layla M., status processing, no settlement

MISSING ORDER (1)
  settlement for order 1099 (72.75) has no order in the export

DUPLICATE SETTLEMENT (1)
  order 1048: a second settlement (2,234.00) for the same order
```

Exit code 1 means differences were found. That is the whole point: a nightly job can fail loudly, or open a ticket, instead of a person comparing two spreadsheets.

## What it reports

| Category | What it means |
| --- | --- |
| Missing settlement | The order is in a paid status and the gateway has no payment for it |
| Missing order | The gateway took money for an order the shop does not have |
| Amount mismatch | Both exist, the amounts differ by more than the tolerance |
| Currency mismatch | Order and settlement disagree about the currency |
| Duplicate settlement | A second payment recorded against the same order |
| Refund exceeds total | A refund larger than the order it belongs to |

Orders in `cancelled`, `failed`, `refunded` or `on-hold` are not expected to have a settlement, so they are counted as ignored rather than reported. `--paid-statuses` changes that list if your shop treats `on-hold` as paid.

## The parts worth reading

**Money is integer minor units, parsed from the string.** `(float) '1.005' * 100` is `100.49999999999999`, which rounds to `100` and loses a cent. The parser splits the decimal text instead, so rounding is exact, and the tests pin it.

**Every export names its columns differently.** `Order Number`, `Order ID`, `#`, `Order Total`, `Grand Total`, `amount`: each field lists the headers it accepts, case and punctuation insensitive, and the first match wins. No renaming before you can run it.

**"1.240,00" and "1,240.00" are the same number.** Whichever separator comes last is the decimal one, and a single separator is only a decimal point when the digits after it match the currency's precision. Currency symbols and parentheses for negatives are stripped.

**Header-only files are empty, not broken.** The column check reads the header row rather than the first data row, so a settlement file with no rows yet reports zero settlements instead of an error.

**Quoted commas and newlines.** An export with `"1,240.00"` or an address containing a line break is read correctly, because the CSV reader tracks quotes rather than splitting on commas.

## Usage

```bash
composer install
php bin/wc-reconcile --orders=orders.csv --settlements=settlements.csv
php bin/wc-reconcile --orders=o.csv --settlements=s.csv --tolerance=2
php bin/wc-reconcile --orders=o.csv --settlements=s.csv --format=json
composer test
```

| Option | Meaning |
| --- | --- |
| `--tolerance` | Allowed difference in cents, default 0 |
| `--paid-statuses` | Comma-separated statuses expected to have a settlement |
| `--format` | `text`, `json` or `markdown` |

## What it does not do

It does not call the WooCommerce or gateway APIs: it reads the two exports you give it. It does not handle partial refunds against a specific line item, multi-currency conversions, or fees deducted from the order total rather than the settlement. It matches on the order reference, so a gateway export that does not carry your order number cannot be reconciled by this tool.

## Licence

MIT, Mostafa Ahmed.
