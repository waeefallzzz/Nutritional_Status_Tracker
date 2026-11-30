<?php
date_default_timezone_set('Asia/Manila');

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $host = getenv('SBFP_DB_HOST') ?: '127.0.0.1';
        $port = getenv('SBFP_DB_PORT') ?: '3307';
        $name = getenv('SBFP_DB_NAME') ?: 'sbfp_tracker';
        $user = getenv('SBFP_DB_USER') ?: 'root';
        $password = getenv('SBFP_DB_PASSWORD') ?: '';
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function learnerSearch(string $term): array
{
    if ($term === '') {
        return [];
    }
    return query('SELECT l.*, EXISTS (SELECT 1 FROM assessments a WHERE a.learner_id = l.id) AS has_assessment
        FROM learners l WHERE LOCATE(?, l.full_name) OR l.school_id = ? ORDER BY l.full_name, l.school_id LIMIT 50',
        [$term, $term])->fetchAll();
}

function feedingCycles(): array
{
    return query('SELECT * FROM feeding_cycles ORDER BY (? BETWEEN start_date AND end_date) DESC, start_date DESC, id DESC',
        [date('Y-m-d')])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

function feedingRoster(int $cycle, string $date): array
{
    return query('SELECT b.id, l.school_id, l.full_name, l.grade_section, l.food_restriction,
            f.received, f.meal_outcome, f.milk_outcome, f.meal_substitution
        FROM beneficiaries b JOIN learners l ON l.id = b.learner_id
        LEFT JOIN feeding_records f ON f.beneficiary_id = b.id AND f.feeding_date = ?
        WHERE b.cycle_id = ? AND b.enrolled_on <= ? AND (b.ended_on IS NULL OR b.ended_on >= ?)
        ORDER BY l.full_name, l.school_id', [$date, $cycle, $date, $date])->fetchAll();
}

function feedingSession(int $cycle, string $date): ?array
{
    return query('SELECT s.*, m.name AS planned_meal, m.staple, m.protein, m.produce, m.portion_label
        FROM feeding_sessions s LEFT JOIN meal_sets m ON m.id = s.meal_set_id
        WHERE s.cycle_id = ? AND s.feeding_date = ?', [$cycle, $date])->fetch() ?: null;
}

