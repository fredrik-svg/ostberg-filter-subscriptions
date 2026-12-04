# Östberg Filter Subscriptions

WordPress-plugin för filterprenumerationer i Östbergs norska B2C-butik (shop.ostberg.com/no).

- Bygger på **WooCommerce Subscriptions 9.0.1 eller senare**, som krävs. Rabatt och period sätts i WCS storewide-planer (WooCommerce > Inställningar > Prenumerationer).
- Betalning med **Kustom Checkout** (återkommande token).
- Utskick på **två fasta datum per år**. Förnyelseordern skapas och debiteras några dagar före varje utskicksdatum.
- M3-ordrar skapas av den befintliga pluginen **Genio M3 Order Sync**. Den här pluginen stoppar bara 0-ordrar (start utan första leverans) via filtret `genio_m3os_order_in_scope`.

Arkitektur och spec: se Claude-dokumentet "Prenumerationsplugin för Östberg NO – arkitektur och spec".

## Status

Version 0.3.0:

| Del | Status |
| --- | --- |
| Inställningar med datumväljare och förhandsvisning av nästa datum | Klar |
| "Köp en gång" eller "Prenumerera" slås på automatiskt för produkter i kategorin (WCS 9.0.1+, storewide-planer), och av utanför den | Klar |
| Fasta datum: nästa betalning sätts till orderdatum före nästa utskick | Klar, ej testad mot WooCommerce Subscriptions |
| Märkning av förnyelseordrar (`_ofs_subscription_id`, `_ofs_dispatch_date`) | Klar, ej testad |
| Stoppa 0-ordrar till M3 | Klar, ej testad |
| Uppdateringar från GitHub-releaser | Klar |
| Svenska och norska översättningar (`languages/`, byggs med `python3 tools/translations.py`) | Klar |
| Valet "första leverans nu", frakt i kassan | Nästa steg |
| Mina sidor (hoppa över utskick, cutoff) | Nästa steg |
| REST-API och webhooks för panelen | Nästa steg |

## Installation och uppdateringar

1. Ladda ner `ostberg-filter-subscriptions.zip` från senaste [release](../../releases) och installera under Tillägg > Lägg till > Ladda upp.
2. Lägg till en lästoken i `wp-config.php`, så att WordPress kan se nya versioner i det privata repot:

   ```php
   define( 'OFS_GITHUB_TOKEN', 'github_pat_...' );
   ```

   Skapa en *fine-grained token* på GitHub med bara **Contents: Read-only** för det här repot.
3. Nya versioner visas sedan som en vanlig uppdatering under Tillägg.

## Ny version

1. Höj `Version:` i `ostberg-filter-subscriptions.php` och `OFS_VERSION` i en pull request.
2. När den mergas till `main` bygger GitHub Action **Release** zip-filen (med `vendor/`) och skapar releasen `v<version>` automatiskt. Samma version släpps aldrig två gånger.
3. Det går också att starta den för hand under Actions > Release > Run workflow.

## Utveckling

```bash
composer install
vendor/bin/phpunit
```

Texterna är på engelska i koden och översätts med text domain `ostberg-filter-subscriptions`. Lägg nya översättningar i `tools/translations.py` och kör `python3 tools/translations.py`, som bygger `.pot`, `.po`, `.mo` och `.l10n.php` för `sv_SE` och `nb_NO`.
