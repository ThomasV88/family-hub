# Poznámka k ochrane údajov: API a MCP (na posúdenie majiteľom)

Stav: návrh, nie právne stanovisko. Rozhodnutie o prijatí je na majiteľovi.

## Čo sa mení oproti sekcii „Rodinné a osobné použitie (GDPR)“ v `server.md`

Dovtedy platilo, že zdravotné údaje a údaje detí neopúšťajú rodinu a server a že sa nikam neodosielajú. Pri pripojení AI asistenta (ChatGPT, Claude) cez `/mcp` alebo skriptu cez `/api` platí:

- Čo asistent prečíta (úlohy, priania, recepty, nákupy, a ak je povolené aj financie a zdravie), sa **odovzdá poskytovateľovi asistenta** (OpenAI, Anthropic) ako súčasť konverzácie a spracúva sa podľa jeho podmienok a nastavení (uchovávanie, tréning).
- Zdravie (čl. 9 GDPR, osobitná kategória) a financie sú **predvolene vypnuté** a zapnú sa len výslovným zaškrtnutím pri súhlase (a nové právo `health:documents` pre originály dokumentov). Zdravie cez MCP je obmedzené na čítanie, pridanie a úpravu záznamov; mazanie, súbory, nahrávanie a AI behy sú len cez REST.
- Pripojiť môže len člen s právom „API prístup“; osobné tokeny vytvára len správca. Každé volanie sa zapisuje do auditu (bez obsahu, uchovanie 1 rok).

## Čo odporúčame rozhodnúť

1. Či sa zdravie a financie cez asistentov vôbec smú zapnúť pre členov okrem majiteľa, a či aj pre deti (dnes: deti sa nepripájajú; konto dieťaťa nemá právo API prístup).
2. Skontrolovať u poskytovateľa nastavenia ochrany údajov (vypnúť tréning na konverzáciách, dočasné/nezapamätané chaty) pred zapnutím zdravia.
3. Aktualizovať vetu „Údaje ostávajú v rodine“ tak, aby vyjadrovala výnimku: údaje, ktoré člen sám sprístupní asistentovi, odchádzajú k jeho poskytovateľovi.
4. Prijať zvyškové riziká z red teamu (`.planning/phases/19-acceptance-docs-issue-30/19-REDTEAM.md`): text uložený v aplikácii sa asistentovi vracia nezmenený (prompt injection), OAuth token s health write/delete dosiahne aj REST-only citlivé funkcie.
5. Núdzové vypnutie: kill switch (vypnúť všetko alebo len citlivé) a okamžité odpojenie v Nastavenia > Pripojené aplikácie.

Domáca výnimka (čl. 2 ods. 2 písm. c) sa týka činnosti rodiny; použitie služby tretej strany jej poskytovateľom je jeho vlastné spracúvanie. Pri pochybnostiach treba právne poradenstvo.
