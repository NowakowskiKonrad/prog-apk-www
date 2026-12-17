<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/helpers.php';

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

const LIMIT_WYSYLKI_SEKUNDY = 30;

/**
 * Sprawdza, czy przekazana wartość jest poprawnym adresem e-mail bez znaków nowej linii.
 *
 * @param mixed $rawEmail Surowa wartość pola e-mail z formularza POST.
 *
 * @return bool True dla poprawnego adresu tekstowego o długości do 254 bajtów bez znaków \r i \n.
 */
function czyPoprawnyEmail(mixed $rawEmail): bool
{
    if (!is_string($rawEmail)) {
        return false;
    }

    $email = trim($rawEmail);

    return $email !== ''
        && strlen($email) <= 254
        && preg_match('/[\r\n]/', $rawEmail) !== 1
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Waliduje pola formularza kontaktowego bez wykonywania operacji sieciowych i sesyjnych.
 *
 * @param mixed $rawEmail Surowa wartość pola email.
 * @param mixed $rawTemat Surowa wartość pola temat.
 * @param mixed $rawTresc Surowa wartość pola tresc.
 *
 * @return array{dane: array{email: string, temat: string, tresc: string}, bledy: list<string>}
 *         Przycięte dane wejściowe oraz lista komunikatów błędów (pusta przy poprawnych danych).
 */
function walidujFormularzKontaktowy(mixed $rawEmail, mixed $rawTemat, mixed $rawTresc): array
{
    $email = is_string($rawEmail) ? trim($rawEmail) : '';
    $temat = is_string($rawTemat) ? trim($rawTemat) : '';
    $tresc = is_string($rawTresc) ? trim($rawTresc) : '';

    $bledy = [];

    if (!is_string($rawEmail) || !is_string($rawTemat) || !is_string($rawTresc)) {
        $bledy[] = 'Wszystkie pola formularza muszą być tekstem.';
    }

    if (!czyPoprawnyEmail($rawEmail)) {
        $bledy[] = 'Podaj poprawny adres e-mail.';
    }

    $dlugoscTematu = mb_strlen($temat, 'UTF-8');
    if ($dlugoscTematu < 3 || $dlugoscTematu > 120 || preg_match('/[\r\n]/', $temat) === 1) {
        $bledy[] = 'Temat musi mieć od 3 do 120 znaków.';
    }

    $dlugoscTresci = mb_strlen($tresc, 'UTF-8');
    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        $bledy[] = 'Treść wiadomości musi mieć od 10 do 2000 znaków.';
    }

    return [
        'dane' => [
            'email' => $email,
            'temat' => $temat,
            'tresc' => $tresc,
        ],
        'bledy' => $bledy,
    ];
}

/**
 * Wysyła wiadomość tekstową UTF-8 przez serwer SMTP skonfigurowany w cfg_mail.php.
 *
 * Nadawca (From) pochodzi z konfiguracji; adres klienta przekazywany jest wyłącznie jako Reply-To.
 * Skutek uboczny: wysyłka wiadomości przez SMTP lub zapis komunikatu technicznego przez error_log().
 *
 * @param string      $odbiorca Docelowy adres e-mail.
 * @param string      $temat    Stały lub systemowy temat nagłówka wiadomości.
 * @param string      $tresc    Treść wiadomości w formacie plain text (UTF-8).
 * @param string|null $replyTo  Opcjonalny zwalidowany adres Reply-To.
 *
 * @return bool True po poprawnym wysłaniu wiadomości; false w razie błędu SMTP.
 */
function WyslijMailSmtp(string $odbiorca, string $temat, string $tresc, ?string $replyTo = null): bool
{
    require __DIR__ . '/cfg_mail.php';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $mailSmtpHost;
        $mail->Port = (int) $mailSmtpPort;
        $mail->SMTPAuth = false;
        $mail->SMTPSecure = '';
        $mail->SMTPAutoTLS = false;

        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);

        $mail->setFrom($mailFrom, $mailFromName);
        $mail->addAddress($odbiorca);

        if ($replyTo !== null && $replyTo !== '') {
            $mail->addReplyTo($replyTo);
        }

        $mail->Subject = $temat;
        $mail->Body = $tresc;

        return $mail->send();
    } catch (MailException $e) {
        error_log('[CMS SMTP Error] ' . $e->getMessage());
        return false;
    } catch (Throwable $e) {
        error_log('[CMS Mail Error] ' . $e->getMessage());
        return false;
    }
}

