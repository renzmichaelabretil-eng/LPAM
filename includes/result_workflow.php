<?php
require_once __DIR__ . '/medals.php';
require_once __DIR__ . '/auth.php';

function load_result_event(PDO $pdo, int $id, bool $lock = false): array|false
{
    $sql = 'SELECT r.*, e.id, e.sport_id, e.name, e.division, e.status, e.archived_at, e.athletes_per_medal, s.name AS sport_name, s.icon
        FROM events e JOIN sports s ON s.id=e.sport_id LEFT JOIN results r ON r.event_id=e.id WHERE e.id=?';
    $stmt = $pdo->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function read_result_photo_upload(string $medal, string $label): ?array
{
    foreach (['photo', 'camera'] as $source) {
        $upload = $_FILES[$medal . '_' . $source] ?? null;
        if (!$upload || $upload['error'] === UPLOAD_ERR_NO_FILE) continue;
        if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            throw new DomainException("The $label photo could not be uploaded. Try a smaller photo.");
        }
        if ($upload['size'] > 5 * 1024 * 1024) {
            throw new DomainException("The $label photo must be 5 MB or smaller.");
        }
        $image = @getimagesize($upload['tmp_name']);
        if (!$image || !in_array($image['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new DomainException("The $label photo must be JPG, PNG, or WebP.");
        }
        $bytes = file_get_contents($upload['tmp_name']);
        if ($bytes === false) throw new DomainException("The $label photo could not be read.");
        return ['mime' => $image['mime'], 'data' => $bytes];
    }
    return null;
}

function save_result(PDO $pdo, int $id, array $admin, ?array $scope, array $event, mixed $revision, string $action, array $data, array $photos): void
{
    $uploads = array_filter($photos);
    if ($uploads) {
        $maxPacket = (int)$pdo->query('SELECT @@max_allowed_packet')->fetchColumn();
        foreach ($uploads as $medal => $photo) {
            // PDO can escape binary data into a larger SQL literal before sending it.
            if (strlen($pdo->quote($photo['data'], PDO::PARAM_LOB)) + 4096 >= $maxPacket) {
                throw new DomainException('The ' . $medal . ' photo is too large for this server. Choose a smaller photo and try again.');
            }
        }
    }

    $pdo->beginTransaction();
    try {
        $current = load_result_event($pdo, $id, true);
        if (!$current || $current['archived_at'] !== null || $current['status'] === 'archived'
            || ($scope !== null && !in_array((int)$current['sport_id'], $scope, true))) {
            throw new DomainException('This event is no longer available for editing.');
        }
        if ($current['publication_state'] === 'locked') {
            throw new DomainException('The one correction has already been used. This result is permanently locked.');
        }
        if ($current['athletes_per_medal'] !== $event['athletes_per_medal']) {
            throw new DomainException('The required number of athletes changed. Review the event settings before saving.');
        }
        if ($current['publication_state'] !== $event['publication_state']
            || !is_string($revision) || $revision !== (string)$current['revision']) {
            throw new DomainException('Another administrator saved this result. Your entries are still here. Open the results desk in a new tab to review the saved version.');
        }

        $state = match ($action) {
            'draft' => 'draft',
            'publish' => 'published',
            'correct' => 'locked',
        };
        $row = $data + ['publication_state' => $state, 'revision' => (int)$current['revision'] + 1, 'submitted_by' => $admin['id']];
        $columns = array_keys($row);
        $placeholders = implode(',', array_fill(0, count($columns) + 1, '?'));
        $updates = implode(',', array_map(fn($column) => "$column=VALUES($column)", $columns));
        $pdo->prepare('INSERT INTO results(event_id,' . implode(',', $columns) . ") VALUES ($placeholders) ON DUPLICATE KEY UPDATE $updates")
            ->execute([$id, ...array_values($row)]);

        $savePhoto = $pdo->prepare('INSERT INTO result_photos(event_id,medal,mime_type,image_data) VALUES(?,?,?,?)
            ON DUPLICATE KEY UPDATE mime_type=VALUES(mime_type), image_data=VALUES(image_data)');
        $removePhoto = $pdo->prepare('DELETE FROM result_photos WHERE event_id=? AND medal=?');
        foreach ($photos as $medal => $photo) {
            if ($photo) {
                $savePhoto->bindValue(1, $id, PDO::PARAM_INT);
                $savePhoto->bindValue(2, $medal);
                $savePhoto->bindValue(3, $photo['mime']);
                $savePhoto->bindValue(4, $photo['data'], PDO::PARAM_LOB);
                $savePhoto->execute();
            } elseif ($data[$medal . '_photo'] === null && $current[$medal . '_photo'] === STORED_RESULT_PHOTO) {
                $removePhoto->execute([$id, $medal]);
            }
        }

        if ($action !== 'draft') {
            $pdo->prepare("UPDATE events SET status='final' WHERE id=?")->execute([$id]);
            $before = $action === 'correct' ? json_encode(array_intersect_key($current, $data), JSON_THROW_ON_ERROR) : null;
            $pdo->prepare('INSERT INTO result_audits(event_id,admin_id,action,previous_result,new_result) VALUES(?,?,?,?,?)')
                ->execute([$id, $admin['id'], $action === 'correct' ? 'corrected' : 'published', $before, json_encode($data, JSON_THROW_ON_ERROR)]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        try {
            if ($pdo->inTransaction()) $pdo->rollBack();
        } catch (PDOException $rollbackException) {
            error_log('Could not roll back the result save: ' . $rollbackException->getMessage());
        }
        throw $exception;
    }
}
