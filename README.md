# WaldorfshopErweiterungen

## Climate contribution currencies (0.5.36)

The voluntary contribution is a fixed **0.50 in the current basket currency** for EUR, CHF and GBP. It is not a converted EUR amount. Labels, terms and confirmation messages format the amount in the active shop language. The shipping fee, exact 50-minor-unit total-change check, unchanged merchandise-value check and Klimaauftrag tagging support all three currencies. Other currencies remain ineligible. Existing basket consent is retained when switching between supported currencies.

Plenty's shipping hook accepts fees in the system currency. Before applying the fee, the currency service converts the fixed basket-currency amount back to the system currency; Plenty's later conversion therefore retains exactly 0.50 in the displayed order total. The script version is refreshed so existing browsers receive the currency-aware messages.

The active currency comes from Plenty's checkout session, as in IO's basket renderer; the raw basket model can retain the system currency during shipping calculation. The existing diagnostics flag also returns the latest bounded calculation result for the current session, without changing ordinary checkout responses.

Initial loading synchronizes the current basket and checkout through Ceres before enabling the checkbox. Currency/country repricing is completed before measuring the contribution delta. GET refreshes suppress their own synchronous basket event to prevent refresh loops.

Prepared for unlinked test set 449 on a separate branch. Preview validation must cover opt-in, opt-out, reload and currency changes before a live release. Historical EUR-only notes below describe earlier versions.

## Rename preparation (0.5.30)

Prepared from `WaldorfshopSeoTest` commit `0bd4bc42131a07fa7cc47195f273e2c9adb8a565`.
The plugin identity, PHP namespaces, template references, translations and asset paths use the new name.
The existing basket consent and bounded diagnostic session keys, public HTTP routes, contribution amount and order tag ID stay unchanged.
The setting `WaldorfshopErweiterungen.climate.enabled` belongs to the new plugin and must be explicitly configured in an unlinked test set.
Before any live approval, replace the old plugin in a full unlinked copy, reproduce its priority and both container links, run a full build, and test SEO, six-language checkout, contribution on/off, tagging and an already-open basket. Never activate both plugins together: both register order/shipping listeners and template overrides.
No live rollout or successful Plenty integration test of the renamed identity is implied. Historical notes below describe the predecessor.