/**
 * Renderuje formularz kontaktowy wraz z komunikatami błędów lub potwierdzeniem wysyłki.
 *
 * Wszystkie dane dynamiczne są kodowane funkcją escHtml() przed wypisaniem w HTML.
 *
 * @param array<string, mixed> $dane        Wartości pól do ponownego uzupełnienia (email, temat, tresc).
 * @param list<string>         $bledy       Lista błędów walidacji lub CSRF/limitów.
 * @param string|null          $flash       Jednorazowy komunikat sukcesu z sesji.
 * @param string|null          $bladSerwera Ogólny komunikat w razie awarii usługi SMTP.
 *
 * @return void
 */
function PokazKontakt(
    array $dane = [],
    array $bledy = [],
    ?string $flash = null,
    ?string $bladSerwera = null
): void {
    $email = isset($dane['email']) && is_string($dane['email']) ? $dane['email'] : '';
    $temat = isset($dane['temat']) && is_string($dane['temat']) ? $dane['temat'] : '';
    $tresc = isset($dane['tresc']) && is_string($dane['tresc']) ? $dane['tresc'] : '';
    ?>
    <section aria-labelledby="naglowek-formularz-kontaktowy">
        <h2 id="naglowek-formularz-kontaktowy">Formularz kontaktowy</h2>

        <?php if (is_string($flash) && $flash !== ''): ?>
            <p class="komunikat-sukces" role="status"><?= escHtml($flash) ?></p>
        <?php endif; ?>

        <?php if (is_string($bladSerwera) && $bladSerwera !== ''): ?>
            <p class="blad" role="alert"><?= escHtml($bladSerwera) ?></p>
        <?php endif; ?>

        <?php if ($bledy !== []): ?>
            <ul class="blad" role="alert">
                <?php foreach ($bledy as $blad): ?>
                    <li><?= escHtml($blad) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form action="index.php?idp=kontakt" method="post" class="contact-form">
            <input type="hidden" name="csrf_token" value="<?= escHtml(pobierzTokenCsrf('csrf_kontakt')) ?>">

            <div class="form-group">
                <label for="kontakt-email">Adres e-mail *</label>
                <input
                    type="email"
                    id="kontakt-email"
                    name="email"
                    class="contact-input"
                    required
                    maxlength="254"
                    value="<?= escHtml($email) ?>"
                >
            </div>

            <div class="form-group">
                <label for="kontakt-temat">Temat wiadomości (3-120 znaków) *</label>
                <input
                    type="text"
                    id="kontakt-temat"
                    name="temat"
                    class="contact-input"
                    required
                    minlength="3"
                    maxlength="120"
                    value="<?= escHtml($temat) ?>"
                >
            </div>

            <div class="form-group">
                <label for="kontakt-tresc">Treść wiadomości (10-2000 znaków) *</label>
                <textarea
                    id="kontakt-tresc"
                    name="tresc"
                    class="contact-textarea"
                    rows="6"
                    required
                    minlength="10"
                    maxlength="2000"
                ><?= escHtml($tresc) ?></textarea>
            </div>

            <div class="form-group">
                <button type="submit" class="contact-submit">Wyślij wiadomość</button>
            </div>
        </form>
    </section>
    <?php
}

/**
 * Obsługuje żądanie POST z formularza kontaktowego.
 *
 * Weryfikuje token CSRF (403), limit czasu w sesji (429), dane przez walidujFormularzKontaktowy() (400)
 * i wysyła wiadomość przez SMTP (503 przy błędzie).
 * Skutek uboczny: wysyłka poczty, zapis znacznika czasu oraz flash w sesji i przekierowanie 303 przy sukcesie.
 *
 * @return array{code: int, dane: array{email: string, temat: string, tresc: string}, bledy: list<string>, bladSerwera: string|null}
 *         Stan odpowiedzi zwracany wyłącznie w przypadku błędu (sukces kończy się przekierowaniem 303).
 */
