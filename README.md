# UCP Nano (XNO) payment handler for Shopware

A small companion plugin for Shopware's [Agentic Commerce plugin](https://github.com/shopware/agentic-commerce)
(`shopware/agentic-commerce`). It registers the self-hosted UCP payment handler **`io.github.dhyabi2.nano`**:
an AI agent pays a checkout with **one confirmed Nano (XNO) send block** for the exact amount the shop quoted,
and passes only the block hash. The shop reads the block from **its own node** and credits it once.

* Handler specification: https://dhyabi2.github.io/ucp/nano-handler/README.md
* Handler schema: https://dhyabi2.github.io/ucp/nano-handler/schema.json
  (instrument: `instrument.json`, credential: `credential.json`)
* Reference processor: `ucp/nano-handler/verify.py` in https://github.com/dhyabi2/the-unowned-rail. The PHP
  verifier here is a port of it; the rules, their order, the reasons and the messages are the same.

No processor account, no API key, no card data, and no key or seed of anyone: the plugin reads public blocks only.

## What it adds

| Piece | What it does |
| :--- | :--- |
| `Ucp\NanoPaymentHandler` (tag `ucp_sdk.payment_handler`) | Listed in `/.well-known/ucp` `payment_handlers`. `describe()` returns the spec, schema and instrument URLs and the business config (`network: nano:mainnet`, `pay_to`, `min_confirmation`, `quote_ttl_seconds`). `prepareInstrument()` verifies the block against the shop's quote for the checkout and returns the "Nano (XNO)" payment method and `token` = block hash, or throws `Ucp\Sdk\Exception\ValidationException`. `supportsTokenization()` is `false`. |
| `Ucp\NanoQuoteAugmenter` (tag `ucp_sdk.checkout_response_augmenter`) | Issues the shop's quote for a checkout (`amount_raw`, unique among open quotes, `expires_at` = now + TTL) and publishes it on the checkout response under the key `io.github.dhyabi2.nano` (see "Limits"). |
| `Ucp\NanoProfileContributor` (tag `ucp_sdk.profile_contributor`) | Keeps the handler out of the profile until `pay_to` and the node URL are configured. |
| `Nano\NanoBlockVerifier` | Framework-free verification (no Shopware, no SDK), with an injectable `Nano\Rpc\NanoRpcClient` and `Nano\Store\CreditStore`. |
| `Shopware\DbalCreditStore` + migration | Table `dhyabi_nano_credit`, **primary key (unique) on `block_hash`**: a hash is credited once ever, even under concurrent requests and across restarts. |
| `Shopware\DbalQuoteStore` + migration | Table `dhyabi_nano_quote`: the shop's `checkout id -> quote`. |
| Payment method "Nano (XNO)" | Created on install (inactive) and activated on activate, fixed id `0f6f2b0ac7a54c3c9d6c1e5b8a4d2e71`, technical name `payment_dhyabi_nano_xno`. Deactivated on deactivate and uninstall, never deleted. |
| System config + `Shopware\PayToValidationSubscriber` | `pay_to` (checksum checked on save), node RPC URL, minimum confirmation, quote TTL. |

## The security rule

**Never trust `pay_to`, the amount, the node or the expiry from the request.** The only thing a platform or buyer
supplies is the block hash, and it is only a key to read the block from the shop's own node. `pay_to` comes from the
shop's configuration, the amount and expiry from the shop's own quote record, and the node URL is private
configuration that is never advertised. A credential that carries `pay_to`, `amount_raw` or a node URL has those
fields ignored (there is a test for exactly that).

## How a payment is checked

In this order; the first failing rule decides (as `verify.py`):

1. `handler_id` is `io.github.dhyabi2.nano`, `type` is `nano_block`, `credential.type` is `nano_send_block`,
   `block_hash` matches `^[0-9A-F]{64}$`. No I/O before this passes.
2. The block already credited to **this** checkout returns the earlier result (idempotent, no node call).
3. `blocks_info` (`json_block: "true"`, `source: "true"`) from the configured node: the block exists, `subtype` is
   `send`, `confirmed` is the string `"true"`.
4. `link_as_account` (or `link` decoded) is the configured `pay_to`.
5. `amount` (raw) equals the quote's `amount_raw` exactly, as integers (digit strings, no floats).
6. `local_timestamp` is not after `expires_at` + 60 s.
7. The block is not credited to any other checkout.
8. The credit is written before success is returned.

