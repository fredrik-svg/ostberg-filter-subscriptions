#!/usr/bin/env python3
"""Build languages/*.pot, *.po, *.mo and *.l10n.php from the source strings.

Usage: python3 tools/translations.py
Add new translations to the dictionaries below. Untranslated strings fall
back to English in WordPress.
"""
import glob, os, re, struct

DOMAIN = 'ostberg-filter-subscriptions'
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PAT = re.compile(r"(?:__|esc_html__|esc_html_e|esc_attr__|_e)\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'" + DOMAIN + "'")

SV = {
 'Send the first filter now. You pay for it today. Next charge %1$s, for the delivery on %2$s.': 'Skicka första filtret nu. Du betalar för det i dag. Nästa dragning %1$s, för leveransen %2$s.',
 'Wait for the dispatch on %1$s. Nothing is charged today; the first charge is on %2$s.': 'Vänta till utskicket %1$s. Inget dras i dag, första dragningen är %2$s.',
 'How the subscription works: you get new filters twice a year, on %s. The subscription price is charged automatically to your card a few days before each dispatch, never before. You can skip a delivery under My account.': 'Så fungerar prenumerationen: du får nya filter två gånger per år, %s. Prenumerationspriset dras automatiskt från ditt kort några dagar före varje utskick, aldrig tidigare. Du kan hoppa över en leverans under Mitt konto.',
 'F j': 'j F',
 '%1$s and %2$s': '%1$s och %2$s',
 'Paid today': 'Betalas i dag',
 'Then charged': 'Dras sedan',
 '%1$s on %2$s, for the delivery on %3$s. After that the same amount before each delivery on %4$s.': '%1$s den %2$s, för leveransen %3$s. Därefter samma belopp före varje leverans %4$s.',
 'subscription, first delivery %1$s, charged %2$s': 'prenumeration, första leverans %1$s, dras %2$s',
 'subscription, next charge %s': 'prenumeration, nästa dragning %s',
 'Panel API': 'Panel-API',
 'The panel reads and changes subscriptions at %1$s with this key in the header %2$s. The panel key of Genio M3 Order Sync (X-M3OS-Panel-Key) also works.': 'Panelen läser och ändrar prenumerationer på %1$s med den här nyckeln i headern %2$s. Panelnyckeln från Genio M3 Order Sync (X-M3OS-Panel-Key) fungerar också.',
 'API key': 'API-nyckel',
 'To get a new key, empty the database option ofs_panel_api_key; a new one is created on the next admin page.': 'För att få en ny nyckel, töm databasinställningen ofs_panel_api_key. En ny skapas när nästa adminsida laddas.',
 'Skipped the delivery on %1$s from the panel. Next dispatch %2$s.': 'Leveransen %1$s hoppades över från panelen. Nästa utskick %2$s.',
 'Undid the skip from the panel. Next dispatch %s.': 'Överhoppningen ångrades från panelen. Nästa utskick %s.',
 'Filter deliveries': 'Filterleveranser',
 'Next dispatch': 'Nästa utskick',
 'Skipped': 'Överhoppad',
 'Last day for changes': 'Sista dag för ändringar',
 'Skip this delivery and get the next one on %s instead.': 'Hoppa över den här leveransen och få nästa %s i stället.',
 'Skip next delivery': 'Hoppa över nästa leverans',
 'Undo skip': 'Ångra överhoppning',
 'The subscription could not be changed.': 'Prenumerationen kunde inte ändras.',
 'Customer skipped the delivery on %1$s. Next dispatch %2$s.': 'Kunden hoppade över leveransen %1$s. Nästa utskick %2$s.',
 'The delivery is skipped. Your next delivery is on %s.': 'Leveransen är överhoppad. Din nästa leverans är %s.',
 'Customer undid the skip. Next dispatch %s.': 'Kunden ångrade överhoppningen. Nästa utskick %s.',
 'The skip is undone. Your next delivery is on %s.': 'Överhoppningen är ångrad. Din nästa leverans är %s.',
 'The last day for changes has passed.': 'Sista dagen för ändringar har passerat.',
 'First delivery': 'Första leverans',
 '%s, charged then': '%s, debiteras då',
 'A subscription that waits for the next dispatch cannot be ordered together with products that are sent now. Choose "Send the first filter now" on the subscription, or place two orders.': 'En prenumeration som väntar till nästa utskick kan inte beställas tillsammans med varor som skickas nu. Välj "Skicka första filtret nu" på prenumerationen, eller lägg två ordrar.',
 'Filter subscription: sign-up without first delivery, not sent to M3.': 'Filterprenumeration: start utan första leverans, skickas inte till M3.',
 'Östberg Filter Subscriptions needs WooCommerce Subscriptions %s or later to offer subscriptions on products in the subscription category. Please update WooCommerce Subscriptions.': 'Östberg Filter Subscriptions kräver WooCommerce Subscriptions %s eller senare för att erbjuda prenumeration på produkterna i prenumerationskategorin. Uppdatera WooCommerce Subscriptions.',
 'Filter subscriptions': 'Filterprenumerationer',
 'The two dispatch dates are the same. Subscriptions will then be delivered once a year.': 'De två utskicksdatumen är samma. Prenumerationerna levereras då en gång per år.',
 'The change cutoff cannot be shorter than the order lead time. The cutoff was set to the lead time.': 'Sista ändringsdag kan inte vara kortare än ledtiden för ordern. Den har satts till ledtiden.',
 '— Select —': '— Välj —',
 'Which products': 'Vilka produkter',
 'Products in the chosen category (and its subcategories) automatically get the choice "Buy once" or "Subscribe" on the product page, using the storewide subscription plans under WooCommerce > Settings > Subscriptions. Nothing needs to be set on each product.': 'Produkter i vald kategori (och dess underkategorier) får automatiskt valet "Köp en gång" eller "Prenumerera" på produktsidan, med de butiksövergripande prenumerationsplanerna under WooCommerce > Inställningar > Prenumerationer. Inget behöver ställas in på varje produkt.',
 'Subscription category': 'Prenumerationskategori',
 'Only this category': 'Bara denna kategori',
 'Turn subscriptions off on all products outside the category, even if they were set up by hand.': 'Stäng av prenumeration på alla produkter utanför kategorin, även de som ställts in för hand.',
 'Dispatch dates': 'Utskicksdatum',
 'Subscriptions are delivered on two fixed dates every year. The renewal order is created and charged a few days before each dispatch date, so M3 and the warehouse have time.': 'Prenumerationer levereras på två fasta datum varje år. Förnyelseordern skapas och debiteras några dagar före varje utskicksdatum, så att M3 och lagret hinner.',
 'First dispatch date': 'Första utskicksdatum',
 'Second dispatch date': 'Andra utskicksdatum',
 'Order lead time': 'Ledtid för order',
 'days before the dispatch date the renewal order is created and charged.': 'dagar före utskicksdatumet skapas och debiteras förnyelseordern.',
 'Change cutoff': 'Sista ändringsdag',
 'days before the dispatch date customers can no longer change or skip the delivery.': 'dagar före utskicksdatumet kan kunden inte längre ändra eller hoppa över leveransen.',
 'Minimum gap after first delivery': 'Minsta glapp efter första leverans',
 'days. If the customer gets a delivery at checkout, the next fixed date is skipped when it is closer than this.': 'dagar. Får kunden en leverans vid köpet hoppas nästa fasta datum över om det ligger närmare än så.',
 'Next dates': 'Kommande datum',
 'Same date every year.': 'Samma datum varje år.',
 'An invalid dispatch date was ignored.': 'Ett ogiltigt utskicksdatum ignorerades.',
 'Save valid dates to see the schedule.': 'Spara giltiga datum för att se schemat.',
 'Dispatch': 'Utskick',
 'Changes lock': 'Ändringar låses',
 'Order created and charged': 'Order skapas och debiteras',
 'Based on the saved settings and the shop time zone. A new subscription bought today gets the first row.': 'Utifrån sparade inställningar och butikens tidszon. En prenumeration som köps i dag får första raden.',
 'Filter subscription: next dispatch set to %s.': 'Filterprenumeration: nästa utskick satt till %s.',
 'Östberg Filter Subscriptions requires: %s.': 'Östberg Filter Subscriptions kräver: %s.',
}

