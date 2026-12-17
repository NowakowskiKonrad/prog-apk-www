<?php

declare(strict_types=1);

$projectVersion = 'v1.8';

const AKCJE_GET = ['lista', 'dodaj', 'edytuj', 'usun'];
const AKCJE_POST = ['logowanie', 'wylogowanie', 'dodaj', 'edytuj', 'usun'];

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../vendor/autoload.php';

uruchomSesje();

/**
 * Usuwa wyłącznie dane sesji administratora, nie naruszając wyboru produktu w lab4.php.
 *
 * @return void
 */
function wyczyscSesjeAdmina(): void
{
    unset(
        $_SESSION['admin_zalogowany'],
        $_SESSION['admin_id'],
        $_SESSION['admin_session_version'],
        $_SESSION['csrf_admin']
    );
}

/**
 * Sprawdza stan zalogowania administratora oraz zgodność session_version z bazą danych.
 *
 * Skutek uboczny: czyści klucze sesji panelu (przez wyczyscSesjeAdmina()), gdy dane sesji są
 * niepełne, konto nie istnieje albo wersja sesji została zwiększona np. po resecie hasła.
 *
 * @param PDO $pdoAuth Połączenie PDO z tabelą admin_accounts.
 *
 * @return bool True, jeśli administrator ma aktywną i zgodną wersyjnie sesję.
 */
function czyZalogowany(PDO $pdoAuth): bool
{
    if (($_SESSION['admin_zalogowany'] ?? false) !== true) {
        return false;
    }

    $adminId = $_SESSION['admin_id'] ?? null;
    $sessionVersion = $_SESSION['admin_session_version'] ?? null;

    if (!is_int($adminId) || $adminId < 1 || !is_int($sessionVersion) || $sessionVersion < 1) {
        wyczyscSesjeAdmina();
        return false;
    }

    $stmt = $pdoAuth->prepare('SELECT session_version FROM admin_accounts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $adminId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row === false || (int) $row['session_version'] !== $sessionVersion) {
        wyczyscSesjeAdmina();
        return false;
    }

    return true;
}

/**
 * Weryfikuje login i hasło administratora względem tabeli admin_accounts.
 *
 * Nie modyfikuje stanu sesji — zwraca wyłącznie dane potrzebne do jej utworzenia.
 *
 * @param PDO   $pdoAuth Połączenie PDO z tabelą admin_accounts.
 * @param mixed $login   Surowa wartość pola login z żądania POST.
 * @param mixed $haslo   Surowa wartość pola haslo z żądania POST.
 *
 * @return array{id: int, session_version: int}|null Dane sesyjne konta lub null przy błędnych poświadczeniach.
 */
function uwierzytelnijAdmina(PDO $pdoAuth, mixed $login, mixed $haslo): ?array
{
    if (!is_string($login) || !is_string($haslo)) {
        return null;
    }

    $cleanLogin = trim($login);
    if ($cleanLogin === '') {
        return null;
    }

    $stmtAuth = $pdoAuth->prepare(
        'SELECT id, login, password_hash, session_version
         FROM admin_accounts
         WHERE login = :login
         LIMIT 1'
    );
    $stmtAuth->execute([':login' => $cleanLogin]);
    $konto = $stmtAuth->fetch(PDO::FETCH_ASSOC);

    if ($konto === false || !password_verify($haslo, (string) $konto['password_hash'])) {
        return null;
    }

    return [
        'id' => (int) $konto['id'],
        'session_version' => (int) $konto['session_version'],
    ];
}