| Reason | UCP severity (spec) | Message |
| :--- | :--- | :--- |
| `bad_hash` | recoverable | Nano block hash is not 64 hex characters. |
| `unknown_handler` | recoverable | Nano instrument does not name an advertised handler. |
| `not_confirmed` (also: block not found) | recoverable | Nano block is not confirmed yet; retry. |
| `wrong_destination` (also: not a send) | requires_buyer_input | Nano block does not pay this business's account. |
| `wrong_amount` | requires_buyer_input | Nano block amount does not match the quote exactly. |
| `expired` | requires_buyer_input | Nano quote expired; request a new checkout total. |
| `replay` | unrecoverable | Nano block was already used for another checkout. |
| `node_unavailable` | recoverable | Payment could not be checked right now; retry. |

The exception message is the specification's text; the reason and severity are in
`ValidationException::getViolations()` as `reason:<reason>` and `severity:<severity>`.

## Install

Requires Shopware 6.5.8+ / 6.6 / 6.7, `shopware/agentic-commerce` ^1.5 and `ucp-php-sdk/core` 0.0.10 (the version
the Agentic Commerce plugin pins).

```sh
# in the Shopware project
composer require dhyabi2/shopware-ucp-nano   # or copy this directory to custom/plugins/DhyabiNanoUcp
bin/console plugin:refresh
bin/console plugin:install --activate DhyabiNanoUcp
bin/console cache:clear
```

Then assign the payment method "Nano (XNO)" to the sales channels that sell to agents.

## Configure

Settings > Extensions > "UCP Nano (XNO) payment handler":

| Field | Key | Notes |
| :--- | :--- | :--- |
| Receiving account | `DhyabiNanoUcp.config.payTo` | Your `nano_` address only. Saving an address with a wrong checksum is refused. |
| Node RPC URL | `DhyabiNanoUcp.config.nodeRpcUrl` | A node you trust, normally your own (`http://127.0.0.1:7076`). Read-only use (`blocks_info`). Never advertised. |
| Minimum confirmation | `DhyabiNanoUcp.config.minConfirmation` | Only `confirmed` exists. |
| Quote validity | `DhyabiNanoUcp.config.quoteTtlSeconds` | 60 to 86400, default 900. |

The configuration is shop-wide on purpose: the UCP profile is built without a sales channel, so a per-channel
`pay_to` would advertise one account and verify against another.

The default quote converter only quotes checkouts **whose currency is XNO** (create a currency with ISO code `XNO`
and its factor). For fiat checkouts, replace the `DhyabiNanoUcp\Ucp\XnoCurrencyConverter` service with an
`AmountToRawConverter` that uses a rate you trust; without a quote the handler refuses every Nano payment.

## The agent's flow

1. Create the checkout, then read it (create/update/get). For an XNO checkout the response carries
   `"io.github.dhyabi2.nano": {network, pay_to, min_confirmation, quote_ttl_seconds, quote_id, amount_raw, amount_xno, expires_at}`.
2. The buyer's wallet sends exactly `amount_raw` raw to `pay_to` in one send block.
3. Complete the checkout with
   `{"payment": {"instruments": [{"handler_id": "io.github.dhyabi2.nano", "type": "nano_block", "credential": {"type": "nano_send_block", "block_hash": "<64 upper-case hex>"}}]}}`.

The order is placed with the "Nano (XNO)" payment method. Its order transaction stays `open` (Shopware's
`DefaultPayment` handler, as for prepayment); the verified credit is in `dhyabi_nano_credit`
(`block_hash`, `checkout_id`, `result`). Marking the transaction `paid` is left to the shop's own process.

## Limits and differences from the reference processor

* **Checkout id.** `prepareInstrument()` receives no checkout id in SDK 0.0.10. The plugin reads it from the HTTP
  request: REST `/ucp/v1/checkout-sessions/{id}` and `.../{id}/complete`, and MCP `tools/call` of
  `update_checkout` / `complete_checkout` (`arguments.id`). Anything else (create, A2A) is refused with
  `no_checkout`; it never guesses.
* **Where the quote is shown.** The spec puts the quote in the handler's `response_config`. SDK 0.0.10 builds the
  response `ucp.payment_handlers` from the negotiated profile entries, with no per-checkout hook, so the quote is
  published as an extra checkout property named after the handler. A platform that follows the spec literally will
  not find it there.