NB = {
 'Send the first filter now. You pay for it today. Next charge %1$s, for the delivery on %2$s.': 'Send det første filteret nå. Du betaler for det i dag. Neste trekk %1$s, for leveransen %2$s.',
 'Wait for the dispatch on %1$s. Nothing is charged today; the first charge is on %2$s.': 'Vent til utsendelsen %1$s. Ingenting trekkes i dag, første trekk er %2$s.',
 'How the subscription works: you get new filters twice a year, on %s. The subscription price is charged automatically to your card a few days before each dispatch, never before. You can skip a delivery under My account.': 'Slik fungerer abonnementet: du får nye filtre to ganger i året, %s. Abonnementsprisen trekkes automatisk fra kortet ditt noen dager før hver utsendelse, aldri tidligere. Du kan hoppe over en levering under Min konto.',
 'F j': 'j. F',
 '%1$s and %2$s': '%1$s og %2$s',
 'Paid today': 'Betales i dag',
 'Then charged': 'Deretter trekkes',
 '%1$s on %2$s, for the delivery on %3$s. After that the same amount before each delivery on %4$s.': '%1$s den %2$s, for leveransen %3$s. Deretter samme beløp før hver levering %4$s.',
 'subscription, first delivery %1$s, charged %2$s': 'abonnement, første levering %1$s, trekkes %2$s',
 'subscription, next charge %s': 'abonnement, neste trekk %s',
 'Panel API': 'Panel-API',
 'The panel reads and changes subscriptions at %1$s with this key in the header %2$s. The panel key of Genio M3 Order Sync (X-M3OS-Panel-Key) also works.': 'Panelet leser og endrer abonnementer på %1$s med denne nøkkelen i headeren %2$s. Panelnøkkelen fra Genio M3 Order Sync (X-M3OS-Panel-Key) fungerer også.',
 'API key': 'API-nøkkel',
 'To get a new key, empty the database option ofs_panel_api_key; a new one is created on the next admin page.': 'For å få en ny nøkkel, tøm databaseinnstillingen ofs_panel_api_key. En ny lages når neste adminside lastes.',
 'Skipped the delivery on %1$s from the panel. Next dispatch %2$s.': 'Leveransen %1$s ble hoppet over fra panelet. Neste utsendelse %2$s.',
 'Undid the skip from the panel. Next dispatch %s.': 'Endringen ble angret fra panelet. Neste utsendelse %s.',
 'Filter deliveries': 'Filterleveranser',
 'Next dispatch': 'Neste utsendelse',
 'Skipped': 'Hoppet over',
 'Last day for changes': 'Siste dag for endringer',
 'Skip this delivery and get the next one on %s instead.': 'Hopp over denne leveransen og få den neste %s i stedet.',
 'Skip next delivery': 'Hopp over neste levering',
 'Undo skip': 'Angre',
 'The subscription could not be changed.': 'Abonnementet kunne ikke endres.',
 'Customer skipped the delivery on %1$s. Next dispatch %2$s.': 'Kunden hoppet over leveransen %1$s. Neste utsendelse %2$s.',
 'The delivery is skipped. Your next delivery is on %s.': 'Leveransen er hoppet over. Din neste levering er %s.',
 'Customer undid the skip. Next dispatch %s.': 'Kunden angret. Neste utsendelse %s.',
 'The skip is undone. Your next delivery is on %s.': 'Endringen er angret. Din neste levering er %s.',
 'The last day for changes has passed.': 'Siste dag for endringer har passert.',
 'First delivery': 'Første levering',
 '%s, charged then': '%s, belastes da',
 'A subscription that waits for the next dispatch cannot be ordered together with products that are sent now. Choose "Send the first filter now" on the subscription, or place two orders.': 'Et abonnement som venter til neste utsendelse kan ikke bestilles sammen med varer som sendes nå. Velg «Send det første filteret nå» på abonnementet, eller legg inn to bestillinger.',
 'Filter subscription: sign-up without first delivery, not sent to M3.': 'Filterabonnement: oppstart uten første levering, sendes ikke til M3.',
 'Östberg Filter Subscriptions needs WooCommerce Subscriptions %s or later to offer subscriptions on products in the subscription category. Please update WooCommerce Subscriptions.': 'Östberg Filter Subscriptions krever WooCommerce Subscriptions %s eller nyere for å tilby abonnement på produktene i abonnementskategorien. Oppdater WooCommerce Subscriptions.',
 'Filter subscriptions': 'Filterabonnement',
 'The two dispatch dates are the same. Subscriptions will then be delivered once a year.': 'De to utsendelsesdatoene er like. Abonnementene leveres da én gang i året.',
 'The change cutoff cannot be shorter than the order lead time. The cutoff was set to the lead time.': 'Fristen for endringer kan ikke være kortere enn ledetiden for ordren. Fristen er satt til ledetiden.',
 '— Select —': '— Velg —',
 'Which products': 'Hvilke produkter',
 'Products in the chosen category (and its subcategories) automatically get the choice "Buy once" or "Subscribe" on the product page, using the storewide subscription plans under WooCommerce > Settings > Subscriptions. Nothing needs to be set on each product.': 'Produkter i valgt kategori (og underkategorier) får automatisk valget «Kjøp én gang» eller «Abonner» på produktsiden, med de butikkomfattende abonnementsplanene under WooCommerce > Innstillinger > Abonnementer. Ingenting må stilles inn på hvert produkt.',
 'Subscription category': 'Abonnementskategori',
 'Only this category': 'Bare denne kategorien',
 'Turn subscriptions off on all products outside the category, even if they were set up by hand.': 'Slå av abonnement på alle produkter utenfor kategorien, også de som er satt opp manuelt.',
 'Dispatch dates': 'Utsendelsesdatoer',
 'Subscriptions are delivered on two fixed dates every year. The renewal order is created and charged a few days before each dispatch date, so M3 and the warehouse have time.': 'Abonnementer leveres på to faste datoer hvert år. Fornyelsesordren opprettes og belastes noen dager før hver utsendelse, slik at M3 og lageret rekker det.',
 'First dispatch date': 'Første utsendelsesdato',
 'Second dispatch date': 'Andre utsendelsesdato',
 'Order lead time': 'Ledetid for ordre',
 'days before the dispatch date the renewal order is created and charged.': 'dager før utsendelsesdatoen opprettes og belastes fornyelsesordren.',
 'Change cutoff': 'Frist for endringer',
 'days before the dispatch date customers can no longer change or skip the delivery.': 'dager før utsendelsesdatoen kan kunden ikke lenger endre eller hoppe over leveransen.',
 'Minimum gap after first delivery': 'Minste mellomrom etter første levering',
 'days. If the customer gets a delivery at checkout, the next fixed date is skipped when it is closer than this.': 'dager. Får kunden en levering ved kjøp, hoppes neste faste dato over hvis den er nærmere enn dette.',
 'Next dates': 'Kommende datoer',
 'Same date every year.': 'Samme dato hvert år.',
 'An invalid dispatch date was ignored.': 'En ugyldig utsendelsesdato ble ignorert.',
 'Save valid dates to see the schedule.': 'Lagre gyldige datoer for å se planen.',
 'Dispatch': 'Utsendelse',
 'Changes lock': 'Endringer låses',
 'Order created and charged': 'Ordre opprettes og belastes',
 'Based on the saved settings and the shop time zone. A new subscription bought today gets the first row.': 'Basert på lagrede innstillinger og butikkens tidssone. Et abonnement kjøpt i dag får første rad.',
 'Filter subscription: next dispatch set to %s.': 'Filterabonnement: neste utsendelse satt til %s.',
 'Östberg Filter Subscriptions requires: %s.': 'Östberg Filter Subscriptions krever: %s.',
}

