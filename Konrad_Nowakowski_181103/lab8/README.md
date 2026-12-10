## Lab 8

Wersja: v1.7

### Uruchamianie środowiska (serwer PHP, baza danych, Mailpit)

Linux:

```sh
make server-run

```

Windows (XAMPP):

```text
Uruchom moduły Apache oraz MySQL w panelu XAMPP.
Skopiuj projekt do katalogu htdocs/lab8 i otwórz http://localhost/lab8/index.php

```

Uruchomienie lokalnego serwera poczty testowej Mailpit (SMTP na `127.0.0.1:1025`, podgląd wiadomości pod `[http://127.0.0.1:8025](http://127.0.0.1:8025)`):

```sh
mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025

```

### Instalacja zależności PHP (Composer)

W katalogu projektu `lab8` zainstaluj wymagane biblioteki (`ezyang/htmlpurifier` oraz `phpmailer/phpmailer`):

```sh
composer require phpmailer/phpmailer
composer install

```

### Odtworzenie bazy danych, użytkowników i konfiguracji lokalnej

1. Utwórz bazę `moja_strona` oraz tabelę `page_list` importując plik `sql/schema.sql`:

```sh
mysql -u root -p < sql/schema.sql

```

2. Zaimportuj przykładowe podstrony (w tym stronę `kontakt` bez starego formularza HTML) z pliku `sql/seed.sql`:

```sh
mysql -u root -p < sql/seed.sql

```

3. Utwórz tabelę kont administratorów `admin_accounts` z pliku `sql/08_admin.sql`:

```sh
mysql -u root -p < sql/08_admin.sql

```

4. Utwórz lokalnych użytkowników bazy danych z rozdzielonymi uprawnieniami:

```sql
CREATE USER IF NOT EXISTS 'cms_reader'@'localhost' IDENTIFIED BY 'TwojeSilneHaslo123!';
GRANT SELECT ON `moja_strona`.`page_list` TO 'cms_reader'@'localhost';

CREATE USER IF NOT EXISTS 'cms_admin'@'localhost' IDENTIFIED BY 'SilneHasloAdminaBazy123!';
GRANT SELECT, INSERT, UPDATE, DELETE ON `moja_strona`.`page_list` TO 'cms_admin'@'localhost';

CREATE USER IF NOT EXISTS 'cms_auth'@'localhost' IDENTIFIED BY 'SilneHasloAuthBazy123!';
GRANT SELECT, UPDATE ON `moja_strona`.`admin_accounts` TO 'cms_auth'@'localhost';
FLUSH PRIVILEGES;

```

5. Skopiuj pliki przykładowych konfiguracji do plików lokalnych (wykluczonych z Git w `.gitignore`) i uzupełnij dane dostępowe:

```sh
cp cfg.example.php cfg.php
cp cfg_mail.example.php cfg_mail.php
cp cfg_auth.example.php cfg_auth.php
cp admin/cfg_admin.example.php admin/cfg_admin.php

```

6. Wygeneruj lokalny skrót hasła administratora przy pomocy `password_hash()` z `PASSWORD_DEFAULT` i utwórz jedno konto w `admin_accounts`:

```sh
php -r "echo password_hash('TwojeSilneHasloAdmina123!', PASSWORD_DEFAULT) . PHP_EOL;"

```

```sql
INSERT INTO `moja_strona`.`admin_accounts` (`login`, `email`, `password_hash`)
VALUES ('admin', 'admin@sklep.test', 'WKLEJ_WYGENEROWANY_SKROT');

```

### Adresy aplikacji

* `index.php`, `index.php?idp=` oraz `index.php?idp=glowna` – strona główna pobierana z `page_list`
* `index.php?idp=produkt` – podstrona szczegółów produktu pobierana z `page_list`
* `index.php?idp=kontakt` – podstrona z formularzem kontaktowym (`PokazKontakt()` / `WyslijMailKontakt()`)
* `index.php?idp=filmy` – podstrona z materiałami wideo pobierana z `page_list`
* `lab4.php` – katalog produktów z filtrowaniem GET, zapisem POST i sesją (`includes/produkty.php`)
* `status.php` – endpoint zwracający odpowiedź tekstową dla żądań AJAX
* `admin/admin.php` – panel administracyjny CMS (logowanie z `admin_accounts`, lista, dodawanie, edycja i usuwanie podstron)
* `reset_hasla.php` – formularz prośby o link resetujący oraz ustawianie nowego hasła administratora

### Połączenia PDO i podział odpowiedzialności