function walidujId(mixed $raw): ?int
{
    if (!is_string($raw) || !ctype_digit($raw)) {
        return null;
    }
    $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function OczyscHtml(string $rawHtml): string
{
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Core.Encoding', 'UTF-8');
    $config->set('Cache.DefinitionImpl', null);
    $config->set('Attr.EnableID', true);
    $config->set('Attr.AllowedFrameTargets', ['_blank']);
    $config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%^https://www\.youtube\.com/embed/[a-zA-Z0-9_-]{11}(\?.*)?$%');
    $config->set(
        'HTML.Allowed',
        'h1[id|class],h2[id|class],h3[id|class],p[id|class],br,hr,div[id|class],span[id|class],'
        . 'strong,b,em,i,ul[class],ol[class],li[class],'
        . 'a[href|title|target|rel|class],img[src|alt|width|height|class],'
        . 'table[class],caption,thead,tbody,tr,th[scope],td,'
        . 'iframe[src|title|width|height|class],'
        . 'section[id|class],article[id|class]'
    );

    $def = $config->getHTMLDefinition(true);
    $def->addElement('section', 'Block', 'Flow', 'Common');
    $def->addElement('article', 'Block', 'Flow', 'Common');

    return (new HTMLPurifier($config))->purify($rawHtml);
}

function walidujDaneStrony(array $post, bool $czyNowa): array
{
    $bledy = [];
    $dane = ['alias' => '', 'page_title' => '', 'page_content' => '', 'status' => 0];

    if ($czyNowa) {
        $alias = $post['alias'] ?? null;
        if (!is_string($alias) || preg_match('/^[a-z0-9-]{1,20}$/', $alias) !== 1) {
            $bledy[] = 'Alias musi mieć 1-20 małych liter a-z, cyfr lub łączników.';
        } else {
            $dane['alias'] = $alias;
        }
    }

    $tytul = $post['page_title'] ?? null;
    if (!is_string($tytul)) {
        $bledy[] = 'Tytuł musi być tekstem.';
    } else {
        $tytul = trim($tytul);
        $len = mb_strlen($tytul, 'UTF-8');
        if ($len < 1 || $len > 255) {
            $bledy[] = 'Tytuł po przycięciu musi mieć 1-255 znaków.';
        } else {
            $dane['page_title'] = $tytul;
        }
    }

    if (!array_key_exists('status', $post)) {
        $dane['status'] = 0;
    } elseif ($post['status'] === '1') {
        $dane['status'] = 1;
    } else {
        $bledy[] = 'Nieprawidłowa wartość pola status.';
    }

    $tresc = $post['page_content'] ?? null;
    if (!is_string($tresc)) {
        $bledy[] = 'Treść musi być tekstem.';
    } else {
        $czysta = OczyscHtml($tresc);
        if (trim($czysta) === '') {
            $bledy[] = 'Treść po oczyszczeniu HTML nie może być pusta.';
        } elseif (strlen($czysta) > 60000) {
            $bledy[] = 'Treść nie może przekraczać 60 000 bajtów UTF-8.';
        } else {
            $dane['page_content'] = $czysta;
        }
    }

    return [$bledy, $dane];
}

function pobierzRekord(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row !== false ? $row : null;
}

function FormularzLogowania(string $blad = '', string $login = ''): void
{
    ?>
    <section>
        <h1>Logowanie do panelu CMS</h1>
        <?php if ($blad !== ''): ?>
            <p class="blad" role="alert"><?= escHtml($blad) ?></p>
        <?php endif; ?>

        <form action="admin.php" method="post" class="admin-form">
            <input type="hidden" name="akcja" value="logowanie">
            <input type="hidden" name="csrf_token" value="<?= escHtml(pobierzTokenCsrf('csrf_admin')()) ?>">

            <div class="form-group">
                <label for="login">Login</label>
                <input type="text" id="login" name="login" required value="<?= escHtml($login) ?>">
            </div>
            <div class="form-group">
                <label for="haslo">Hasło</label>
                <input type="password" id="haslo" name="haslo" required>
            </div>
            <div class="form-group">
                <button type="submit">Zaloguj</button>
            </div>
        </form>
        <p><a href="../reset_hasla.php">Nie pamiętam hasła</a></p>
        <p><a href="../index.php">Wróć do sklepu</a></p>
    </section>
    <?php
}

function FormularzPodstrony(string $tryb, array $dane, array $bledy = []): void
{
    $edycja = ($tryb === 'edytuj');
    ?>
    <section>
        <h1><?= $edycja ? 'Edytuj podstronę' : 'Nowa podstrona' ?></h1>
        <p><a href="admin.php">Wróć do listy</a></p>

        <?php if ($bledy !== []): ?>
            <ul class="blad" role="alert">
                <?php foreach ($bledy as $b): ?>
                    <li><?= escHtml($b) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form action="admin.php" method="post" class="admin-form">
            <input type="hidden" name="akcja" value="<?= $edycja ? 'edytuj' : 'dodaj' ?>">
            <input type="hidden" name="csrf_token" value="<?= escHtml(pobierzTokenCsrf('csrf_admin')()) ?>">
            <?php if ($edycja): ?>
                <input type="hidden" name="id" value="<?= (int) $dane['id'] ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="alias">Alias</label>
                <?php if ($edycja): ?>
                    <input type="text" id="alias" value="<?= escHtml((string) $dane['alias']) ?>" readonly>
                <?php else: ?>
                    <input type="text" id="alias" name="alias" required maxlength="20" pattern="[a-z0-9-]{1,20}"
                           value="<?= escHtml((string) ($dane['alias'] ?? '')) ?>">
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="page_title">Tytuł</label>
                <input type="text" id="page_title" name="page_title" required maxlength="255"
                       value="<?= escHtml((string) ($dane['page_title'] ?? '')) ?>">
            </div>

            <div class="form-group">
                <label for="page_content">Treść HTML</label>
                <textarea id="page_content" name="page_content" rows="12" required><?= escHtml((string) ($dane['page_content'] ?? '')) ?></textarea>
            </div>

            <div class="form-group">
                <label for="status">
                    <input type="checkbox" id="status" name="status" value="1"
                        <?= ((int) ($dane['status'] ?? 0)) === 1 ? 'checked' : '' ?>>
                    Opublikowana
                </label>
            </div>

            <div class="form-group">
                <button type="submit">Zapisz</button>
            </div>
        </form>
    </section>
    <?php
}

function ListaPodstron(PDO $pdo): void
{
    $stmt = $pdo->prepare('SELECT id, alias, page_title, status FROM page_list ORDER BY id ASC');
    $stmt->execute();
    ?>
    <section>
        <h1>Lista podstron</h1>
        <nav>
            <a href="admin.php?akcja=dodaj">Nowa podstrona</a>
            <a href="../index.php">Wróć do sklepu</a>
            <form action="admin.php" method="post" class="admin-form inline-form">
                <input type="hidden" name="akcja" value="wylogowanie">
                <input type="hidden" name="csrf_token" value="<?= escHtml(pobierzTokenCsrf('csrf_admin')()) ?>">
                <button type="submit">Wyloguj</button>
            </form>
        </nav>

        <table class="admin-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Alias</th>
                    <th>Tytuł</th>
                    <th>Status</th>
                    <th>Akcje</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $stmt->fetch(PDO::FETCH_ASSOC)): ?>
                    <tr>
                        <td><?= (int) $row['id'] ?></td>
                        <td><?= escHtml((string) $row['alias']) ?></td>
                        <td><?= escHtml((string) $row['page_title']) ?></td>
                        <td><?= ((int) $row['status']) === 1 ? 'Opublikowana' : 'Szkic' ?></td>
                        <td>
                            <a href="admin.php?akcja=edytuj&id=<?= (int) $row['id'] ?>">Edytuj</a>
                            <?php if ($row['alias'] !== 'glowna'): ?>
                                | <a href="admin.php?akcja=usun&id=<?= (int) $row['id'] ?>">Usuń</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </section>
    <?php
}

