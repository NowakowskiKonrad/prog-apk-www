<?php

declare(strict_types=1);

$projectVersion = 'v1.8';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/contact.php';

uruchomSesje();

/**
 * Sprawdza, czy token resetujący ma format 64 małych znaków szesnastkowych.
 */
function poprawnyFormatTokenu(mixed $rawToken): bool
{
    return is_string($rawToken) && preg_match('/^[a-f0-9]{64}$/', $rawToken) === 1;
}

/**
 * Wyświetla formularz prośby o wysłanie jednorazowego linku resetującego.
 */
function FormularzProsbyOReset(string $email = '', array $bledy = [], ?string $flash = null): void
{
    ?>
    <section>
        <h1>Reset hasła administratora</h1>

        <?php if (is_string($flash) && $flash !== ''): ?>
            <p class="komunikat-sukces" role="status"><?= escHtml($flash) ?></p>
        <?php endif; ?>

        <?php if ($bledy !== []): ?>
            <ul class="blad" role="alert">
                <?php foreach ($bledy as $blad): ?>
                    <li><?= escHtml($blad) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form action="reset_hasla.php" method="post" class="reset-form">
            <input type="hidden" name="akcja" value="przypomnij">
            <input type="hidden" name="csrf_token" value="<?= escHtml(pobierzTokenCsrf('csrf_reset')) ?>">

            <div class="form-group">
                <label for="reset-email">Adres e-mail konta administratora</label>
                <input
                    type="email"
                    id="reset-email"
                    name="email"
                    required
                    maxlength="254"
                    value="<?= escHtml($email) ?>"
                >
            </div>

            <div class="form-group">
                <button type="submit">Wyślij link resetujący</button>
            </div>
        </form>

        <p><a href="admin/admin.php">Wróć do logowania</a></p>
        <p><a href="index.php">Wróć do sklepu</a></p>
    </section>
    <?php
}

/**
 * Wyświetla formularz ustawienia nowego hasła bez parametrów w adresie docelowym POST.
 */
function FormularzNowegoHasla(string $token, array $bledy = []): void
{
    ?>
    <section>
        <h1>Ustaw nowe hasło</h1>

        <?php if ($bledy !== []): ?>
            <ul class="blad" role="alert">
                <?php foreach ($bledy as $blad): ?>
                    <li><?= escHtml($blad) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form action="reset_hasla.php" method="post" class="reset-form">
            <input type="hidden" name="akcja" value="ustaw_haslo">
            <input type="hidden" name="csrf_token" value="<?= escHtml(pobierzTokenCsrf('csrf_reset')) ?>">
            <input type="hidden" name="token" value="<?= escHtml($token) ?>">

            <div class="form-group">
                <label for="nowe-haslo">Nowe hasło (min. 12 znaków, maks. 72 bajty)</label>
                <input type="password" id="nowe-haslo" name="nowe_haslo" required minlength="12">
            </div>

            <div class="form-group">
                <label for="nowe-haslo-powtorz">Powtórz nowe hasło</label>
                <input type="password" id="nowe-haslo-powtorz" name="nowe_haslo_powtorz" required minlength="12">
            </div>

            <div class="form-group">
                <button type="submit">Zapisz nowe hasło</button>
            </div>
        </form>

        <p><a href="admin/admin.php">Wróć do logowania</a></p>
    </section>
    <?php
}

$code = 200;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$flash = $_SESSION['reset_flash'] ?? null;
unset($_SESSION['reset_flash']);

$widok = static fn() => FormularzProsbyOReset('', [], is_string($flash) ? $flash : null);

