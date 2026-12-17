<?php

declare(strict_types=1);

/**
 * Pobiera pojedynczą opublikowaną podstronę CMS na podstawie aliasu.
 *
 * Sprawdza format aliasu (1-20 małych liter ASCII, cyfr lub łączników),
 * a następnie wykonuje parametryzowane zapytanie z warunkiem status = 1 i LIMIT 1.
 *
 * @param PDO    $pdo   Połączenie PDO z bazą (prawo SELECT do page_list).
 * @param string $alias Alias podstrony przekazany w parametrze GET idp.
 *
 * @return array<string, mixed>|null Rekord (id, page_title, page_content)
 *                                   lub null przy błędnym aliasie albo braku opublikowanej strony.
 */
function PokazPodstrone(PDO $pdo, string $alias): ?array
{
    if (preg_match('/^[a-z0-9-]{1,20}$/', $alias) !== 1) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1'
    );
    $stmt->execute([':alias' => $alias]);

    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    return $record !== false ? $record : null;
}