function EdytujPodstrone(PDO $pdo, int $id, ?array $nadpisane = null, array $bledy = []): bool
{
    $rekord = pobierzRekord($pdo, $id);
    if ($rekord === null) {
        return false;
    }
    if ($nadpisane !== null) {
        $rekord = array_merge($rekord, $nadpisane);
    }
    FormularzPodstrony('edytuj', $rekord, $bledy);
    return true;
}

function DodajNowaPodstrone(PDO $pdo, array $dane = [], array $bledy = []): void
{
    FormularzPodstrony('dodaj', $dane, $bledy);
}

function UsunPodstrone(PDO $pdo, int $id): int
{
    $rekord = pobierzRekord($pdo, $id);
    if ($rekord === null) {
        return 404;
    }
    if ($rekord['alias'] === 'glowna') {
        return 409;
    }
    ?>
    <section>
        <h1>Usuń podstronę</h1>
        <p>Czy na pewno usunąć podstronę <strong><?= escHtml((string) $rekord['page_title']) ?></strong> (ID: <?= (int) $rekord['id'] ?>)?</p>
        <form action="admin.php" method="post" class="admin-form">
            <input type="hidden" name="akcja" value="usun">
            <input type="hidden" name="csrf_token" value="<?= escHtml(pobierzTokenCsrf('csrf_admin')()) ?>">
            <input type="hidden" name="id" value="<?= (int) $rekord['id'] ?>">
            <button type="submit">Potwierdź usunięcie</button>
            <a href="admin.php">Anuluj</a>
        </form>
    </section>
    <?php
    return 200;
}

