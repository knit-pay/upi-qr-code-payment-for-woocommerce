# Automated tests

PHPUnit suite that runs against a **real WordPress + WooCommerce** install, because the
plugin is a `WC_Payment_Gateway` subclass and most of its behaviour only exists inside
WooCommerce.

## Run

```
tests\run-tests.bat
```

Options are passed through to PHPUnit, e.g. `tests\run-tests.bat --filter Capture --testdox`.

The runner finds a PHP binary automatically (Local's newest 8.x), enables `mbstring` and
`mysqli`, and raises `memory_limit` to 1G — WordPress plus WooCommerce does not fit in the
CLI default 128 MB.

## What it points at

| Variable | Default | Meaning |
|---|---|---|
| `UPIWC_TEST_SITE` | `C:/Users/Gautam/Local Sites/wordpress-dev/app/public` | WordPress root to test against |
| `UPIWC_TEST_DB_PORT` | read from Local's `sites.json` | MySQL port for that site |
| `UPIWC_ALLOW_NON_LOCAL` | unset | Required (`1`) to run against a path that is not a Local site |

The tests **create and delete real orders and products** on that site. They refuse to run
against anything that does not look like a Local site for that reason. Point them at a
development site, never production.

## Coverage

- `ValidateFieldsTest` — checkout validation: handle shape, leading `@`, the XSS payload,
  required fields, address formats in both modes.
- `ProcessPaymentTest` — what is stored at placement: `_transaction_upi_id`,
  `_upiwc_order_paid`, status, order note, markup stripping.
- `CapturePaymentTest` — every rejection path (length, duplicate reference, wrong gateway,
  missing/invalid screenshot, bad key, bad nonce) asserting the order is left untouched,
  plus one success path run in a subprocess because `capture_payment()` ends in `exit`.

## Notes

- `capture_payment()` calls `wp_die()` and `exit`; the bootstrap converts `wp_die` into an
  exception (`UPIWC_Test_Die`). Anything that could reach the success `exit` runs in
  `tests/scripts/capture.php` (modes `success` and `bad-screenshot`) and the parent test
  inspects the order afterwards — so a regression fails a test instead of killing the run.
- `is_uploaded_file()` is false outside a real HTTP upload, so a *successful* screenshot
  store cannot be unit tested; the suite covers the rejection path instead.
- `phpunit.phar` is not committed. Download it once with the curl command printed by the
  runner.
