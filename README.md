# wuha.world

Statische Website von WUHA.

- `source/design/` – Seiten aus dem Design-Entwurf (`.dc.html`)
- `source/img/`, `source/fonts/` – Bilder und Schriften (lokal, keine Google Fonts)
- `source/build.py` – baut die fertige Seite nach `site/`
- `.github/workflows/deploy.yml` – baut bei jeder Änderung auf `main` und lädt per FTPS nach `2027/` bei world4you (www.wuha.world/2027/)

Das FTP-Passwort liegt nur als GitHub-Secret `FTP_PASSWORD`.

Lokal bauen: `pip install pillow && python source/build.py`

## Newsletter

Eigenes WordPress-Plugin „WUHA Subscribe“ in `wordpress-plugin/`. Der Deploy lädt es nach `wp-content/plugins/wuha-subscribe/`. Aktiviert wird es im WordPress unter **Plugins**, bedient unter **WUHA Newsletter**.

- **Anmeldung:** Das Formular schickt an `https://www.wuha.world/wp-admin/admin-ajax.php` (Aktion `wuha_subscribe`). Das Plugin trägt die Adresse in die Liste der gewählten Sprache ein (English / Deutsch) und schickt die Bestätigungsmail (Doppel-Opt-in).
- **Versand:** über SMTP (world4you), Standard 20 Mails pro Minute. Ein Newsletter pro Sprache. Statistik: Öffnungen, Klicks, Abmeldungen, Fehler.
- **Schutz:** nur von wuha.world, unsichtbares Bot-Feld, Rechenaufgabe im Browser (Proof of Work), max. 3 Versuche pro IP und Stunde, max. 40 Anmeldungen pro Tag.
- **Einstellungen:** „Anmeldungen von der Website“ muss auf „über WUHA Newsletter“ stehen. Der Standard nach der Installation ist noch MailPoet.
- **Dateien:** `wuha-subscribe.php` (Anmeldung, Bot-Schutz), `inc/nl-core.php` (Listen, Mails, Versand, Statistik), `inc/nl-admin.php` (Oberfläche im Dashboard).

## Messung (für Meta, TikTok, Google über den Tag Manager)

Die Seite schreibt Ereignisse in `dataLayer`: `spotify_click`, `newsletter_button`, `newsletter_signup`, `listen_button`, `press_download`. Seitenaufrufe zählt der Tag Manager selbst. Geladen wird er erst nach Zustimmung im Cookie-Banner (noch offen).

## Cookie-Banner

`source/consent/` – CookieConsent v3.0.1 (MIT, liegt auf dem eigenen Server) mit WUHA-Design (`consent-theme.css`) und Einstellungen (`consent.js`).
Kategorien: Notwendig · Statistics (Google Analytics) · Marketing (Meta Pixel, TikTok Pixel) · External media (Spotify, YouTube).
Vor der Zustimmung lädt nichts von fremden Servern. Google Tag Manager `GTM-5JK6VLZG` lädt erst nach Zustimmung zu Statistics oder Marketing.
Google Consent Mode v2: Standard „denied“, nach der Wahl `gtag('consent','update', …)`. Ereignis `wuha_consent` im dataLayer.
Die neue Seite setzt `wuha_site: 'new'` im dataLayer, damit der alte Banner-Tag im Tag Manager hier nicht feuert.
Der Banner erscheint nur in den 27 EU-Ländern (Zeitzone des Geräts, inkl. Kanaren, Madeira, Azoren, Ceuta und EU-Überseegebiete; unbekannte Zeitzone = EU). Außerhalb Europas werden alle Kategorien automatisch erlaubt, der Cookie-Knopf bleibt zum Ändern sichtbar.
