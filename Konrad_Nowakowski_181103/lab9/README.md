## Lab 9 — Jakość i czytelność kodu CMS

Wersja: v1.8

### Uruchomienie projektu z czystej kopii

1. Zainstaluj zależności PHP (wymaga obecności `composer.json` i `composer.lock`):

```sh
composer install
```

2. Skonfiguruj i uruchom Apache (lub `make server-run`), bazę MariaDB/MySQL na odrębnej kopii bazy testowej (`moja_strona`) oraz Mailpit (`127.0.0.1:1025`, podgląd: `http://127.0.0.1:8025`).

3. Odtwórz schemat, dane testowe i tabelę kont administratorów:

```sh
mysql -u root -p < sql/schema.sql
mysql -u root -p < sql/seed.sql
mysql -u root -p < sql/08_admin.sql
```

4. Utwórz użytkowników bazy (`cms_reader`, `cms_admin`, `cms_auth`) z minimalnymi uprawnieniami jak w lab8 oraz dodaj konto administratora w `admin_accounts` z hasłem zahaszowanym przez `password_hash(..., PASSWORD_DEFAULT)`.

5. Skopiuj pliki przykładowe do plików lokalnych (wykluczonych w `.gitignore`) i dostosuj hasła oraz `$mailBaseUrl` (np. `http://localhost/lab9` dla XAMPP lub `http://localhost:8000` dla wbudowanego serwera PHP):

```sh
cp cfg.example.php cfg.php
cp cfg_auth.example.php cfg_auth.php
cp cfg_mail.example.php cfg_mail.php
cp admin/cfg_admin.example.php admin/cfg_admin.php
```


## Odpowiedzialność plików

- Widoki publiczne i nawigacja: index.php (router i szablon strony głównej oraz podstron), showpage.php (PokazPodstrone), lab4.php (katalog produktów z filtrem GET i sesją), includes/produkty.php (dane katalogu), status.php (endpoint AJAX), css/style.css, `js/main.js`, js/lab3.js.
- Dostęp do bazy (PDO): `cfg.php` (połączenie publiczne cms_reader do odczytu page_list), admin/cfg_admin.php (cms_admin do CRUD na page_list), cfg_auth.php (cms_auth do admin_accounts).
- Panel administracyjny i autoryzacja: `admin/admin.php` (logowanie, wylogowanie, CRUD podstron, HTML Purifier, sprawdzanie session_version), reset_hasla.php (prośba o reset i ustawienie nowego hasła jednym atomowym UPDATE).
- Wysyłka poczty i formularz kontaktowy: cfg_mail.php (parametry SMTP, From, To, adres bazowy), `contact.php` (walidacja, wysyłka przez SMTP, formularz kontaktu i obsługa prośby o reset).
- Wspólne funkcje pomocnicze: `includes/helpers.php` (uruchomSesje, escHtml, pobierzTokenCsrf, sprawdzTokenCsrf).

## Zakres i uzasadnienie refaktoryzacji

