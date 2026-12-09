<?php

/**
 * One-off: turns athletes created through events (athletes.user_id IS NULL) into students.
 *
 * For each non-guest athlete without a user it creates users (role aluno, placeholder e-mail,
 * random password) + athlete_profiles, then links athletes.user_id. Nothing is deleted or
 * overwritten; the athlete keeps its id, so registrations, brackets and results are untouched.
 * Each student later edits the profile and sets a real e-mail, phone and password.
 *
 * Usage: php scripts/convert_athletes_to_students.php [--dry-run]
 * Idempotent: athletes already linked to a user are skipped.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/../config/config.php';

$dryRun = in_array('--dry-run', $argv, true);

$pdo = new PDO(
    'mysql:host=' . gethostbyname(DB_HOST) . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]
);

$hasGuest = (bool) $pdo->query("SHOW COLUMNS FROM athletes LIKE 'is_guest'")->fetchColumn();

$athletes = $pdo->query(
    "SELECT * FROM athletes
     WHERE user_id IS NULL" . ($hasGuest ? ' AND is_guest = 0' : '') . "
     ORDER BY id"
)->fetchAll(PDO::FETCH_ASSOC);

echo count($athletes) . " athlete(s) to convert" . ($dryRun ? " (dry run)" : "") . "\n";

$nextRegistration = (int) $pdo->query("SELECT COALESCE(MAX(fgkirs_registration), 0) FROM athlete_profiles")->fetchColumn();

$insertUser = $pdo->prepare(
    "INSERT INTO users (name, email, password, role, dojo_id, status, created_at, updated_at)
     VALUES (:name, :email, :password, 'aluno', :dojo_id, :status, NOW(), NOW())"
);
$insertProfile = $pdo->prepare(
    "INSERT INTO athlete_profiles
        (user_id, birth_date, gender, is_para_karate, weight, height, style_id, graduation_id, fgkirs_registration, cbki_registration)
     VALUES (:user_id, :birth_date, :gender, :para, :weight, :height, :style_id, :graduation_id, :fgkirs, :cbki)"
);
$link = $pdo->prepare("UPDATE athletes SET user_id = :user_id WHERE id = :id AND user_id IS NULL");

$done = 0;
if (!$dryRun) {
    $pdo->beginTransaction();
}

try {
    foreach ($athletes as $a) {
        // .invalid is reserved (RFC 2606): never deliverable, never collides with a real address
        $email = 'atleta-' . $a['id'] . '@sem-email.invalid';

        echo sprintf("  #%d %s (dojo %d) -> %s\n", $a['id'], $a['full_name'], $a['dojo_id'], $email);
        if ($dryRun) {
            continue;
        }

        $insertUser->execute([
            'name'     => $a['full_name'],
            'email'    => $email,
            'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT),
            'dojo_id'  => $a['dojo_id'],
            'status'   => $a['status'] === 'inactive' ? 'inactive' : 'active',
        ]);
        $userId = (int) $pdo->lastInsertId();

        // Keep the athlete's own registration number when numeric and free; otherwise assign the next one
        $registration = ctype_digit((string) $a['fgkirs_registration']) ? (int) $a['fgkirs_registration'] : null;
        if ($registration !== null) {
            $taken = $pdo->prepare("SELECT COUNT(*) FROM athlete_profiles WHERE fgkirs_registration = :r");
            $taken->execute(['r' => $registration]);
            if ((int) $taken->fetchColumn() > 0) {
                $registration = null;
            }
        }

        $insertProfile->execute([
            'user_id'       => $userId,
            'birth_date'    => $a['birth_date'],
            'gender'        => $a['gender'],
            'para'          => $a['is_para_karate'],
            'weight'        => $a['weight_kg'],
            'height'        => $a['height_cm'],
            'style_id'      => $a['style_id'],
            'graduation_id' => $a['graduation_id'],
            'fgkirs'        => $registration,
            'cbki'          => $a['cbki_registration'],
        ]);
        $link->execute(['user_id' => $userId, 'id' => $a['id']]);
        $done++;
    }

    if (!$dryRun) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Failed, rolled back: ' . $e->getMessage() . "\n");
    exit(1);
}

echo $dryRun ? "Dry run only, nothing written.\n" : "Converted $done athlete(s).\n";
