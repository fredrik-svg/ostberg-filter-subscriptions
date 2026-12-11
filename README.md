# Östberg Filter Subscriptions

WordPress-plugin för filterprenumerationer i Östbergs norska B2C-butik (shop.ostberg.com/no).

- Bygger på **WooCommerce Subscriptions 9.0.1 eller senare**, som krävs. Rabatt och period sätts i WCS storewide-planer (WooCommerce > Inställningar > Prenumerationer).
- Betalning med **Kustom Checkout** (återkommande token).
- Utskick på **två fasta datum per år**. Förnyelseordern skapas och debiteras några dagar före varje utskicksdatum.
- M3-ordrar skapas av den befintliga pluginen **Genio M3 Order Sync**. Den här pluginen stoppar bara 0-ordrar (start utan första leverans) via filtret `genio_m3os_order_in_scope`.

Arkitektur och spec: se Claude-dokumentet "Prenumerationsplugin för Östberg NO – arkitektur och spec".

## Status

Version 0.7.1:

| Del | Status |
| --- | --- |
| Inställningar med datumväljare och förhandsvisning av nästa datum | Klar |
| "Köp en gång" eller "Prenumerera" slås på automatiskt för produkter i kategorin (WCS 9.0.1+, storewide-planer), och av utanför den | Klar |
| Fasta datum: nästa betalning sätts till orderdatum före nästa utskick | Klar, ej testad mot WooCommerce Subscriptions |
| Märkning av förnyelseordrar (`_ofs_subscription_id`, `_ofs_dispatch_date`) | Klar, ej testad |
| Stoppa 0-ordrar till M3 | Klar, ej testad |
| Tydlig betalningsinfo: "Betales i dag" och "Deretter trekkes" i kassan, förklaring på produktsidan, prenumerationsrad i Kustom, norska/svenska texter för WooCommerce Subscriptions | Klar, ej testad |
| Uppdateringar från GitHub-releaser | Klar |
| Svenska och norska översättningar (`languages/`, byggs med `python3 tools/translations.py`) | Klar |
| Valet "första leverans nu" eller "vänta till nästa utskick" på produktsidan (vänta = 0 kr och ingen frakt i första ordern, bara sparad betalning) | Klar, ej testad mot Kustom |
| Frakt för prenumerationer: filtrets egen fraktklass räknas av fraktpluginet (Genio Frakt), både i första ordern och i förnyelseordrarna | Beslutat, ingen egen inställning |
| Mina sidor: nästa utskick, sista ändringsdag, hoppa över nästa leverans och ångra | Klar, ej testad |
| REST-API för panelen (`ostberg-subs/v1`, se nedan) | Klar, ej testad |
| Webhooks till panelen | Nästa steg |

## Installation och uppdateringar

1. Ladda ner `ostberg-filter-subscriptions.zip` från senaste [release](../../releases) och installera under Tillägg > Lägg till > Ladda upp.
2. Nya versioner visas sedan som en vanlig uppdatering under Tillägg.

## REST-API för panelen

Namespace `ostberg-subs/v1`, bara server-till-server (panelens edge function). Nyckel i headern `X-OFS-Panel-Key` (visas under WooCommerce > Inställningar > Filterprenumerationer > Panel-API), eller Genio M3 Order Syncs nyckel i `X-M3OS-Panel-Key`.

| Metod | Sökväg | Vad |
| --- | --- | --- |
| GET | `/subscriptions?status=active&dispatch=2027-03-15&page=1&per_page=25` | Lista. Totalt antal i `X-WP-Total` och `X-WP-TotalPages`. |
| GET | `/subscriptions/{id}` | En prenumeration med startorder och förnyelseordrar. |
| POST | `/subscriptions/{id}/skip` | Hoppa över nästa leverans (fram till orderdatum). |
| POST | `/subscriptions/{id}/undo-skip` | Ångra överhoppning. |
| GET | `/dispatches` | De fyra nästa utskicken med antal prenumerationer, varor, summa och överhoppade. |
| GET | `/settings` | Kategori, utskicksdatum, ledtid, sista ändringsdag. |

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
