## Lab 7

Wersja: v1.6

### Uruchamianie serwera PHP i bazy danych

Linux:
```sh
make server-run
php --server localhost:8000 --docroot .
```

Windows (XAMPP):

```text
Uruchom moduły Apache oraz MySQL w panelu XAMPP.
Skopiuj projekt do katalogu htdocs/lab7 i otwórz http://localhost/lab7/index.php
```

### Instalacja zależności PHP (Composer)

W katalogu projektu `lab7` zainstaluj bibliotekę `ezyang/htmlpurifier` na podstawie plików `composer.json` oraz `composer.lock`:

```sh
composer install
```

### Odtworzenie bazy danych, kont i konfiguracji lokalnej

1. Utwórz bazę `moja_strona` oraz tabelę `page_list` importując plik `sql/schema.sql` w phpMyAdmin lub z linii poleceń:

```sh
mysql -u root -p < sql/schema.sql
```

2. Zaimportuj przykładowe podstrony (4 opublikowane i 1 szkic) z pliku `sql/seed.sql`:

```sh
mysql -u root -p < sql/seed.sql
```

3. Utwórz lokalnych użytkowników bazy danych: `cms_reader` z uprawnieniem wyłącznie do odczytu (`SELECT`) dla widoku publicznego oraz `cms_admin` z uprawnieniami `SELECT, INSERT, UPDATE, DELETE` wyłącznie do tabeli `moja_strona.page_list` dla panelu administratora:

```sql
CREATE USER IF NOT EXISTS 'cms_reader'@'localhost' IDENTIFIED BY 'TwojeSilneHaslo123!';
GRANT SELECT ON `moja_strona`.`page_list` TO 'cms_reader'@'localhost';

CREATE USER IF NOT EXISTS 'cms_admin'@'localhost' IDENTIFIED BY 'SilneHasloAdminaBazy123!';
GRANT SELECT, INSERT, UPDATE, DELETE ON `moja_strona`.`page_list` TO 'cms_admin'@'localhost';
FLUSH PRIVILEGES;
```

4. Skopiuj pliki przykładowych konfiguracji do plików lokalnych i uzupełnij dane dostępowe (oba pliki są wykluczone z Git w `.gitignore`):

```sh
cp cfg.example.php cfg.php
cp admin/cfg_admin.example.php admin/cfg_admin.php
```

5. Wygeneruj lokalny skrót hasła administratora panelu przy pomocy `password_hash()` z `PASSWORD_DEFAULT` i zapisz go w zmiennej `$adminPasswordHash` w `admin/cfg_admin.php`:

```sh
php -r "echo password_hash('TwojeHasloDoPanelu123!', PASSWORD_DEFAULT) . PHP_EOL;"
```

## Adresy aplikacji

* `index.php` oraz `index.php?idp=` oraz `index.php?idp=glowna` – strona główna pobierana z `page_list`
* `index.php?idp=produkt` – podstrona szczegółów produktu pobierana z `page_list`
* `index.php?idp=kontakt` – podstrona z formularzem kontaktowym pobierana z `page_list`
* `index.php?idp=filmy` – podstrona z materiałami wideo pobierana z `page_list`
* `lab4.php` – katalog produktów z filtrowaniem GET, zapisem POST i sesją (`includes/produkty.php`)
* `status.php` – endpoint zwracający odpowiedź tekstową dla żądań AJAX
* `admin/admin.php` – panel administracyjny CMS (logowanie, lista, dodawanie, edycja i usuwanie podstron)

## Struktura projektu

```text
lab7/
├── admin
│   ├── admin.php
│   ├── cfg_admin.example.php
│   └── cfg_admin.php
├── cfg.example.php
├── cfg.php
├── composer.json
├── composer.lock
├── css
│   └── style.css
├── doc-img
│   └── request.png
├── img
│   ├── gigabyte.webp
│   ├── iiyama.webp
│   └── msi.webp
├── includes
│   ├── naglowek.php
│   └── produkty.php
├── index.php
├── js
│   ├── lab3.js
│   └── main.js
├── jsconfig.json
├── lab4.php
├── Makefile
├── README.md
├── showpage.php
├── sql
│   ├── schema.sql
│   └── seed.sql
├── status.php
├── TESTY.md
└── vendor
    ├── autoload.php
    └── jquery-4.0.0.min.js
```

## Pseudokod

### Obsługa zapisu i kontrola uprawnień w panelu administratora (`admin/admin.php`)