function WyslijMailKontakt(): array
{
    $rawEmail = $_POST['email'] ?? null;
    $rawTemat = $_POST['temat'] ?? null;
    $rawTresc = $_POST['tresc'] ?? null;

    $przeslane = [
        'email' => is_string($rawEmail) ? trim($rawEmail) : '',
        'temat' => is_string($rawTemat) ? trim($rawTemat) : '',
        'tresc' => is_string($rawTresc) ? trim($rawTresc) : '',
    ];

    if (!sprawdzTokenCsrf('csrf_kontakt')) {
        return [
            'code' => 403,
            'dane' => $przeslane,
            'bledy' => ['Brak lub nieprawidłowy token CSRF.'],
            'bladSerwera' => null,
        ];
    }

    $ostatniaWysylka = $_SESSION['kontakt_ostatnia_wysylka'] ?? 0;
    if (is_int($ostatniaWysylka) && (time() - $ostatniaWysylka) < LIMIT_WYSYLKI_SEKUNDY) {
        return [
            'code' => 429,
            'dane' => $przeslane,
            'bledy' => ['Zbyt szybka ponowna próba. Odczekaj 30 sekund przed wysłaniem kolejnej wiadomości.'],
            'bladSerwera' => null,
        ];
    }

    $wynikWalidacji = walidujFormularzKontaktowy($rawEmail, $rawTemat, $rawTresc);
    $dane = $wynikWalidacji['dane'];
    $bledy = $wynikWalidacji['bledy'];

    if ($bledy !== []) {
        return [
            'code' => 400,
            'dane' => $dane,
            'bledy' => $bledy,
            'bladSerwera' => null,
        ];
    }

    require __DIR__ . '/cfg_mail.php';

    $stalyTematNaglowka = 'Nowe zapytanie z formularza kontaktowego';
    $trescWiadomosci = "Nadawca (Reply-To): {$dane['email']}\n"
        . "Temat klienta: {$dane['temat']}\n"
        . "----------------------------------------\n\n"
        . $dane['tresc'];

    $wyslano = WyslijMailSmtp($mailTo, $stalyTematNaglowka, $trescWiadomosci, $dane['email']);

    if (!$wyslano) {
        return [
            'code' => 503,
            'dane' => $dane,
            'bledy' => [],
            'bladSerwera' => 'Usługa pocztowa jest chwilowo niedostępna. Spróbuj ponownie później.',
        ];
    }

    $_SESSION['kontakt_ostatnia_wysylka'] = time();
    $_SESSION['kontakt_flash'] = 'Wiadomość została pomyślnie wysłana.';
    header('Location: index.php?idp=kontakt', true, 303);
    exit;
}

/**
 * Obsługuje żądanie wysłania jednorazowego linku resetującego hasło administratora.
 *
 * Skutek uboczny: zapisuje skrót SHA-256 tokenu i czas wygaśnięcia (+15 min UTC) w admin_accounts,
 * wysyła wiadomość e-mail (jeśli konto istnieje), ustawia neutralny komunikat flash i przekierowuje 303.
 *
 * @param PDO $pdoAuth Połączenie PDO z bazą kont administratorów (SELECT, UPDATE na admin_accounts).
 *
 * @return array{code: int, email: string, bledy: list<string>}
 *         Stan odpowiedzi zwracany przy błędzie CSRF (403), walidacji (400) lub limitu czasu (429).
 */
function PrzypomnijHaslo(PDO $pdoAuth): array
{
    $rawEmail = $_POST['email'] ?? null;
    $email = is_string($rawEmail) ? trim($rawEmail) : '';

    if (!sprawdzTokenCsrf('csrf_reset')) {
        return [
            'code' => 403,
            'email' => $email,
            'bledy' => ['Brak lub nieprawidłowy token CSRF.'],
        ];
    }

    if (!czyPoprawnyEmail($rawEmail)) {
        return [
            'code' => 400,
            'email' => $email,
            'bledy' => ['Podaj poprawny adres e-mail.'],
        ];
    }

    $ostatniaProsba = $_SESSION['reset_ostatnia_wysylka'] ?? 0;
    if (is_int($ostatniaProsba) && (time() - $ostatniaProsba) < LIMIT_WYSYLKI_SEKUNDY) {
        return [
            'code' => 429,
            'email' => $email,
            'bledy' => ['Zbyt szybka ponowna próba. Odczekaj 30 sekund przed wysłaniem kolejnej prośby.'],
        ];
    }

    $_SESSION['reset_ostatnia_wysylka'] = time();

    $stmt = $pdoAuth->prepare('SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $konto = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($konto !== false) {
        $kod = bin2hex(random_bytes(32));
        $kodHash = hash('sha256', $kod);

        $updateStmt = $pdoAuth->prepare(
            'UPDATE admin_accounts
             SET reset_token_hash = :token_hash,
                 reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
             WHERE id = :id'
        );
        $updateStmt->execute([
            ':token_hash' => $kodHash,
            ':id' => (int) $konto['id'],
        ]);

        require __DIR__ . '/cfg_mail.php';

        $linkResetu = rtrim($mailBaseUrl, '/') . '/reset_hasla.php?token=' . $kod;
        $trescMaila = "Otrzymaliśmy prośbę o ustawienie nowego hasła do panelu administratora.\n\n"
            . "Aby ustawić nowe hasło, otwórz poniższy jednorazowy link (ważny przez 15 minut):\n"
            . $linkResetu . "\n\n"
            . "Jeśli to nie Ty wysłałeś prośbę, zignoruj tę wiadomość.";

        WyslijMailSmtp((string) $konto['email'], 'Reset hasła do panelu CMS', $trescMaila, null);
    }

    $_SESSION['reset_flash'] = 'Jeśli adres należy do konta, sprawdź skrzynkę';
    header('Location: reset_hasla.php', true, 303);
    exit;
}