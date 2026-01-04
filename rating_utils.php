<?php

if (!defined('RATING_PRIOR_MEAN')) {
    define('RATING_PRIOR_MEAN', 3.0);
}

if (!defined('RATING_PRIOR_WEIGHT')) {
    define('RATING_PRIOR_WEIGHT', 2.0);
}

if (!function_exists('ensure_user_ratings_table')) {
    function ensure_user_ratings_table(mysqli $conn): void {
        static $ensured = false;
        if ($ensured) {
            return;
        }

        $sql = "CREATE TABLE IF NOT EXISTS user_ratings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rated_user_id INT NOT NULL,
  rater_user_id INT NOT NULL,
  rating TINYINT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_rating (rated_user_id, rater_user_id),
  KEY idx_rated_user (rated_user_id),
  KEY idx_rater_user (rater_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $conn->query($sql);
        $ensured = true;
    }
}

if (!function_exists('calculate_weighted_rating_from_sum')) {
    function calculate_weighted_rating_from_sum(float $sum, int $count): ?float {
        if ($count <= 0) {
            return null;
        }
        $weighted = ($sum + (RATING_PRIOR_MEAN * RATING_PRIOR_WEIGHT)) / ($count + RATING_PRIOR_WEIGHT);
        return round($weighted, 1);
    }
}

if (!function_exists('get_rating_meta')) {
    function get_rating_meta(mysqli $conn, int $ratedUserId): array {
        $total = 0.0;
        $count = 0;
        if ($stmt = $conn->prepare("SELECT COALESCE(SUM(rating),0) AS total_rating, COUNT(*) AS rating_count FROM user_ratings WHERE rated_user_id = ?")) {
            $stmt->bind_param('i', $ratedUserId);
            $stmt->execute();
            $stmt->bind_result($totalRating, $ratingCount);
            $stmt->fetch();
            $stmt->close();
            $total = (float)$totalRating;
            $count = (int)$ratingCount;
        }

        $weighted = calculate_weighted_rating_from_sum($total, $count);
        $average = $count > 0 ? round($total / $count, 1) : null;

        return [
            'sum' => $total,
            'count' => $count,
            'average' => $average,
            'weighted' => $weighted,
        ];
    }
}

if (!function_exists('get_rating_meta_bulk')) {
    function get_rating_meta_bulk(mysqli $conn, array $userIds): array {
        $meta = [];
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (empty($userIds)) {
            return $meta;
        }

        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $types = str_repeat('i', count($userIds));

        if ($stmt = $conn->prepare("SELECT rated_user_id, COALESCE(SUM(rating),0) AS total_rating, COUNT(*) AS rating_count FROM user_ratings WHERE rated_user_id IN ($placeholders) GROUP BY rated_user_id")) {
            $stmt->bind_param($types, ...$userIds);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $rid = (int)($row['rated_user_id'] ?? 0);
                $total = (float)($row['total_rating'] ?? 0);
                $count = (int)($row['rating_count'] ?? 0);
                $meta[$rid] = [
                    'sum' => $total,
                    'count' => $count,
                    'average' => $count > 0 ? round($total / $count, 1) : null,
                    'weighted' => calculate_weighted_rating_from_sum($total, $count),
                ];
            }
            $stmt->close();
        }

        foreach ($userIds as $uid) {
            if (!isset($meta[$uid])) {
                $meta[$uid] = [
                    'sum' => 0.0,
                    'count' => 0,
                    'average' => null,
                    'weighted' => null,
                ];
            }
        }

        return $meta;
    }
}

if (!function_exists('get_rating_badge_meta')) {
    function get_rating_badge_meta(?float $avg, int $count, ?float $sum = null): array {
        $badge = ['label' => 'Newbie', 'class' => 'rating-badge rating-badge--newbie'];

        $totalStars = 0.0;
        if ($sum !== null) {
            $totalStars = (float)$sum;
        } elseif ($avg !== null && $count > 0) {
            $totalStars = (float)$avg * $count;
        }

        if ($totalStars >= 50) {
            $badge = ['label' => 'Professional', 'class' => 'rating-badge rating-badge--professional'];
        } elseif ($totalStars >= 30) {
            $badge = ['label' => 'Advanced', 'class' => 'rating-badge rating-badge--advanced'];
        } elseif ($totalStars >= 15) {
            $badge = ['label' => 'Intermediate', 'class' => 'rating-badge rating-badge--intermediate'];
        } elseif ($totalStars >= 5) {
            $badge = ['label' => 'Beginner', 'class' => 'rating-badge rating-badge--beginner'];
        }

        return $badge;
    }
}

?>
