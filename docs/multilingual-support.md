# WPML and Flutter language support

## Configuration

Install and register WPML Multilingual CMS, String Translation, and WPML's WooCommerce integration. Complete both setup wizards. Use English as the default and enable Arabic. Products must use **Translatable: only show translated items**. Publish Arabic product translations and translate categories, attributes, and navigation menus. Translate merchant copy in String Translation under **StoreFuse storefront**. Keep currency independent of language.

Local acceptance site: `https://storefuse.test`, WordPress root `D:\Websites\wordpress`, disposable database `storefuse_wpml_dev`. Credentials and license keys are not stored in this repository.

## API contract

`GET /status` exposes `catalog_multilingual` and `languages` with `provider`, `default`, `items`, `ready`, `reason`, `routes`, and `commerce_localized`. Each public language contains `code`, `locale`, `native_name`, and `direction`. Hidden languages are excluded, including for administrators.

Supported content GET endpoints accept `?lang=ar`: products, categories, search, attributes, tags, settings, homepage, navigation. Unknown codes use the default; arrays are rejected. Responses include `X-StoreFuse-Language`. Product details include published translation IDs and slugs. Links using another language's product slug resolve to the published translation; missing/draft targets do not fall back to the source product.

Caches are separated by resolved language and currency. Translation saves and generated translation-file updates invalidate content caches. Merchant translations are read-only views of source settings. Technical configuration and secrets are never registered as strings.

## Flutter

The app discovers languages before loading settings, offers a language picker when the API is ready, and saves the choice per store. English and Arabic interface resources include checkout/account/catalog controls and pluralized product counts. Arabic uses RTL layout; email inputs retain LTR direction.

Changing language refreshes catalog pages and translated configuration. Authentication and cart credentials remain intact. Responses from an earlier language selection cannot populate the current cache. Missing plugin language support keeps the existing single-language flow.

## Validation and remaining acceptance

Verified locally with WPML CMS 5.4.2, String Translation 5.4.0, WooCommerce multilingual 5.9.2, WordPress 7.1.3, WooCommerce 11.2.0, and PHP 8.5.12. The CLI integration test covers real English/Arabic products, categories, search, pagination, Unicode/shared slugs, missing/draft translations, invalid language input, scope restoration, merchant translation updates over verified HTTPS, and source-settings preservation.

Run `php scripts/integration-wpml.php D:\Websites\wordpress` only on the disposable site, while no administrator is editing StoreFuse settings. It creates/removes fixtures and temporarily changes merchant copy.

Flutter: 47 tests passed, including language persistence, request isolation, stale responses, and an Arabic RTL narrow-screen dialog at enlarged text size.

Still required before release: full emulator visual review; real translated variable-product cart/checkout/order/reorder acceptance; browser checkout language; removal of remaining English fallback/server messages; language-sensitive policy links and custom navigation; supported-version matrix. `commerce_localized` remains false: catalog support is not a claim of fully localized commerce. Multi-currency and Polylang translation are not covered by this implementation.