def strings():
    out = []
    files = sorted(glob.glob(os.path.join(ROOT, '*.php')) + glob.glob(os.path.join(ROOT, 'includes', '*.php')))
    for f in files:
        for m in PAT.finditer(open(f, encoding='utf-8').read()):
            s = m.group(1).replace("\\'", "'")
            if s not in out:
                out.append(s)
    return out

def esc(s):
    return s.replace('\\', '\\\\').replace('"', '\\"')

def write_po(path, msgs, tr, lang):
    head = 'msgid ""\nmsgstr ""\n"Content-Type: text/plain; charset=UTF-8\\n"\n'
    if lang:
        head += f'"Language: {lang}\\n"\n"Plural-Forms: nplurals=2; plural=(n != 1);\\n"\n'
    body = ''.join(f'\nmsgid "{esc(m)}"\nmsgstr "{esc(tr.get(m, ""))}"\n' for m in msgs)
    open(path, 'w', encoding='utf-8').write(head + body)

def write_mo(path, tr, lang):
    entries = {'': f'Content-Type: text/plain; charset=UTF-8\nLanguage: {lang}\nPlural-Forms: nplurals=2; plural=(n != 1);\n'}
    entries.update({k: v for k, v in tr.items() if v})
    keys = sorted(entries)
    ids = b''.join(k.encode() + b'\0' for k in keys)
    strs = b''.join(entries[k].encode() + b'\0' for k in keys)
    n = len(keys)
    o_start = 7 * 4
    t_start = o_start + n * 8
    ids_start = t_start + n * 8
    strs_start = ids_start + len(ids)
    otab, ttab, io, so = b'', b'', 0, 0
    for k in keys:
        kb, vb = k.encode(), entries[k].encode()
        otab += struct.pack('<II', len(kb), ids_start + io); io += len(kb) + 1
        ttab += struct.pack('<II', len(vb), strs_start + so); so += len(vb) + 1
    header = struct.pack('<IIIIIII', 0x950412de, 0, n, o_start, t_start, 0, 0)
    open(path, 'wb').write(header + otab + ttab + ids + strs)