Isolated test plugin containing a copy of the canonical/head template from
[waldorfweb/pp-waldorfshop-07](https://github.com/waldorfweb/pp-waldorfshop-07),
branch `mobileChanges`, commit `5dc0deda2a6911f465ded4d5eec2d1f1302bc99b`.
Original plugin metadata identifies Universnatur GmbH as author and AGPL-3.0 as license.

## Scope

Version 0.2.1 additionally aligns the German order-help canonical, hreflang and footer link with the existing sitemap URL (without trailing slash). Product Offer URLs use the current variant canonical. Category item links include the variant ID only when the existing settings request it or the result reports exactly one saleable variant and no child variants; choose-variant entry links stay available.

The product wrapper is copied from Ceres 5.0.84, commit `5d5783f608fe41a5eb6abb3718c642502699fccf` (PlentyONE GmbH, AGPL-3.0). Its only behavior change is the Offer URL. Dependency versions are pinned for this test.

Only an unfiltered category canonical query equal to `?page=1` is removed.
Page 2+, filters and explicitly forced canonical URLs retain their original handling.
The existing Waldorfshop7 theme, assets, settings and widgets remain in use.
The climate branch adds opt-in API routes and a checkout script; it adds no database migrations or global settings.

## Installation boundaries

- This is a separate plugin and repository, not an update to Waldorfshop7.
- For the climate branch, install and deploy only in the unlinked test set 428.
- Never change the repository connection for plugin 92.
- Never assign this plugin or test set to the live shop without separate approval.
- Start with priority 981, above the existing theme (980), below IO (999).
- Verify in preview: base category, page=1, page=2, filters, product, homepage.
- Verify exactly one canonical and unchanged layout/asset paths.
- Rollback: disable this test plugin and rebuild only the test set.

## Status

Prepared for preview validation. No live rollout or completed T08 audit is implied.
Scope is the theme-rendered category links, Offer URLs and German order-help URL. Variant-selection links are intentional exceptions. Dynamic components outside these templates need separate checks before a complete site-wide claim.

Version 0.2.2 also normalizes the exact Bestellhilfe alias in the copied TopBar language picker, retaining the existing query string. Regenerate ShopBuilder contents in test set 426 after deployment.


## Voluntary shipping contribution (0.5.3, climate branch)

Branch `feature/klimaversand-50-cent` is intended for unlinked plugin set **428**, copied from live set 427. Do not merge into main or link set 428 to the live shop during validation. `climate.enabled` defaults to false.

Enable only in the test set and apply the two default container links. The checkbox is initially unchecked and explicit acceptance is stored for the current basket only. The EUR 0.50 amount is fixed on the server. The contribution is added through Plenty's `AfterShippingCostCalculated::addAdditionalFee` and therefore is included in shipping costs, VAT and payment total; it does not add a product or increase `itemSum`. In the order/invoice it is included in the shipping-cost position, **not a separate contribution position**. A separate invoice line requires a further accounting integration. No DHL/GoGreen contract or label settings are changed by this plugin.

Scope: baskets in EUR with gross or net-price display, including VAT-free export destinations. CHF baskets remain ineligible. Changes trigger full checkout reload so payment components receive the updated total. Every toggle verifies an exact 50-cent change and unchanged merchandise value; otherwise it restores the old consent and recalculates. The fee is recalculated from base shipping costs, not accumulated from the old total.

### Required preview checks before release

- Initial checkout unchecked; total unchanged. Select once: gross total +0.50, merchandise value unchanged. Deselect: original total restored.
- Repeated toggles and reload: no duplicate fee. Quantity, address, shipping and payment changes retain a single fee.
- Merchandise just below/above every shipping threshold: contribution does not change shipping eligibility.
- Shipping discount/coupon, mixed VAT and VAT-free export: exact delta and VAT must be checked in the real backend. Any unsupported case must fail closed.
- Empty basket/new basket/new order: old consent does not carry over. Gross/net changes retain availability for EUR; CHF changes disable the option.
- Mobile and desktop: checkbox readable and reachable by keyboard; no order submission while updating.
- Sandbox order/payment and invoice: identical confirmed amount, contribution included in shipping position. This final check requires a sandbox payment method; no real purchase is authorized.

The development checks do not substitute for these preview and accounting checks. Rollback: disable climate.enabled in set 428 and rebuild that set, or restore plugin branch main in set 428.

Checkout contribution copy, accessibility labels, and status/recovery messages use the active shop language through Plenty translations. Version 0.5.2 includes German, English, French, Italian, Spanish and Dutch. Server failures show a translated recovery instruction instead of exposing German API errors.

Version 0.5.3 registers the translation section and includes server-rendered defaults for translation caches that return untranslated keys.


### 0.5.4
Updates the authoritative checkout and basket through Ceres AJAX response events after changing the voluntary contribution, avoiding a full page reload. The checkout notice is available in DE, EN, FR, IT, ES and NL, with German fallback. A scoped UI adapter corrects remaining checkout control translations without changing customer or product data.

### 0.5.7
Allows the voluntary EUR 0.50 contribution for net-price baskets, including Switzerland and other VAT-free export destinations. The exact 50-cent total-change and unchanged merchandise-value checks remain enforced. Verify country and language changes in unlinked test set 429 before any live rollout.

### Climate order tagging (0.5.25)
Tagging listens to the native OrderCreated event, using its persisted sales-order ID. No HTTP method/path or middleware object state is used. It requires enabled EUR contribution consent for the current basket and matching variation quantities in the created order. Shipping/payment positions are ignored. Other order types, mismatching baskets/items and already consumed consent are skipped. The existing Klimaauftrag tag (ID353) is added idempotently, preserving all other tags. A successful write records taggedOrderId on this basket consent; tag storage errors are logged without failing the created order.

Only test set429 is authorized. CI contracts are not proof of real event timing: verify a Vorkasse order with and without consent before any release. If basket items are cleared before OrderCreated is dispatched, the handler skips rather than tagging an unrelated order; this timing must be confirmed in the backend test.

## Aufräumen Schritt 1 (0.5.44)

- Entfernt: `SwissShippingService` und sein Test. Die Listener waren seit 0.5.43 abgeschaltet; die Schweiz nutzt die nativen Versandtabellen. Keine Laufzeitänderung.
- Konfigurationstext ohne veralteten Hinweis „Testset 428“.

## Preisautomatik: Mandantenprüfung (0.5.45)

- In Produktion scheiterte jede Variante mit „No query results for model Variation 43817“: `findOne()` hat die Mandanten-ID als Varianten-ID gesucht. Es wurde deshalb nie etwas zugewiesen.
- Die Prüfung liest jetzt alle Mandanten der Variante (`findByVariationId`) und sucht darin Waldorfshop.eu. Ohne Verknüpfung wird die Variante übersprungen, ohne zu schreiben.
- Nach der Bereitstellung im Log prüfen, dass `ExportPriceDefaults.variantFailed` verschwindet. Die Schreibregeln bleiben unverändert: nur `priceCalculationUUID`, nur wenn leer.