* **`cfg.php` (`$pdo`, konto `cms_reader`)** – odczytuje publiczną treść podstron (`SELECT` na `page_list` dla `status = 1`) w `index.php` i `showpage.php`.
* **`admin/cfg_admin.php` (`$pdoAdmin`, konto `cms_admin`)** – odczytuje i zapisuje podstrony (`SELECT, INSERT, UPDATE, DELETE` na `page_list`) w panelu `admin/admin.php`.
* **`cfg_auth.php` (`$pdoAuth`, konto `cms_auth`)** – obsługuje konto administratora (`SELECT, UPDATE` na `admin_accounts`): logowanie, weryfikację `session_version` oraz generowanie i zużywanie jednorazowego tokenu resetu hasła.
* **`cfg_mail.php` + `contact.php` (`WyslijMailSmtp`)** – wspólna konfiguracja i funkcja wysyłająca wiadomości tekstowe UTF-8 przez SMTP (PHPMailer) dla formularza kontaktowego oraz resetu hasła.

### Pseudokod

#### 1. Formularz kontaktowy (`contact.php` – `WyslijMailKontakt()` i `PokazKontakt()`)

```text
JEŚLI metoda żądania === 'POST' na index.php?idp=kontakt:
    1. Sprawdź token CSRF ($_SESSION['csrf_kontakt'] vs $_POST['csrf_token'])
       -> brak lub niezgodność: zwróć HTTP 403 i wyświetl błąd
    2. Sprawdź limit czasu w sesji ($_SESSION['kontakt_ostatnia_wysylka'], min. 30 s)
       -> zbyt szybka ponowna próba: zwróć HTTP 429 i wyświetl błąd
    3. Odrzuć tablice; przytnij (trim) pola email, temat, tresc:
       - email: FILTER_VALIDATE_EMAIL, długość <= 254, brak znaków \r \n
       - temat: 3..120 znaków UTF-8, brak znaków \r \n
       - tresc: 10..2000 znaków UTF-8
       -> błędy walidacji: zwróć HTTP 400 i ponownie wyrenderuj formularz z danymi zakodowanymi przez htmlspecialchars()
    4. Wywołaj WyslijMailSmtp():
       - From oraz To z cfg_mail.php
       - Reply-To ustawiony wyłącznie na zwalidowany e-mail klienta
       - stały temat w nagłówku SMTP; temat klienta umieszczony w treści wiadomości UTF-8
       -> awaria SMTP: zapisz błąd techniczny w error_log (bez treści wiadomości), zwróć HTTP 503 i ogólny komunikat
    5. Zapisz znacznik czasu w $_SESSION['kontakt_ostatnia_wysylka'], ustaw flash w sesji i wykonaj przekierowanie 303 -> index.php?idp=kontakt

JEŚLI metoda żądania === 'GET' na index.php?idp=kontakt:
    Wyświetl treść podstrony z bazy oraz PokazKontakt() wraz z ewentualnym komunikatem potwierdzenia po 303.

```

#### 2. Reset hasła administratora (`reset_hasla.php` i `PrzypomnijHaslo()`)

```text
USTAW nagłówki HTTP: Cache-Control: no-store oraz Referrer-Policy: no-referrer

JEŚLI metoda żądania === 'POST' i akcja === 'przypomnij':
    1. Sprawdź token CSRF ($_SESSION['csrf_reset']) -> błąd: HTTP 403
    2. Sprawdź poprawność formatu e-mail (FILTER_VALIDATE_EMAIL) -> błąd: HTTP 400
    3. Sprawdź osobny limit 30 s w sesji ($_SESSION['reset_ostatnia_wysylka']) -> przekroczenie: HTTP 429
    4. Zapisz znacznik czasu w sesji; wyszukaj konto w admin_accounts po e-mailu ($pdoAuth):
       JEŚLI konto istnieje:
           - wylosuj kod: bin2hex(random_bytes(32))
           - zapisz w bazie jego skrót SHA-256 oraz ważność DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) (nadpisując poprzedni kod)
           - wyślij link reset_hasla.php?token=KOD na e-mail zapisany przy koncie (bez hasła; błędy SMTP loguj bez treści i tokenu)
    5. Niezależnie od istnienia konta i statusu SMTP przekieruj 303 -> reset_hasla.php i wyświetl komunikat:
       "Jeśli adres należy do konta, sprawdź skrzynkę"

JEŚLI metoda żądania === 'GET' z parametrem ?token=KOD:
    - Zweryfikuj format (64 znaki hex) oraz istnienie rekordu w bazie z reset_expires_at > UTC_TIMESTAMP() (bez zużywania tokenu)
    - Niepoprawny lub wygasły -> HTTP 400; ważny -> formularz POST (bez parametrów w URL) z dwoma polami nowego hasła

JEŚLI metoda żądania === 'POST' i akcja === 'ustaw_haslo':
    1. Sprawdź CSRF (błąd -> HTTP 403) oraz format tokenu (64 znaki hex, błąd -> HTTP 400)
    2. Sprawdź zgodność haseł, minimum 12 znaków UTF-8 i maksimum 72 bajty (błąd -> HTTP 400)
    3. Wykonaj pojedynczy atomowy UPDATE admin_accounts:
       SET password_hash = password_hash(...), reset_token_hash = NULL, reset_expires_at = NULL, session_version = session_version + 1
       WHERE reset_token_hash = SHA256(token) AND reset_expires_at > UTC_TIMESTAMP()
    4. JEŚLI rowCount() !== 1 -> HTTP 400 (kod błędny, zużyty lub wygasły)
       W PRZECIWNYM RAZIE -> przekieruj 303 -> admin/admin.php z komunikatem potwierdzającym zmianę hasła.

```