try {
    require_once __DIR__ . '/cfg_auth.php';

    if ($method === 'POST') {
        if (!sprawdzTokenCsrf('csrf_reset')) {
            $code = 403;
            $widok = static fn() => FormularzProsbyOReset('', ['Brak lub nieprawidłowy token CSRF.']);
        } else {
            $akcja = $_POST['akcja'] ?? '';

            if (!is_string($akcja)) {
                $code = 400;
                $widok = static fn() => FormularzProsbyOReset('', ['Nieprawidłowa akcja formularza.']);
            } elseif ($akcja === 'przypomnij') {
                $wynik = PrzypomnijHaslo($pdoAuth);
                $code = $wynik['code'];
                $widok = static fn() => FormularzProsbyOReset($wynik['email'], $wynik['bledy']);
            } elseif ($akcja === 'ustaw_haslo') {
                $rawToken = $_POST['token'] ?? null;
                $noweHaslo = $_POST['nowe_haslo'] ?? null;
                $powtorzHaslo = $_POST['nowe_haslo_powtorz'] ?? null;

                if (!poprawnyFormatTokenu($rawToken)) {
                    $code = 400;
                    $widok = static fn() => FormularzProsbyOReset(
                        '',
                        ['Link resetujący jest nieprawidłowy, został już użyty lub wygasł.']
                    );
                } else {
                    $bledy = [];

                    if (!is_string($noweHaslo) || !is_string($powtorzHaslo)) {
                        $bledy[] = 'Oba pola hasła muszą być tekstem.';
                    } elseif ($noweHaslo !== $powtorzHaslo) {
                        $bledy[] = 'Podane hasła nie są identyczne.';
                    } elseif (mb_strlen($noweHaslo, 'UTF-8') < 12 || strlen($noweHaslo) > 72) {
                        $bledy[] = 'Hasło musi mieć co najmniej 12 znaków i najwyżej 72 bajty UTF-8.';
                    }

                    if ($bledy !== []) {
                        $code = 400;
                        $widok = static fn() => FormularzNowegoHasla($rawToken, $bledy);
                    } else {
                        $nowyHash = password_hash($noweHaslo, PASSWORD_DEFAULT);
                        $tokenHash = hash('sha256', $rawToken);

                        // Jednorazowe użycie zapewnia pojedynczy atomowy UPDATE:
                        // sprawdza skrót tokenu i ważność w UTC, ustawia nowe hasło,
                        // czyści pola resetu oraz zwiększa session_version.
                        $stmt = $pdoAuth->prepare(
                            'UPDATE admin_accounts
                             SET password_hash = :password_hash,
                                 reset_token_hash = NULL,
                                 reset_expires_at = NULL,
                                 session_version = session_version + 1
                             WHERE reset_token_hash = :token_hash
                                 AND reset_expires_at > UTC_TIMESTAMP()'
                        );
                        $stmt->execute([
                            ':password_hash' => $nowyHash,
                            ':token_hash' => $tokenHash,
                        ]);

                        if ($stmt->rowCount() !== 1) {
                            $code = 400;
                            $widok = static fn() => FormularzProsbyOReset(
                                '',
                                ['Link resetujący jest nieprawidłowy, został już użyty lub wygasł.']
                            );
                        } else {
                            $_SESSION['admin_flash'] = 'Hasło zostało zmienione. Zaloguj się nowym hasłem.';
                            header('Location: admin/admin.php', true, 303);
                            exit;
                        }
                    }
                }
            } else {
                $code = 400;
                $widok = static fn() => FormularzProsbyOReset('', ['Nieprawidłowa akcja formularza.']);
            }
        }
    } elseif ($method === 'GET' && array_key_exists('token', $_GET)) {
        $rawToken = $_GET['token'];

        if (!poprawnyFormatTokenu($rawToken)) {
            $code = 400;
            $widok = static fn() => FormularzProsbyOReset(
                '',
                ['Link resetujący jest nieprawidłowy, został już użyty lub wygasł.']
            );
        } else {
            // Samo otwarcie linku metodą GET nie zużywa kodu, aby wstępne pobranie
            // przez klienta poczty lub przeglądarkę nie unieważniło tokenu przed POST.
            $stmt = $pdoAuth->prepare(
                'SELECT id
                 FROM admin_accounts
                 WHERE reset_token_hash = :token_hash
                     AND reset_expires_at > UTC_TIMESTAMP()
                 LIMIT 1'
            );
            $stmt->execute([':token_hash' => hash('sha256', $rawToken)]);

            if ($stmt->fetch(PDO::FETCH_ASSOC) === false) {
                $code = 400;
                $widok = static fn() => FormularzProsbyOReset(
                    '',
                    ['Link resetujący jest nieprawidłowy, został już użyty lub wygasł.']
                );
            } else {
                $widok = static fn() => FormularzNowegoHasla($rawToken);
            }
        }
    }
} catch (Throwable $e) {
    error_log('[CMS Reset Password Error] ' . $e->getMessage());
    $code = 500;
    $widok = static function (): void {
        ?>
        <section>
            <h1>500 - Błąd serwera</h1>
            <p>Wystąpił problem podczas przetwarzania żądania. Spróbuj ponownie później.</p>
            <p><a href="index.php">Wróć do sklepu</a></p>
        </section>
        <?php
    };
}

ob_start();
$widok();
$body = ob_get_clean();

http_response_code($code);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset hasła</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <main class="container">
        <?= $body ?>
    </main>
    <footer>
        <p>Panel CMS <?= escHtml($projectVersion) ?></p>
    </footer>
</body>
</html>