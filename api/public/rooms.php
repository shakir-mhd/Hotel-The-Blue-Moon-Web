<?php
/**
 * Public Endpoint: Live Room Categories & Current Tariffs from MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
requireMethod('GET');

try {
    $pdo = getPdo();
    $rows = $pdo->query(
        "SELECT r.room_no, r.room_type, r.status, rp.period, rp.price
         FROM room r
         JOIN room_pricing rp ON r.room_no = rp.room_no
         ORDER BY r.room_no, rp.period"
    )->fetchAll();

    $byType = [];
    foreach ($rows as $row) {
        $type = $row['room_type'];
        if (!isset($byType[$type])) {
            $byType[$type] = [
                'room_type' => $type,
                'night' => null,
                'day' => null,
                'available_count' => 0,
                'rooms_seen' => [],
            ];
        }
        if ($row['period'] === 'night' && ($byType[$type]['night'] === null || (float) $row['price'] < $byType[$type]['night'])) {
            $byType[$type]['night'] = (float) $row['price'];
        }
        if ($row['period'] === 'day' && ($byType[$type]['day'] === null || (float) $row['price'] < $byType[$type]['day'])) {
            $byType[$type]['day'] = (float) $row['price'];
        }
        if (!isset($byType[$type]['rooms_seen'][$row['room_no']])) {
            $byType[$type]['rooms_seen'][$row['room_no']] = true;
            if ($row['status'] === 'available') {
                $byType[$type]['available_count']++;
            }
        }
    }

    foreach ($byType as &$entry) {
        unset($entry['rooms_seen']);
    }

    jsonResponse([
        'success' => true,
        'tariffs' => $byType,
        'rooms' => $rows,
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Unable to load live room tariffs.'], 500);
}