- Standard PHP-FIG i PHPDoc: ujednolicono wcięcia (4 spacje, bez tabulatorów), odstępy, jedną instrukcję w wierszu oraz otwierającą klamrę w nowej linii w zmienianych plikach. Kluczowe funkcje otrzymały komentarze `/** */` z opisem wejścia, wyniku i skutków ubocznych (PokazPodstrone, walidujFormularzKontaktowy, WyslijMailSmtp, WyslijMailKontakt, PokazKontakt, PrzypomnijHaslo, czyZalogowany, uwierzytelnijAdmina, wyczyscSesjeAdmina oraz helpery).
- Wydzielenie walidacji kontaktu w contact.php: sprawdzanie pól email, temat i tresc przeniesiono do `walidujFormularzKontaktowy()`, a WyslijMailKontakt korzysta z jej wyniku do zwrotu błędu 400 albo wysyłki poczty. Wspólna funkcja czyPoprawnyEmail usunęła duplikację walidacji adresu między kontaktem a przypomnieniem hasła.
- Stan logowania w panelu admin/admin.php: weryfikacja zalogowania i zgodności session_version była już wydzielona od labu 8 w funkcji `czyZalogowany()` (wywoływanej przed chronionymi widokami i zapisami; wyczyscSesjeAdmina nie usuwa ostatni_wybor). W zamian usunięto dwie inne duplikacje i niejasności: przeniesiono wspólne funkcje sesji, escapingu i CSRF z czterech plików do includes/helpers.php oraz wydzielono uwierzytelnijAdmina z obsługi POST (usuwając martwą zmienną zalogowano).
- Poprawki błędów w osobnym commicie: poprawiono literówki w `js/main.js` (aria-pressed zamiast aria-[ressed, warunek cards.length === 0 zamiast !cards.length === 0, zmienna --focus-ring zamiast --focur-ring) oraz niepoprawny zapis border z przecinkami w css/style.css.

## Przepływ danych dla czterech żądań

- Odczyt podstrony: żądanie `GET index.php?idp=filmy` (pusty lub brakujący parametr idp kieruje na glowna). Pole wejściowe idp jest sprawdzane pod kątem typu tekstowego i wzorca `/^[a-z0-9-]{1,20}$/` w index.php i ponownie w PokazPodstrone. Baza wykonuje parametryzowany SELECT z page_list dla alias = :alias i status = 1 z LIMIT 1 (użytkownik cms_reader) oraz osobny SELECT dla menu. Sukces zwraca 200 i treść strony z escapowanym tytułem i linkami; brak strony, szkic lub błędny alias daje 404; błąd bazy daje 500.
- Zapis edycji w CMS: żądanie `POST admin/admin.php` z akcją edytuj. Pola wejściowe to csrf_token, akcja, id, page_title, page_content oraz opcjonalny checkbox status. Kolejno sprawdzane są CSRF, czyZalogowany wraz z session_version, poprawność id (liczba całkowita od 1), istnienie rekordu, walidujDaneStrony (tytuł 1-255 znaków UTF-8, status 0 lub 1, treść oczyszczona przez HTML Purifier do 60 000 bajtów UTF-8) i blokada wyłączenia strony glowna. Po walidacji wykonywany jest parametryzowany UPDATE na page_list przez cms_admin. Sukces ustawia komunikat flash i przekierowuje 303 na listę w panelu (GET 200); błędy zwracają 403 (CSRF lub brak sesji), 400 (nieprawidłowe id lub dane), 404 (brak rekordu), 409 (wyłączenie glowna) albo 500 (błąd bazy).
- Wysyłka formularza kontaktowego: żądanie `POST index.php?idp=kontakt` z polami csrf_token, email, temat i tresc. Kod sprawdza CSRF, limit 30 sekund w sesji oraz walidujFormularzKontaktowy (e-mail do 254 bajtów bez znaków nowej linii, temat 3-120 znaków UTF-8 bez znaków nowej linii, treść 10-2000 znaków UTF-8). Następnie WyslijMailSmtp wysyła wiadomość tekstową UTF-8 przez SMTP z cfg_mail.php (From i To z konfiguracji, adres klienta wyłącznie w Reply-To). Sukces zapisuje czas wysyłki oraz flash i zwraca przekierowanie 303 na stronę kontaktu; błędy to 403 (CSRF), 429 (zbyt szybka ponowna próba), 400 (walidacja z zachowanymi i zakodowanymi polami) oraz 503 (niedostępny serwer SMTP).
- Ustawienie nowego hasła: żądanie `POST reset_hasla.php` z akcją ustaw_haslo (wcześniejsze wejście GET z tokenem nie zużywa kodu, żeby wstępne pobieranie przez przeglądarkę lub skanery poczty nie unieważniło jednorazowego linku). Pola wejściowe to csrf_token, akcja, token, nowe_haslo oraz nowe_haslo_powtorz. Walidacja obejmuje CSRF, format tokenu (64 małe znaki hex), zgodność obu haseł i długość (co najmniej 12 znaków UTF-8, najwyżej 72 bajty). W bazie wykonywany jest jeden atomowy `UPDATE admin_accounts` ustawiający nowy hash hasła, czyszczący pola resetu do NULL i zwiększający session_version przy warunku zgodności skrótu tokenu i terminu ważności późniejszego niż UTC_TIMESTAMP(). Sukces (rowCount równe 1) daje flash dla panelu i przekierowanie 303 do logowania; błędy zwracają 403 (CSRF), 400 (niepoprawny, zużyty lub wygasły token albo błędne hasło) albo 500 (błąd bazy).

## Analiza zapytań SQL i użycia LIMIT

- Pobranie opublikowanej strony po aliasie (showpage.php): `SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1`. Zapytanie zwraca 0 lub 1 wiersz. Jednoznaczność zapewnia unikalny indeks na kolumnie alias przy porównaniu równościowym, a LIMIT 1 dodatkowo ogranicza odczyt do jednego rekordu.
- Lista stron w menu (index.php): `SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id ASC`. Zapytanie zwraca od 0 do liczby wszystkich opublikowanych stron. Celowo nie zawiera LIMIT, żeby w nawigacji wyświetliły się wszystkie opublikowane pozycje w stałej kolejności rosnącego id.
- Zapis edycji i usunięcie podstrony po id (admin/admin.php): `UPDATE page_list SET page_title = :page_title, page_content = :page_content, status = :status WHERE id = :id` oraz `DELETE FROM page_list WHERE id = :id`. Każde z zapytań modyfikuje 0 lub 1 wiersz, ponieważ warunek WHERE filtruje po kluczu głównym id.
- Wynik EXPLAIN (symulacja na podstawie schematu sql/schema.sql): dla zapytania `EXPLAIN SELECT id, page_title, page_content FROM page_list WHERE alias = 'filmy' AND status = 1 LIMIT 1` w MariaDB/MySQL (InnoDB) kolumna key przyjmuje wartość alias (indeks utworzony przez UNIQUE (alias)), a type wartość const. Oznacza to bezpośredni odczyt co najwyżej jednego wiersza z indeksu zamiast pełnego skanowania całej tabeli.

## Wyniki prób przed i po zmianach (symulacja)

- Widoki i katalog. Kroki: otwarcie strony głównej, podstrony filmy, nieznanego aliasu, kliknięcie przycisku AJAX (status.php) i zapisanie wyboru produktu w lab4.php. Oczekiwanie: poprawne widoki, style i AJAX, 404 dla nieznanego aliasu oraz działające filtrowanie i sesja w katalogu. Przed zmianami: strona główna i filmy zwracają 200, nieznany alias daje 404, status.php zwraca 200 (PHP działa), lab4.php filtruje i zapamiętuje wybór (wykryto jednak błąd w `js/main.js` blokujący zapis trybu ciemnego przez literówkę aria-[ressed). Po zmianach (v1.8): identyczne kody HTTP i poprawne działanie wszystkich elementów oraz działający tryb ciemny i walidacja kart po osobnym commicie z poprawkami JS/CSS. Przyczyna różnicy: refaktoryzacja nie zmieniła zachowania widoków, a różnica w JS wynika z naprawy wykrytych literówek.
- Edycja i dostęp do CMS. Kroki: zapisanie nowej podstrony jako szkic (status 0), sprawdzenie menu, publikacja (status 1), wylogowanie i ponowne wejście na adres edycji. Oczekiwanie: szkic nie pojawia się w menu do czasu publikacji, a po wylogowaniu adres edycji nie pokazuje formularza. Przed zmianami: zapis szkicu daje POST 303 i GET 200, strona jest ukryta w menu i widoczna dopiero po publikacji; po wylogowaniu `czyZalogowany()` zwraca false i wyświetla się logowanie bez formularza edycji. Po zmianach (v1.8): ten sam przebieg i kody HTTP. Przyczyna różnicy: brak zmian w logice autoryzacji i widoczności szkiców.
- Kontakt i poczta. Kroki: wysłanie poprawnego formularza, odświeżenie F5, zatrzymanie Mailpit i ponowna wysyłka po upływie 30 sekund. Oczekiwanie: poprawne zgłoszenie zwraca 303 i jedną wiadomość w Mailpit, F5 nie ponawia wysyłki, brak Mailpit daje 503. Przed zmianami: poprawne zgłoszenie przechodzi przez WyslijMailKontakt i daje POST 303 oraz GET 200 z jedną wiadomością w Mailpit, F5 wysyła tylko GET, wyłączony Mailpit kończy się kodem 503 (uwaga: w sql/seed.sql strona kontakt zawierała jeszcze stary formularz GET, co przy ponownym imporcie duplikowało formularze na stronie). Po zmianach (v1.8): identyczne kody HTTP i pojedyncza wiadomość w Mailpit; walidacja odbywa się teraz przez `walidujFormularzKontaktowy()`. Przyczyna różnicy: brak różnic w zachowaniu dla użytkownika, czystszy podział funkcji w contact.php.
- Reset hasła i sesja. Kroki: w pierwszym profilu przeglądarki zalogowanie do panelu i zapis wyboru produktu w lab4.php; w drugim profilu reset hasła, ponowne użycie tego samego linku i logowanie nowym hasłem; odświeżenie pierwszego profilu. Oczekiwanie: zużyty link daje 400, nowe hasło loguje, w pierwszym profilu panel traci sesję, ale wybór w katalogu zostaje. Przed zmianami: w przekazanym zrzucie repozytorium plik `reset_hasla.php` był pusty, więc ścieżka resetu nie działała do czasu uzupełnienia kodu z labu 8; pozostałe elementy po stronie panelu (session_version w czyZalogowany i wyczyscSesjeAdmina bez usuwania ostatni_wybor) były gotowe. Po zmianach (v1.8): po wdrożeniu pełnego reset_hasla.php dwukrotne GET nie zużywa tokenu, drugie użycie POST daje 400, nowe hasło loguje do panelu, a w pierwszym profilu odświeżenie czyści wyłącznie sesję administratora przy zachowanym wyborze w lab4.php. Przyczyna różnicy: uzupełnienie brakującego pliku reset_hasla.php.
- Błąd danych przy edycji. Kroki: w zalogowanym panelu otwarcie adresu `admin/admin.php?akcja=edytuj&id=0`. Oczekiwanie: serwer odrzuca id równe 0 kodem 400 bez modyfikacji bazy. Przed zmianami: walidujId odrzuca wartość 0 (min_range wynosi 1), serwer zwraca HTTP 400 i wyświetla listę podstron, treść w page_list pozostaje nietknięta. Po zmianach (v1.8): ten sam kod 400 i brak zmian w bazie. Przyczyna różnicy: brak różnic, zachowano reguły walidacji identyfikatora.
- Start z czystej kopii. Kroki: sklonowanie repozytorium z Git, uruchomienie `composer install`, odtworzenie bazy, kont użytkowników, lokalnych plików konfiguracyjnych i Mailpit zgodnie z README. Oczekiwanie: sklep, panel i wysyłka poczty działają poprawnie z czystej kopii. Przed zmianami: próba nie jest wymagana dla stanu wyjściowego. Po zmianach (v1.8): po odtworzeniu środowiska aplikacja, panel i SMTP działają poprawnie pod warunkiem, że composer.lock jest w repozytorium, lokalne pliki cfg nie są śledzone przez Git, a `jquery-4.0.0.min.js` został przeniesiony poza ignorowany katalog vendor.
