<?php

declare(strict_types=1);

/**
 * Konfiguruje parametry ciasteczka sesyjnego i uruchamia sesję PHP, jeśli nie jest aktywna.
 *
 * Ustawia flagi HttpOnly, SameSite=Lax oraz Secure przy połączeniu HTTPS.
 *
 * @return void
 */
function uruchomSesje(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Koduje zwykły tekst do bezpiecznego wyświetlenia w HTML (ochrona przed XSS).
 *
 * @param string $text Tekst źródłowy UTF-8.
 *
 * @return string Tekst z zakodowanymi znakami specjalnymi HTML.
 */
function escHtml(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Zwraca token CSRF zapisany w sesji lub generuje nowy, jeśli go brakuje.
 *
 * Skutek uboczny: może zapisać nowy losowy token pod wskazanym kluczem w $_SESSION.
 *
 * @param string $kluczSesji Nazwa klucza w tablicy $_SESSION (np. 'csrf_admin').
 *
 * @return string Szesnastkowy token CSRF (64 znaki).
 */
function pobierzTokenCsrf(string $kluczSesji): string
{
    if (!isset($_SESSION[$kluczSesji]) || !is_string($_SESSION[$kluczSesji])) {
        $_SESSION[$kluczSesji] = bin2hex(random_bytes(32));
    }

    return $_SESSION[$kluczSesji];
}

/**
 * Porównuje token CSRF z żądania POST z wartością zapisaną w sesji.
 *
 * Wykorzystuje hash_equals() do porównania w stałym czasie.
 *
 * @param string $kluczSesji Nazwa klucza tokenu w tablicy $_SESSION.
 *
 * @return bool True, jeśli oba tokeny istnieją, są tekstami i są identyczne.
 */
function sprawdzTokenCsrf(string $kluczSesji): bool
{
    return isset($_SESSION[$kluczSesji], $_POST['csrf_token'])
        && is_string($_SESSION[$kluczSesji])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION[$kluczSesji], $_POST['csrf_token']);
}