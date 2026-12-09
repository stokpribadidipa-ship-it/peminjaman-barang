<?php
declare(strict_types=1);

function is_unique_constraint_violation(PDOException $exception): bool
{
    $errorInfo = $exception->errorInfo;
    return is_array($errorInfo) && ($errorInfo[0] ?? null) === '23000';
}

function call_role_procedure(PDO $pdo, string $sql, array $parameters = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $rows = [];

    do {
        if ($statement->columnCount() > 0) {
            $rows = array_merge($rows, $statement->fetchAll(PDO::FETCH_ASSOC));
        }
    } while ($statement->nextRowset());

    $statement->closeCursor();
    return $rows;
}

function is_valid_iso_date(string $date): bool
{
    if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
        return false;
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}