### Wyniki prób

#### 1. Kontakt i odświeżenie

Kroki:
Otwarcie `index.php?idp=kontakt`, wypełnienie formularza poprawnym adresem e-mail, tematem oraz treścią zawierającą polskie znaki diakrytyczne (`ąęśćżźńłó`), wysłanie formularza `POST`, sprawdzenie wiadomości w interfejsie Mailpit (`[http://127.0.0.1:8025](http://127.0.0.1:8025)`), obserwacja żądań w zakładce Network oraz odświeżenie strony klawiszem `F5`.

Wynik oczekiwany:
W Mailpit pojawia się jedna wiadomość zakodowana w UTF-8 z nagłówkami `From` i `To` pobranymi z `cfg_mail.php`, adresem klienta wpisanym wyłącznie w `Reply-To` oraz tematem klienta umieszczonym w treści wiadomości. W zakładce Network widoczny jest `POST` ze statusem `303`, a po nim `GET` ze statusem `200` z komunikatem potwierdzenia; odświeżenie `F5` wykonuje wyłącznie `GET` i nie wysyła wiadomości drugi raz.

Wynik rzeczywisty:
Mailpit odebrał pojedynczą wiadomość w UTF-8 z poprawnymi polskimi znakami, nadawcą i odbiorcą zgodnymi z `cfg_mail.php`, adresem klienta wyłącznie w polu `Reply-To` oraz stałym tematem w nagłówku. Panel Network zarejestrował `POST 303` -> `GET 200` z potwierdzeniem wysyłki, a odświeżenie strony klawiszem `F5` wywołało wyłącznie `GET` bez ponownego wysłania wiadomości.

#### 2. Błędy i awaria poczty

Kroki:
Przesłanie formularza kontaktowego z niepoprawnym adresem e-mail, z pustym polem, bezpośrednie wysłanie żądania `POST` bez poprawnego pola `csrf_token`, ponowna wysyłka poprawnego formularza przed upływem 30 sekund oraz próba wysyłki przy zatrzymanym procesie Mailpit po upływie limitu 30 sekund.

Wynik oczekiwany:
Błędny adres e-mail lub puste pole zwraca kod `400` i ponownie wyświetla formularz z zachowanymi danymi; brak lub niezgodność tokenu CSRF zwraca `403`; zbyt szybka ponowna wysyłka zostaje odrzucona kodem `429`; przy wyłączonym Mailpit po upływie 30 sekund aplikacja zwraca kod `503` i ogólny komunikat błędu.

Wynik rzeczywisty:
Walidacja pustych pól i błędnego adresu e-mail zwróciła `400 Bad Request` z ponownym wyświetleniem formularza, brak lub zmiana `csrf_token` zakończyła się statusem `403 Forbidden`, ponowna próba przed upływem 30 sekund zwróciła `429 Too Many Requests`, a po wyłączeniu Mailpit i odczekaniu limitu czasu formularz zwrócił `503 Service Unavailable` z ogólnym komunikatem o niedostępności poczty (szczegóły błędu trafiły do logu serwera).

#### 3. Prośba o link

Kroki:
Wysłanie formularza na `reset_hasla.php` z adresem e-mail przypisanym do konta w `admin_accounts`, a następnie (po upływie 30 sekund) z nieistniejącym adresem e-mail; weryfikacja odpowiedzi HTTP, wiadomości w Mailpit oraz zawartości kolumn `reset_token_hash` i `reset_expires_at` w tabeli `admin_accounts`.

