=== T-Rent Admin App ===
Contributors: t-rent
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 2.5.0
License: Proprietary

Ett avgrenset WordPress-tillegg for T-Rents daglige utleiedrift.

== Funksjoner ==

* Utstyrskontroll etter utleie, inkludert status for kontroll, service og vedlikehold.
* Manuell blokkering og fjerning av utleiedatoer i RnB.
* Mobilvisning med faner for både utstyrskontroll og datoblokkering via samme sikre direktelenke.
* Søk etter utstyr på navn, utstyrs-ID, status eller ordrenummer.
* Søkbar utstyrsvelger ved manuell datoblokkering.
* Synlige, lagrede kontrollnotater med dato, handling og registrert av.
* Trygg skjuling av utstyr fra appen med bekreftelse og mulighet for gjenoppretting.
* Installerbar mobilapp (PWA) med eget appikon og isolert service worker.
* Knappene «Godkjenn» og «Avslå» i e-posten om nye RnB-forespørsler, med valgfri begrunnelse ved avslag. Ingen innlogging nødvendig.

== Avhengigheter ==

WooCommerce og WooCommerce Booking & Rental System (RnB) må allerede være installert og aktivert. Dette tillegget erstatter eller endrer ikke kildekoden til disse systemene.

== Mobilinstallasjon ==

Åpne den sikre direktelenken i Chrome. En eldre direktelenke videresendes automatisk til den isolerte appadressen. Når appen er klar, vises knappen «Installer app», og Chrome kan installere den i frittstående modus med eget ikon.

== Sikker aktivering ==

Tillegget oppretter ingen databasetabeller og endrer ingen priser, ordre, betalinger eller kundesider ved aktivering. En tilfeldig tilgangsnøkkel opprettes første gang en autorisert administrator åpner utstyrskontrollen. Utover dette lagres data bare når en autorisert bruker utfører en kontrollhandling, skjuler eller gjenoppretter utstyr i appen, eller legger til eller fjerner en manuell datoblokkering. Skjuling i appen endrer ikke WooCommerce-produktet, kalenderen eller eksisterende bookinger.

== Godkjenn eller avslå forespørsler fra e-post ==

E-posten «Du har mottatt en ny forespørsel» fra RnB får to knapper: «Godkjenn» og «Avslå». Knappene legges bare inn i e-poster som går til butikkens adresse (RnB-innstillingen for tilbudsavsender, ellers administratorens e-post), aldri i e-poster til kunden.

Knappene åpner en bekreftelsesside på nettstedet. Ingenting endres før du trykker «Bekreft» på siden, slik at e-postskannere og lenkesporing ikke kan godkjenne noe ved et uhell.

* Godkjenn: prisen kan justeres før du bekrefter. Forespørselen får status «Akseptert», og kunden får RnBs vanlige e-post om at tilbudet er godkjent, med lenke for å bestille og betale.
* Avslå: du kan skrive en kort begrunnelse. Forespørselen får status «Kansellert». Begrunnelsen kan sendes til kunden som en melding på forespørselen, eller lagres bare internt.

Lenkene er signert, gjelder bare én forespørsel, virker bare mens forespørselen er åpen (Venter, Under behandling eller På vent) og utløper etter 30 dager. Beslutningen vises i boksen «Behandlet via e-post» på forespørselen i wp-admin.