```text
USTAW parametry ciasteczka sesji (HttpOnly = true, SameSite = Lax, Secure = HTTPS)
URUCHOM sesję przed wysłaniem jakiegokolwiek kodu HTML (session_start)

SPRÓBUJ:
    Wczytaj admin/cfg_admin.php ($adminLogin, $adminPasswordHash, połączenie $pdoAdmin)

    JEŚLI metoda żądania === 'POST':
        // [KONTROLA CSRF] Weryfikacja tokenu dla każdego żądania POST (logowanie, wylogowanie, zapis, usuwanie)
        JEŚLI brak $_SESSION['csrf_admin'] LUB !is_string($_POST['csrf_token'])
              LUB !hash_equals($_SESSION['csrf_admin'], $_POST['csrf_token']):
            Ustaw kod HTTP 403 i odrzuć żądanie bez zmian w bazie

        Sprawdź czy $_POST['akcja'] należy do stałej listy AKCJE_POST (brak -> 400)

        JEŚLI akcja === 'logowanie':
            Sprawdź typy tekstowe login i haslo (tablica -> 400)
            JEŚLI hash_equals($adminLogin, trim($login)) ORAZ password_verify($haslo, $adminPasswordHash):
                session_regenerate_id(true)
                $_SESSION['admin_zalogowany'] = true
                $_SESSION['csrf_admin'] = bin2hex(random_bytes(32))
                Przekieruj 303 -> admin.php i zakończ (exit)
            W PRZECIWNYM RAZIE:
                Ustaw kod HTTP 400 i wyświetl FormularzLogowania("Nieprawidłowy login lub hasło")

        // [KONTROLA UPRAWNIEŃ SESJI] Sprawdzenie flagi przed każdą chronioną operacją zapisu i wylogowania
        JEŚLI ($_SESSION['admin_zalogowany'] ?? false) !== true:
            Ustaw kod HTTP 403 i wyświetl FormularzLogowania (brak zmian w bazie)

        JEŚLI akcja === 'wylogowanie':
            Usuń wyłącznie $_SESSION['admin_zalogowany'] oraz $_SESSION['csrf_admin'] (zachowaj wybór z lab4.php)
            Przekieruj 303 -> admin.php i zakończ (exit)

        JEŚLI akcja === 'dodaj':
            Waliduj alias (/^[a-z0-9-]{1,20}$/), page_title (1-255 po trim), status (brak -> 0, '1' -> 1)
            Oczyść page_content przez HTML Purifier (dozwolone tagi, klasy, id, iframe YouTube)
            Sprawdź czy oczyszczona treść jest niepusta i ma <= 60 000 bajtów UTF-8
            JEŚLI błędy walidacji:
                Ustaw kod HTTP 400 i wyświetl formularz z błędami
            Wykonaj INSERT INTO page_list (alias, page_title, page_content, status) z parametrami PDO
            (naruszenie indeksu UNIQUE na aliasie -> kod HTTP 409 bez utworzenia rekordu)
            Przekieruj 303 -> admin.php i zakończ (exit)

        JEŚLI akcja === 'edytuj':
            Waliduj dodatnie całkowite id (błąd -> 400)
            Pobierz rekord z page_list po id (brak -> 404)
            Waliduj page_title, status oraz oczyść page_content przez HTML Purifier (błąd -> 400)
            JEŚLI rekord ma alias === 'glowna' ORAZ status === 0:
                Ustaw kod HTTP 409 (ochrona strony głównej przed wyłączeniem) i przerwij
            Wykonaj UPDATE page_list SET page_title=..., page_content=..., status=... WHERE id=:id
            (alias pozostaje bez zmian; zapis bez zmiany wartości również kończy się sukcesem)
            Przekieruj 303 -> admin.php i zakończ (exit)

        JEŚLI akcja === 'usun':
            Waliduj dodatnie całkowite id (błąd -> 400)
            Pobierz rekord z page_list po id (brak -> 404)
            JEŚLI rekord ma alias === 'glowna':
                Ustaw kod HTTP 409 (ochrona strony głównej przed usunięciem) i przerwij
            Wykonaj DELETE FROM page_list WHERE id = :id z parametrem PDO
            Przekieruj 303 -> admin.php i zakończ (exit)

    W PRZECIWNYM RAZIE JEŚLI metoda żądania === 'GET':
        // [KONTROLA UPRAWNIEŃ SESJI] Sprawdzenie flagi przed każdym chronionym widokiem panelu
        JEŚLI ($_SESSION['admin_zalogowany'] ?? false) !== true:
            Wyświetl FormularzLogowania()
        W PRZECIWNYM RAZIE:
            Wybierz akcję ze stałej listy AKCJE_GET (nieznana -> 400)
            Obsłuż odpowiedni widok: ListaPodstron, DodajNowaPodstrone, EdytujPodstrone, UsunPodstrone

PRZECHWYĆ wyjątek $e:
    Zapisz szczegóły do lokalnego logu serwera (error_log)
    Ustaw kod HTTP 500 i wyświetl ogólny komunikat błędu bez danych technicznych

Ustaw kod odpowiedzi HTTP (http_response_code) przed wysłaniem HTML
```