Wynik oczekiwany:
Dla znanego i nieznanego adresu aplikacja zwraca `POST 303` -> `GET 200` i wyświetla identyczny komunikat „Jeśli adres należy do konta, sprawdź skrzynkę”. Mailpit odbiera wiadomość z linkiem resetującym wyłącznie dla istniejącego konta, bez hasła w treści; w tabeli `admin_accounts` zapisany jest 64-znakowy skrót SHA-256 kodu oraz termin ważności o 15 minut późniejszy w UTC.

Wynik rzeczywisty:
Zarówno dla istniejącego, jak i nieistniejącego adresu e-mail serwer wykonał przekierowanie `POST 303` -> `GET 200` i wyświetlił ten sam komunikat bez ujawniania istnienia konta. W Mailpit pojawiła się wyłącznie wiadomość dla istniejącego konta zawierająca jednorazowy link (bez hasła), natomiast w `admin_accounts` zapisano 64-znakowy skrót SHA-256 tokenu oraz czas wygaśnięcia `+15 minut` względem `UTC_TIMESTAMP()`.

#### 4. Zmiana hasła i sesja

Kroki:
Zalogowanie się do `admin/admin.php` w pierwszej karcie przeglądarki oraz zapisanie wyboru produktu w `lab4.php`, dwukrotne otwarcie linku z wiadomości metodą `GET` w drugiej karcie, ustawienie nowego hasła spełniającego wymagania długości (`>= 12` znaków, `<= 72` bajty), próba logowania starym i nowym hasłem oraz odświeżenie pierwszej karty panelu CMS i `lab4.php`.

Wynik oczekiwany:
Dwa kolejne wejścia `GET` nie zużywają linku i wyświetlają formularz nowego hasła. Po zatwierdzeniu zmiany stare hasło jest odrzucane (`400`), a nowe pozwala się zalogować. Aktywna sprzed resetu sesja panelu CMS traci dostęp i wymaga ponownego logowania, natomiast wybór produktu w `lab4.php` pozostaje zachowany.

Wynik rzeczywisty:
Dwukrotne żądanie `GET` na link z tokenem nie unieważniło go i poprawnie wyświetliło formularz zmiany hasła. Po zapisaniu nowego hasła (`POST 303` -> `GET 200`) próba logowania starym hasłem zwróciła `400`, a nowe hasło zalogowało do panelu. W pierwszej karcie odświeżenie `admin/admin.php` wykryło zwiększoną wartość `session_version` i wylogowało wyłącznie sesję administratora, podczas gdy zapisany wybór w `lab4.php` pozostał widoczny.

#### 5. Ważność linku

Kroki:
Próba ponownego użycia linku wykorzystanego w poprzedniej próbie, wygenerowanie nowej prośby o reset i próba otwarcia poprzedniego (zastąpionego) linku, a następnie ręczne ustawienie w bazie kolumny `reset_expires_at` na czas przeszły w UTC i próba otwarcia oraz przesłania formularza dla wygasłego linku.

Wynik oczekiwany:
Próba użycia zużytego linku, linku zastąpionego nową prośbą oraz linku z przeszłym terminem ważności zwraca kod `400` i nie zmienia hasła w `admin_accounts`.

Wynik rzeczywisty:
Wszystkie trzy przypadki — ponowne użycie zużytego tokenu, użycie tokenu nadpisanego nową prośbą oraz próba otwarcia lub wysłania formularza dla tokenu z przeszłą wartością `reset_expires_at` — zakończyły się statusem `400 Bad Request`, a rekord w `admin_accounts` pozostał niezmieniony.

#### 6. Funkcje z poprzednich zajęć

Kroki:
Po zalogowaniu nowym hasłem do `admin/admin.php` dodanie nowej podstrony jako szkicu (`status = 0`), jej edycja, publikacja (`status = 1`) i usunięcie, weryfikacja widoczności w menu `index.php`, sprawdzenie działania katalogu `lab4.php`, odtwarzaczy wideo na podstronie `filmy` oraz przycisku AJAX (`status.php`), a następnie przywrócenie danych testowych.

Wynik oczekiwany:
Panel CMS poprawnie dodaje, edytuje i usuwa podstrony w `page_list`, szkice pozostają ukryte w menu i zwracają `404` pod adresem publicznym, a katalog produktów, podstrona z filmami oraz żądanie AJAX działają bez zakłóceń.

Wynik rzeczywisty:
Operacje CRUD w panelu administratora zapisały zmiany w `page_list`, szkic nie był widoczny w nawigacji sklepu i zwracał `404`, natomiast katalog z sesją w `lab4.php`, trzy odtwarzacze `<iframe>` na podstronie `filmy` oraz sprawdzenie statusu serwera przez AJAX (`PHP działa`) funkcjonowały poprawnie. Po próbach przywrócono stan początkowy bazy.