$code = 200;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$widok = static function () use (&$code): void {};

try {
    require_once __DIR__ . '/cfg_admin.php';
    require_once __DIR__ . '/../cfg_auth.php';

    if ($method === 'POST') {
        if (!sprawdzTokenCsrf('csrf_admin')()) {
            $code = 403;
            $widok = czyZalogowany($pdoAuth)
                ? static fn() => ListaPodstron($pdoAdmin)
                : static fn() => FormularzLogowania('Brak lub błędny token CSRF.');
        } else {
            $akcja = $_POST['akcja'] ?? '';
            if (!is_string($akcja) || !in_array($akcja, AKCJE_POST, true)) {
                $code = 400;
                $widok = czyZalogowany($pdoAuth)
                    ? static fn() => ListaPodstron($pdoAdmin)
                    : static fn() => FormularzLogowania('Nieprawidłowa akcja.');
            } elseif ($akcja === 'logowanie') {
                $login = $_POST['login'] ?? null;
                $haslo = $_POST['haslo'] ?? null;
                $konto = uwierzytelnijAdmina($pdoAuth, $login, $haslo);

                if ($konto !== null) {
                    session_regenerate_id(true);
                    $_SESSION['admin_zalogowany'] = true;
                    $_SESSION['admin_id'] = $konto['id'];
                    $_SESSION['admin_session_version'] = $konto['session_version'];
                    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                    $_SESSION['admin_flash'] = 'Zalogowano pomyślnie.';
                    header('Location: admin.php', true, 303);
                    exit;
                }

                $code = 400;
                $widok = static fn() => FormularzLogowania(
                    'Nieprawidłowy login lub hasło',
                    is_string($login) ? trim($login) : ''
                );
            } elseif (!czyZalogowany($pdoAuth)) {
                $code = 403;
                $widok = static fn() => FormularzLogowania('Wymagane ponowne logowanie.');
            } elseif ($akcja === 'wylogowanie') {
                wyczyscSesjeAdmina();
                $_SESSION['admin_flash'] = 'Wylogowano.';
                header('Location: admin.php', true, 303);
                exit;
            } elseif ($akcja === 'dodaj') {
                [$bledy, $dane] = walidujDaneStrony($_POST, true);
                if ($bledy !== []) {
                    $code = 400;
                    $widok = static fn() => DodajNowaPodstrone($pdoAdmin, $_POST, $bledy);
                } else {
                    try {
                        $stmt = $pdoAdmin->prepare(
                            'INSERT INTO page_list (alias, page_title, page_content, status)
                             VALUES (:alias, :page_title, :page_content, :status)'
                        );
                        $stmt->execute([
                            ':alias'        => $dane['alias'],
                            ':page_title'   => $dane['page_title'],
                            ':page_content' => $dane['page_content'],
                            ':status'       => $dane['status'],
                        ]);
                        $_SESSION['admin_flash'] = 'Dodano podstronę.';
                        header('Location: admin.php', true, 303);
                        exit;
                    } catch (PDOException $ex) {
                        if ($ex->getCode() === '23000') {
                            $code = 409;
                            $widok = static fn() => DodajNowaPodstrone($pdoAdmin, $_POST, ['Podany alias już istnieje.']);
                        } else {
                            throw $ex;
                        }
                    }
                }
            } elseif ($akcja === 'edytuj') {
                $id = walidujId($_POST['id'] ?? null);
                if ($id === null) {
                    $code = 400;
                    $widok = static fn() => ListaPodstron($pdoAdmin);
                } else {
                    $istniejacy = pobierzRekord($pdoAdmin, $id);
                    if ($istniejacy === null) {
                        $code = 404;
                        $widok = static fn() => ListaPodstron($pdoAdmin);
                    } else {
                        [$bledy, $dane] = walidujDaneStrony($_POST, false);
                        if ($bledy !== []) {
                            $code = 400;
                            $widok = static fn() => EdytujPodstrone($pdoAdmin, $id, $_POST, $bledy);
                        } elseif ($istniejacy['alias'] === 'glowna' && $dane['status'] === 0) {
                            $code = 409;
                            $widok = static fn() => EdytujPodstrone($pdoAdmin, $id, $_POST, ['Strony glowna nie wolno wyłączać.']);
                        } else {
                            $stmt = $pdoAdmin->prepare(
                                'UPDATE page_list SET page_title = :page_title, page_content = :page_content, status = :status WHERE id = :id'
                            );
                            $stmt->execute([
                                ':page_title'   => $dane['page_title'],
                                ':page_content' => $dane['page_content'],
                                ':status'       => $dane['status'],
                                ':id'           => $id,
                            ]);
                            $_SESSION['admin_flash'] = 'Zapisano zmiany.';
                            header('Location: admin.php', true, 303);
                            exit;
                        }
                    }
                }
            } elseif ($akcja === 'usun') {
                $id = walidujId($_POST['id'] ?? null);
                if ($id === null) {
                    $code = 400;
                    $widok = static fn() => ListaPodstron($pdoAdmin);
                } else {
                    $istniejacy = pobierzRekord($pdoAdmin, $id);
                    if ($istniejacy === null) {
                        $code = 404;
                        $widok = static fn() => ListaPodstron($pdoAdmin);
                    } elseif ($istniejacy['alias'] === 'glowna') {
                        $code = 409;
                        $widok = static fn() => ListaPodstron($pdoAdmin);
                    } else {
                        $stmt = $pdoAdmin->prepare('DELETE FROM page_list WHERE id = :id');
                        $stmt->execute([':id' => $id]);
                        $_SESSION['admin_flash'] = 'Usunięto podstronę.';
                        header('Location: admin.php', true, 303);
                        exit;
                    }
                }
            }
        }
    } elseif ($method === 'GET') {
        if (!czyZalogowany($pdoAuth)) {
            $widok = static fn() => FormularzLogowania();
        } else {
            $akcja = $_GET['akcja'] ?? 'lista';
            if (!is_string($akcja) || !in_array($akcja, AKCJE_GET, true)) {
                $code = 400;
                $widok = static fn() => ListaPodstron($pdoAdmin);
            } elseif ($akcja === 'lista') {
                $widok = static fn() => ListaPodstron($pdoAdmin);
            } elseif ($akcja === 'dodaj') {
                $widok = static fn() => DodajNowaPodstrone($pdoAdmin);
            } elseif ($akcja === 'edytuj') {
                $id = walidujId($_GET['id'] ?? null);
                if ($id === null) {
                    $code = 400;
                    $widok = static fn() => ListaPodstron($pdoAdmin);
                } else {
                    $widok = static function () use ($pdoAdmin, $id, &$code): void {
                        if (!EdytujPodstrone($pdoAdmin, $id)) {
                            $code = 404;
                            ListaPodstron($pdoAdmin);
                        }
                    };
                }
            } elseif ($akcja === 'usun') {
                $id = walidujId($_GET['id'] ?? null);
                if ($id === null) {
                    $code = 400;
                    $widok = static fn() => ListaPodstron($pdoAdmin);
                } else {
                    $widok = static function () use ($pdoAdmin, $id, &$code): void {
                        $status = UsunPodstrone($pdoAdmin, $id);
                        if ($status !== 200) {
                            $code = $status;
                            ListaPodstron($pdoAdmin);
                        }
                    };
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('[CMS Admin Error] ' . $e->getMessage());
    $code = 500;
    $flash = null;
    $widok = static function (): void {
        ?>
        <section>
            <h1>500 - Błąd serwera</h1>
            <p>Wystąpił błąd podczas połączenia z bazą danych.</p>
            <p><a href="../index.php">Wróć do sklepu</a></p>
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
    <title>Panel CMS</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <main class="container">
        <?php if (is_string($flash) && $flash !== ''): ?>
            <p role="status"><?= escHtml($flash) ?></p>
        <?php endif; ?>

        <?= $body ?>
    </main>
    <footer>
        <p>Panel CMS <?= escHtml($projectVersion) ?></p>
    </footer>
</body>
</html>