## Wyniki prób

### 1. Dostęp do panelu

Kroki:
Otwarcie `admin/admin.php` bez zalogowania, próba wejścia na `admin/admin.php?akcja=dodaj` oraz wysłanie bezpośrednich żądań `POST` (`akcja=dodaj`, `akcja=edytuj`, `akcja=usun`) bez aktywnej sesji administratora (z otwartym panelem Network i podglądem tabeli `page_list`).

Wynik oczekiwany:
Bez logowania widoczny jest wyłącznie formularz logowania, a nie lista podstron ani edytor. Bezpośredni `POST` dodania, edycji i usunięcia zwraca kod `403`, a tabela `page_list` w bazie pozostaje bez zmian.

Wynik rzeczywisty:
Żądania `GET` bez sesji zwracają formularz logowania, natomiast bezpośrednie żądania `POST` bez tokenu lub bez flagi `$_SESSION['admin_zalogowany']` kończą się statusem `403 Forbidden` i nie modyfikują żadnego wiersza w `page_list`.

### 2. Logowanie i sesja

Kroki: Próba zalogowania błędnym hasłem, sprawdzenie ciasteczka `PHPSESSID`, zalogowanie poprawnym hasłem, zapisanie wyboru produktu w `lab4.php`, wylogowanie przyciskiem `POST` w panelu, a następnie próba ponownego wysłania formularza zapisu i sprawdzenie `lab4.php`.

Wynik oczekiwany: Błędne hasło ponownie wyświetla formularz z komunikatem błędu i nie ustawia flagi sesji. Poprawne logowanie zmienia identyfikator sesji (`session_regenerate_id`) i otwiera listę podstron. Po wylogowaniu zapis w panelu jest zablokowany (`403`), natomiast wcześniejszy wybór produktu w katalogu `lab4.php` pozostaje zachowany.

Wynik rzeczywisty: Niepoprawne logowanie zwraca `400` i wraca do formularza; poprawne logowanie podmienia wartość `PHPSESSID` w przeglądarce i przekierowuje `303` -> `200` do listy podstron. Po wylogowaniu operacje zapisu w panelu zwracają `403`, a `$_SESSION['ostatni_wybor']` w `lab4.php` jest nadal widoczny.

### 3. Dodanie i publikacja

Kroki:
Dodanie nowej podstrony o aliasie `regulamin` jako szkic (`status = 0`), sprawdzenie menu i adresu `index.php?idp=regulamin`, edycja rekordu i zaznaczenie opcji „Opublikowana” (`status = 1`), a następnie próba dodania kolejnej podstrony z tym samym aliasem `regulamin`.

Wynik oczekiwany:
Szkic nie pojawia się w menu sklepu i zwraca `404` pod adresem publicznym. Po publikacji link pojawia się w menu, a podstrona otwiera się ze statusem `200`. Próba utworzenia duplikatu aliasu zwraca `409` bez dodania nowego rekordu w bazie.

Wynik rzeczywisty:
Nowy szkic widnieje wyłącznie na liście w panelu, a publiczny sklep zwraca `404`; po zapisaniu publikacji pozycja pojawia się w `<nav>` i działa pod `index.php?idp=regulamin` (`200 OK`). Drugi zapis z aliasem `regulamin` kończy się kodem `409 Conflict` i nie tworzy duplikatu w `page_list`.

### 4. Edycja i odświeżenie

Kroki:
Edycja tytułu i treści istniejącej podstrony testowej, obserwacja żądań w zakładce Network, odświeżenie strony klawiszem `F5` po przekierowaniu oraz ponowne otwarcie edycji i kliknięcie „Zapisz” bez zmiany jakiegokolwiek pola.

Wynik oczekiwany:
`id` oraz `alias` rekordu pozostają niezmienione. W zakładce Network widoczny jest `POST` ze statusem `303`, a po nim `GET` ze statusem `200`; odświeżenie `F5` wykonuje wyłącznie `GET` i nie ponawia zapisu. Zapis niezmienionych pól również kończy się sukcesem (`303` -> `200`).