* **Severity.** Shopware's plugin answers every `ValidationException` from a handler as a *recoverable*
  `payment_failed`. The spec's `requires_buyer_input` / `unrecoverable` severities are kept in the violations but
  do not reach the agent as the message severity.
* **Handler id.** The SDK registry and Shopware's gate match the instrument's `handler_id` against the handler's
  `id()`, so the advertised entry id is `io.github.dhyabi2.nano` (the spec's example uses `nano_mainnet_1`).
* **Profile field names.** SDK 0.0.10 serializes the descriptor as `config_schema` / `instrument_schemas`, not
  `schema` / `available_instruments`. The URLs are on `dhyabi2.github.io`, so they are authority-bound either way.
* **Missing quote** is a refusal (`no_quote`), where `verify.py` treats "no quote" as the caller's bug.
* **Quote uniqueness** is checked when a quote is issued, as `make_quote` does; two checkouts quoted at the very
  same moment for the same total could still get the same amount (no database constraint on open amounts).
* A quote whose total is unchanged and that has not expired is reused; an expired one is renewed with a new
  `expires_at` on the next read of the checkout.
* The HTTP client does not follow redirects (the node URL is the shop's own).
* Uninstall keeps both tables even without "keep user data": dropping the credit table would let a credited block
  pay again.

## Tested

What ran, on macOS with PHP 8.5.2, PHPUnit 10.5.67 and `ucp-php-sdk/core` 0.0.10, **without Shopware**:

```sh
php -r "copy('https://getcomposer.org/installer','composer-setup.php');" && php composer-setup.php && rm composer-setup.php
COMPOSER=composer.unit.json php composer.phar install     # ucp-php-sdk/core 0.0.10 + phpunit only
php .unit/vendor/bin/phpunit
# OK (65 tests, 348 assertions)
```

* `NanoBlockVerifierTest`: the cases of the-unowned-rail's `test_nano_handler.py` (T03-T10, Quotes) against the
  **same recorded node answers** (`tests/fixtures/`, copied unchanged): confirmed send succeeds; idempotent second
  call (one node call); reuse on another checkout refused, also by a fresh verifier on the same store; one raw more
  or less refused; 1 XNO + 1 raw; unconfirmed; node "Block not found"; receive block; send to another account; bad
  hash / unknown handler with no node call; 61 s late refused, 59 s accepted; node error and non-JSON answers record
  nothing. Plus: non-send subtypes whose link is our own account, `link` fallback, bad `link_as_account` checksum,
  `confirmed` as a JSON boolean, a lost insert race.
* `HttpNanoRpcClientTest`: real HTTP round trips to a fake node run by PHP's built-in server on **127.0.0.1**
  (JSON answer, non-JSON answer, HTTP 500, closed port, non-http scheme). No outside network.
* `NanoPaymentHandlerTest`: the SDK contract; `describe()` output (no node URL in it); success returns the payment
  method id and the block hash; and refusals with `ValidationException` for unconfirmed, receive block, wrong
  destination, wrong amount, expired, reused hash, node not found, node down, bad hash, foreign handler/type,
  unknown checkout, missing quote, unconfigured shop; request-supplied `pay_to` / `amount_raw` / node URL ignored.
* `QuoteAndProfileTest`: quote issued for XNO checkouts only, reused, replaced on a changed total or expiry,
  unique amounts for equal totals; quote -> handler end to end; profile contributor; authority binding of every
  advertised URL; exact XNO-to-raw conversion.
* `Blake2bTest` / `NanoAccountTest`: the pure-PHP BLAKE2b matches libsodium for 16-64 byte digests and the
  RFC 7693 vector; the Nano genesis account round-trips; a one-character checksum change is refused.
* Six hand-made mutants of `NanoBlockVerifier` (grace period, confirmed check, destination, amount, subtype, early
  replay check) were run against the suite; all but the early replay check are caught. That one is equivalent:
  the store's unique key returns `replay` anyway.

**Not run:** nothing that needs Shopware. The plugin class, migration, DBAL stores, system-config provider,
request-based checkout id resolver, pay_to save validation and `services.xml` were not installed in a shop, and no
agent checkout was completed end to end. Their Shopware API calls were checked by reading Shopware's source at
`v6.5.8.0`, `v6.6.10.0` and `v6.7.0.0` (class names and signatures), not by running them. No real Nano node or
mainnet block was used.

## License

MIT. `tests/fixtures/` are copied from https://github.com/dhyabi2/the-unowned-rail (MIT).