def php_str(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"

def write_l10n_php(path, tr, lang):
    msgs = ',\n'.join(f'\t\t{php_str(k)} => {php_str(v)}' for k, v in sorted(tr.items()) if v)
    open(path, 'w', encoding='utf-8').write(
        "<?php\n// Generated by tools/translations.py. Do not edit.\n"
        f"return array(\n\t'domain' => '{DOMAIN}',\n\t'language' => '{lang}',\n\t'plural-forms' => 'nplurals=2; plural=(n != 1);',\n"
        f"\t'messages' => array(\n{msgs}\n\t),\n);\n")

def main():
    msgs = strings()
    lang_dir = os.path.join(ROOT, 'languages')
    os.makedirs(lang_dir, exist_ok=True)
    write_po(os.path.join(lang_dir, f'{DOMAIN}.pot'), msgs, {}, '')
    for lang, tr in (('sv_SE', SV), ('nb_NO', NB)):
        tr = {m: tr.get(m, '') for m in msgs}
        missing = [m for m in msgs if not tr[m]]
        base = os.path.join(lang_dir, f'{DOMAIN}-{lang}')
        write_po(base + '.po', msgs, tr, lang)
        write_mo(base + '.mo', tr, lang)
        write_l10n_php(base + '.l10n.php', tr, lang)
        print(f'{lang}: {len(msgs) - len(missing)}/{len(msgs)} translated' + (f'; missing: {missing}' if missing else ''))

if __name__ == '__main__':
    main()
