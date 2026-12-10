<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

const LIMIT_WYSYLKI_SEKUNDY = 30;

function escHtml(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pobierzTokenCsrf(string $kluczSesji): string
{
    if (!isset($_SESSION[$kluczSesji]) || !is_string($_SESSION[$kluczSesji])) {
        $_SESSION[$kluczSesji] = bin2hex(random_bytes(32));
    }
    return $_SESSION[$kluczSesji];
}

function sprawdzTokenCsrf(string $kluczSesji): bool
{
    return isset($_SESSION[$kluczSesji],$_POST['csrf_token'])
        && is_string($_SESSION[$kluczSesji])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION[$kluczSesji],$_POST['csrf_token']);
}

function WyslijMailSmtp(string $odbiorca, string $temat, string $tresc, ?string $replyTo = null): bool
{
    require __DIR__ . '/cfg_mail.php';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host        = $mailSmtpHost;
        $mail->Port        = (int)$mailSmtpPort;
        $mail->SMTPAuth    = false;
        $mail->SMTPSecure  = '';
        $mail->SMTPAutoTLS = false;

        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);

        $mail->setFrom($mailFrom,$mailFromName);
        $mail->addAddress($odbiorca);

        if ($replyTo !== null && $replyTo !== '') {
            $mail->addReplyTo($replyTo);
        }

        $mail->Subject = $temat;
        $mail->Body    = $tresc;

        return $mail->send();
    } catch (MailException $e) {
        error_log('[CMS SMTP Error] ' . $e->getMessage());
        return false;
    } catch (Throwable $e) {
        error_log('[CMS Mail Error] ' . $e->getMessage());
        return false;
    }
}

function PokazKontakt(
    array $dane = [],
    array $bledy = [],
    ?string $flash = null,
    ?string $bladSerwera = null
): void {
    $email = isset($dane['email']) && is_string($dane['email']) ?$dane['email'] : '';
    $temat = isset($dane['temat']) && is_string($dane['temat']) ?$dane['temat'] : '';
    $tresc = isset($dane['tresc']) && is_string($dane['tresc']) ?$dane['tresc'] : '';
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

function WyslijMailKontakt(): array
{
    $rawEmail = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $rawTemat = is_string($_POST['temat'] ?? null) ? trim($_POST['temat']) : '';
    $rawTresc = is_string($_POST['tresc'] ?? null) ? trim($_POST['tresc']) : '';

    $przeslane = [
        'email' => $rawEmail,
        'temat' => $rawTemat,
        'tresc' => $rawTresc,
    ];

    if (!sprawdzTokenCsrf('csrf_kontakt')) {
        return [
            'code'        => 403,
            'dane'        => $przeslane,
            'bledy'       => ['Brak lub nieprawidłowy token CSRF.'],
            'bladSerwera' => null,
        ];
    }

    $ostatniaWysylka =$_SESSION['kontakt_ostatnia_wysylka'] ?? 0;
    if (is_int($ostatniaWysylka) && (time() - $ostatniaWysylka) < LIMIT_WYSYLKI_SEKUNDY) {
        return [
            'code'        => 429,
            'dane'        => $przeslane,
            'bledy'       => ['Zbyt szybka ponowna próba. Odczekaj 30 sekund przed wysłaniem kolejnej wiadomości.'],
            'bladSerwera' => null,
        ];
    }

    $bledy = [];

    if (!is_string($_POST['email'] ?? null) || !is_string($_POST['temat'] ?? null) || !is_string($_POST['tresc'] ?? null)) {
        $bledy[] = 'Wszystkie pola formularza muszą być tekstem.';
    }

    if (
        $rawEmail === ''
        || strlen($rawEmail) > 254
        || preg_match('/[\r\n]/', $rawEmail) === 1 || filter_var($rawEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        $bledy[] = 'Podaj poprawny adres e-mail.';
    }

    $dlugoscTematu = mb_strlen($rawTemat, 'UTF-8');
    if ($dlugoscTematu < 3 || $dlugoscTematu > 120 || preg_match('/[\r\n]/', $rawTemat) === 1) {$bledy[] = 'Temat musi mieć od 3 do 120 znaków.';
    }

    $dlugoscTresci = mb_strlen($rawTresc, 'UTF-8');
    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {$bledy[] = 'Treść wiadomości musi mieć od 10 do 2000 znaków.';
    }

    if ($bledy !== []) {
        return [
            'code'        => 400,
            'dane'        => $przeslane,
            'bledy'       => $bledy,
            'bladSerwera' => null,
        ];
    }

    require __DIR__ . '/cfg_mail.php';

    $stalyTematNaglowka = 'Nowe zapytanie z formularza kontaktowego';
    $trescWiadomosci = "Nadawca (Reply-To): {$rawEmail}\n"
        . "Temat klienta: {$rawTemat}\n"
        . "----------------------------------------\n\n"
        . $rawTresc;

    $wyslano = WyslijMailSmtp($mailTo, $stalyTematNaglowka, $trescWiadomosci, $rawEmail);

    if (!$wyslano) {
        return [
            'code'        => 503,
            'dane'        => $przeslane,
            'bledy'       => [],
            'bladSerwera' => 'Usługa pocztowa jest chwilowo niedostępna. Spróbuj ponownie później.',
        ];
    }

    $_SESSION['kontakt_ostatnia_wysylka'] = time();
    $_SESSION['kontakt_flash'] = 'Wiadomość została pomyślnie wysłana.';
    header('Location: index.php?idp=kontakt', true, 303);
    exit;
}

function PrzypomnijHaslo(PDO $pdoAuth): array
{
    $rawEmail = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';

    if (!sprawdzTokenCsrf('csrf_reset')) {
        return [
            'code'  => 403,
            'email' => $rawEmail,
            'bledy' => ['Brak lub nieprawidłowy token CSRF.'],
        ];
    }

    if (
        !is_string($_POST['email'] ?? null)
        || $rawEmail === ''
        || strlen($rawEmail) > 254
        || preg_match('/[\r\n]/', $rawEmail) === 1 || filter_var($rawEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        return [
            'code'  => 400,
            'email' => $rawEmail,
            'bledy' => ['Podaj poprawny adres e-mail.'],
        ];
    }

    $ostatniaProsba = $_SESSION['reset_ostatnia_wysylka'] ?? 0;
    if (is_int($ostatniaProsba) && (time() - $ostatniaProsba) < LIMIT_WYSYLKI_SEKUNDY) {
        return [
            'code'  => 429,
            'email' => $rawEmail,
            'bledy' => ['Zbyt szybka ponowna próba. Odczekaj 30 sekund przed wysłaniem kolejnej prośby.'],
        ];
    }

    $_SESSION['reset_ostatnia_wysylka'] = time();

    $stmt = $pdoAuth->prepare('SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $rawEmail]);
    $konto = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($konto !== false) {$kod = bin2hex(random_bytes(32));
        $kodHash = hash('sha256', $kod);

        $updateStmt = $pdoAuth->prepare( 'UPDATE admin_accounts SET reset_token_hash = :token_hash, reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) WHERE id = :id' );
        $updateStmt->execute([
            ':token_hash' => $kodHash,
            ':id'         => (int) $konto['id'],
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