Wynik rzeczywisty:
Panel Network rejestruje `POST 303` oraz `GET 200` z komunikatem potwierdzającym zapis; odświeżenie strony nie wysyła ponownie formularza. Zapis formularza bez modyfikacji danych również zwraca `POST 303` -> `GET 200` i utrzymuje dotychczasowe `id` oraz `alias`.

### 5. Usuwanie i strona główna

Kroki:
Kliknięcie linku „Usuń” przy podstronie testowej (`GET`), kliknięcie „Anuluj”, ponowne wejście i zatwierdzenie formularza `POST` „Potwierdź usunięcie”, a następnie próba usunięcia (`akcja=usun`) oraz odznaczenia publikacji (`status = 0`) dla strony `glowna`.

Wynik oczekiwany:
Samo wejście `GET` ani anulowanie nie usuwają rekordu z bazy. Potwierdzony `POST` usuwa wyłącznie wskazany rekord. Próba usunięcia lub wyłączenia strony `glowna` kończy się kodem `409`, podczas gdy pozostałe podstrony działają normalnie.

Wynik rzeczywisty:
Dopiero zatwierdzenie formularza `POST` z tokenem CSRF usuwa rekord testowy z `page_list`. Próby wyłączenia publikacji lub usunięcia `glowna` (zarówno przez formularz, jak i bezpośrednie żądanie `POST`) są odrzucane przez serwer kodem `409 Conflict`.

### 6. Walidacja i token CSRF

Kroki:
Przesłanie formularzy panelu z pustym tytułem, z `id=0`, z tablicą `id[]=1`, z niepoprawnym aliasem (`Test_1!`), z nieistniejącym dodatnim `id=9999` oraz żądań `POST` bez pola `csrf_token` i ze zmienioną wartością tokenu.

Wynik oczekiwany:
Błędne dane wejściowe (pusty tytuł, `id=0`, tablica zamiast `id`, błędny alias) zwracają `400`. Nieistniejące dodatnie `id` zwraca `404`. Brak lub niezgodność tokenu CSRF zwraca `403`. Dane w bazie nie ulegają zmianie.

Wynik rzeczywisty:
Wszystkie przypadki niepoprawnych danych zwracają `400`, zapytanie dla `id=9999` zwraca `404`, a naruszenie walidacji tokenu CSRF zwraca `403`; zawartość tabeli `page_list` pozostaje nienaruszona.

### 7. Treść HTML i stare funkcje

Kroki:
Zapis w treści podstrony kodu `<script>alert(1)</script><p onclick="alert(2)">Tekst ąęśćżźńłó</p></textarea><script>alert(3)</script>`, sprawdzenie widoku w panelu edycji oraz na stronie publicznej, a także weryfikacja podstrony `filmy`, przycisku AJAX (`status.php`) oraz koszyka sesyjnego w `lab4.php`.

Wynik oczekiwany:
Skrypty, atrybut `onclick` oraz próba zamknięcia `<textarea>` nie wykonują kodu JavaScript ani w panelu, ani w sklepie. Polskie znaki diakrytyczne, trzy osadzone filmy YouTube, żądanie AJAX oraz katalog z sesją w `lab4.php` działają bez zakłóceń.

Wynik rzeczywisty:
HTML Purifier usuwa znaczniki `<script>` i atrybut `onclick` przed zapisem do bazy, a `htmlspecialchars()` bezpiecznie wyświetla treść wewnątrz `<textarea>`. Polskie znaki UTF-8, trzy odtwarzacze `<iframe>` na podstronie `filmy`, przycisk AJAX (`PHP działa`) i zapis w `lab4.php` funkcjonują poprawnie.

### 8. Awaria połączenia panelu

Kroki:
Tymczasowa zmiana portu bazy danych w `admin/cfg_admin.php` na błędny (`$dbPort = 3307;`), próba otwarcia `admin/admin.php` oraz jednoczesne otwarcie publicznego `index.php`, sprawdzenie logu błędów PHP, a następnie przywrócenie poprawnego portu `3306`.

Wynik oczekiwany:
Panel administratora zwraca status `500` z ogólnym komunikatem błędu bez ujawniania szczegółów technicznych (szczegóły trafiają do logu serwera), natomiast publiczny odczyt sklepu korzystający z `cfg.php` działa nadal poprawnie (`200`).

Wynik rzeczywisty:
`admin/admin.php` zwraca `500 Internal Server Error` i zapisuje komunikat `SQLSTATE[HY000] [2002] Connection refused` w logu błędów PHP, podczas gdy publiczne podstrony przez `cfg.php` ładują się ze statusem `200 OK`. Po przywróceniu portu `3306` panel wraca do normalnej pracy.