# CHF/GBP calculation defaults

This opt-in extension assigns the existing native calculation
`c998fb22-ae71-595d-92b6-07be411d40b7` to Waldorfshop.eu variants that have
no calculation. UI creation and imports use the same catalogue scan.

- Schedule: every 15 minutes; native calculation and search indexing add their own delay.
- `exportPrices.enabled`: false by default.
- `exportPrices.dryRun`: true by default; logs counts without writing.
- The only written field is `priceCalculationUUID`.
- Existing UUIDs, legacy calculations and inherited main-variant calculations are preserved.
- An authoritative client link and a positive EUR source price (sales price 1) are required.
- Missing/zero EUR prices are skipped. Missing UVPs remain native calculation errors; no UVP is invented.
- Search results are collected before writes and each variant is reread before assignment.
- An ambiguous shop name or an unexpectedly large backlog stops the run and logs an error.

The native calculations supply CHF price 30 / UVP 31 and GBP price 32 / UVP 33.
Their intended export result is the German gross EUR amount as the numeric CHF/GBP net amount.
Native calculations remain responsible for VAT and subsequent source-price changes.

## Validation

`php tests/export-price-defaults.php` runs contract tests with repository doubles.
These cover default-off behavior, dry run, both creation paths, repeated runs,
existing/inherited/legacy calculations, invalid/missing prices, client removal,
duplicate search hits, and ambiguous clients.

These tests do not establish that a real scheduled Plenty cron has executed.
Before enabling writes, deploy to the intended set with dry run enabled, verify
the native scheduler/log output, and test fresh UI/imported variants with source prices.
Catalogue changes are shared across plugin sets.
