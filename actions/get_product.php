<?php
require_once '../config/db.php';
header('Content-Type: application/json');

const PRODUCT_COLUMNS = "id, sku, name, category_id, unit, cost_price, selling_price_1, selling_price_2, stock_quantity";

/**
 * Chuẩn hóa chuỗi tiếng Việt về chữ thường không dấu (bao gồm đ/Đ -> d)
 * để tìm kiếm & tính điểm độ phù hợp chính xác.
 */
function normalizeVietnamese(string $str): string
{
    $str = mb_strtolower($str, 'UTF-8');
    static $map = [
        'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a',
        'â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a',
        'ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
        'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e',
        'ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
        'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
        'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o',
        'ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o',
        'ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
        'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u',
        'ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
        'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y',
        'đ'=>'d',
    ];
    $str = strtr($str, $map);
    // Loại bỏ dấu tổ hợp (trường hợp chuỗi ở dạng NFD) và chuẩn hóa khoảng trắng
    $str = preg_replace('/\p{Mn}+/u', '', $str);
    $str = preg_replace('/\s+/u', ' ', trim($str ?? ''));
    return $str ?? '';
}

/**
 * Tách từ khóa thành mảng các token (tối đa 8 token).
 * Nếu $splitAlphaNum = true, tách thêm ranh giới chữ-số (VD: "ong21" -> ["ong", "21"]).
 * @return string[]
 */
function tokenizeQuery(string $text, bool $splitAlphaNum = false): array
{
    $text = trim($text);
    if ($text === '') {
        return [];
    }
    if ($splitAlphaNum) {
        $text = preg_replace('/([a-zA-Z])(\d)/u', '$1 $2', $text);
        $text = preg_replace('/(\d)([a-zA-Z])/u', '$1 $2', $text);
    }
    $parts = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) {
        return [];
    }
    $unique = array_values(array_unique($parts));
    return array_slice($unique, 0, 8);
}

/**
 * Escape ký tự wildcard của SQL LIKE
 */
function escapeLike(string $token): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token);
}

/**
 * Truy vấn ứng viên từ DB theo các token (hỗ trợ không dấu + đ/Đ trên mọi collation utf8mb4)
 * @param string[] $tokensNorm
 * @param string[] $baseConditions
 * @param array<int, mixed> $baseParams
 * @return array<int, array<string, mixed>>
 */
function fetchSearchCandidates(PDO $pdo, array $tokensNorm, array $baseConditions, array $baseParams): array
{
    $conditions = $baseConditions;
    $params = $baseParams;

    foreach ($tokensNorm as $tok) {
        $like = '%' . escapeLike($tok) . '%';
        $conditions[] = "(
            REPLACE(REPLACE(name, 'đ', 'd'), 'Đ', 'd') COLLATE utf8mb4_unicode_ci LIKE ?
            OR REPLACE(REPLACE(sku, 'đ', 'd'), 'Đ', 'd') COLLATE utf8mb4_unicode_ci LIKE ?
            OR REPLACE(REPLACE(unit, 'đ', 'd'), 'Đ', 'd') COLLATE utf8mb4_unicode_ci LIKE ?
        )";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $whereSql = implode(' AND ', $conditions);
    $sql = "SELECT " . PRODUCT_COLUMNS . " FROM products WHERE $whereSql";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Tính điểm độ phù hợp để đưa sản phẩm khớp nhất lên đầu
 * @param array<string, mixed> $product
 * @param string[] $tokensNorm
 * @param string[] $tokensRawLower
 */
function scoreProductMatch(array $product, string $qNorm, string $qLower, array $tokensNorm, array $tokensRawLower): int
{
    $skuRaw = (string)($product['sku'] ?? '');
    $nameRaw = (string)($product['name'] ?? '');
    $unitRaw = (string)($product['unit'] ?? '');

    $skuNorm = normalizeVietnamese($skuRaw);
    $nameNorm = normalizeVietnamese($nameRaw);
    $unitNorm = normalizeVietnamese($unitRaw);
    $nameLower = mb_strtolower($nameRaw, 'UTF-8');

    $qCompact = str_replace(' ', '', $qNorm);
    $skuCompact = str_replace(' ', '', $skuNorm);

    $score = 0;

    // 1. Ưu tiên khớp mã SKU (nhập mã trực tiếp hoặc quét mã)
    if ($skuNorm === $qNorm || ($qCompact !== '' && $skuCompact === $qCompact)) {
        $score += 1000;
    } elseif ($qNorm !== '' && (strpos($skuNorm, $qNorm) === 0 || ($qCompact !== '' && strpos($skuCompact, $qCompact) === 0))) {
        $score += 500;
    } elseif ($qNorm !== '' && (strpos($skuNorm, $qNorm) !== false || ($qCompact !== '' && strpos($skuCompact, $qCompact) !== false))) {
        $score += 250;
    }

    // 2. Ưu tiên khớp nguyên cụm từ trong tên
    if ($nameLower === $qLower) {
        $score += 420;
    } elseif ($nameNorm === $qNorm) {
        $score += 360;
    } elseif ($qLower !== '' && mb_strpos($nameLower, $qLower, 0, 'UTF-8') === 0) {
        $score += 270;
    } elseif ($qNorm !== '' && strpos($nameNorm, $qNorm) === 0) {
        $score += 220;
    } elseif ($qLower !== '' && mb_strpos($nameLower, $qLower, 0, 'UTF-8') !== false) {
        $score += 180;
    } elseif ($qNorm !== '' && strpos($nameNorm, $qNorm) !== false) {
        $score += 140;
    }

    // 3. Chấm điểm từng từ khóa (ưu tiên khớp đúng đầu từ / đúng số đo hơn là nằm giữa từ)
    // Ví dụ tìm "ong 21": "Ống 21" sẽ cao điểm hơn hẳn "Nối 21 ren đồng"
    foreach ($tokensNorm as $idx => $tok) {
        if ($tok === '') {
            continue;
        }
        $quoted = preg_quote($tok, '/');
        if (preg_match('/(?:^|[\s\/\-_,.\(\)\[\]+x×\*])' . $quoted . '(?:$|[\s\/\-_,.\(\)\[\]+x×\*])/u', $nameNorm)) {
            $score += 95;
        } elseif (preg_match('/(?:^|[\s\/\-_,.\(\)\[\]+x×\*])' . $quoted . '/u', $nameNorm)) {
            $score += 75;
        } elseif (strpos($nameNorm, $tok) !== false) {
            $score += 12;
        }

        if (strpos($nameNorm, $tok) === 0) {
            $score += 45;
        }

        // Nếu người dùng gõ có dấu tiếng Việt và tên sản phẩm khớp đúng dấu -> cộng thêm điểm
        $rawTok = $tokensRawLower[$idx] ?? $tok;
        if ($rawTok !== $tok && mb_strpos($nameLower, $rawTok, 0, 'UTF-8') !== false) {
            $score += 60;
        }

        // Khớp trong SKU hoặc đơn vị tính
        if (strpos($skuNorm, $tok) === 0) {
            $score += 70;
        } elseif (strpos($skuNorm, $tok) !== false) {
            $score += 40;
        }

        if ($unitNorm === $tok) {
            $score += 20;
        } elseif (strpos($unitNorm, $tok) !== false) {
            $score += 10;
        }
    }

    return $score;
}

try {
    $search = trim($_GET['search'] ?? '');
    $categoryFilter = trim($_GET['category_id'] ?? '');
    $stockFilter = trim($_GET['stock_filter'] ?? '');
    $sort = trim($_GET['sort'] ?? '');
    $mode = trim($_GET['mode'] ?? '');

    $page = $_GET['page'] ?? 1;
    if ($page === "" || $page === "undefined" || !is_numeric($page) || (int)$page <= 0) {
        $page = 1;
    } else {
        $page = (int)$page;
    }

    $limitParam = $_GET['limit'] ?? null;
    if ($limitParam !== null && is_numeric($limitParam) && (int)$limitParam > 0) {
        $limit = min(100, (int)$limitParam);
    } elseif ($mode === 'autocomplete') {
        $limit = 30;
    } else {
        $limit = 25;
    }

    // Luôn bỏ sản phẩm placeholder id = 1 khỏi kết quả tìm kiếm & danh sách
    $baseConditions = ["id <> 1"];
    $baseParams = [];

    if ($categoryFilter === 'none') {
        $baseConditions[] = "category_id IS NULL";
    } elseif ($categoryFilter !== '' && ctype_digit($categoryFilter)) {
        $baseConditions[] = "category_id = ?";
        $baseParams[] = (int)$categoryFilter;
    }

    if ($stockFilter === 'in_stock') {
        $baseConditions[] = "stock_quantity > 0";
    } elseif ($stockFilter === 'low_stock') {
        $baseConditions[] = "stock_quantity > 0 AND stock_quantity <= 5";
    } elseif ($stockFilter === 'out_of_stock') {
        $baseConditions[] = "stock_quantity <= 0";
    }

    $orderMap = [
        'newest'     => 'id DESC',
        'name_asc'   => 'name ASC, id DESC',
        'name_desc'  => 'name DESC, id DESC',
        'stock_asc'  => 'stock_quantity ASC, id DESC',
        'stock_desc' => 'stock_quantity DESC, id DESC',
        'price_asc'  => 'selling_price_1 ASC, id DESC',
        'price_desc' => 'selling_price_1 DESC, id DESC',
    ];

    if ($search !== '') {
        $qLower = mb_strtolower(preg_replace('/\s+/u', ' ', $search), 'UTF-8');
        $qNorm = normalizeVietnamese($search);

        $tokensNorm = tokenizeQuery($qNorm, false);
        $tokensRawLower = tokenizeQuery($qLower, false);

        $candidates = [];
        if (!empty($tokensNorm)) {
            $candidates = fetchSearchCandidates($pdo, $tokensNorm, $baseConditions, $baseParams);
        }

        // Bổ sung thông minh khi gõ dính chữ-số (VD: "ong21" -> "ong 21", "co27" -> "co 27")
        $splitTokensNorm = tokenizeQuery($qNorm, true);
        if ($splitTokensNorm !== $tokensNorm && !empty($splitTokensNorm)) {
            $splitCandidates = fetchSearchCandidates($pdo, $splitTokensNorm, $baseConditions, $baseParams);
            if (!empty($splitCandidates)) {
                $byId = [];
                foreach ($candidates as $row) {
                    $byId[$row['id']] = $row;
                }
                foreach ($splitCandidates as $row) {
                    $byId[$row['id']] = $row;
                }
                $candidates = array_values($byId);
                $tokensNorm = $splitTokensNorm;
                $tokensRawLower = tokenizeQuery($qLower, true);
            }
        }

        // Sắp xếp kết quả theo độ phù hợp hoặc theo tiêu chí người dùng chọn
        if ($sort === '' || $sort === 'relevance' || !isset($orderMap[$sort])) {
            $scored = [];
            foreach ($candidates as $item) {
                $scored[] = [
                    'score' => scoreProductMatch($item, $qNorm, $qLower, $tokensNorm, $tokensRawLower),
                    'len'   => mb_strlen((string)$item['name'], 'UTF-8'),
                    'id'    => (int)$item['id'],
                    'item'  => $item,
                ];
            }
            usort($scored, static function ($a, $b) {
                if ($a['score'] !== $b['score']) {
                    return $b['score'] <=> $a['score'];
                }
                if ($a['len'] !== $b['len']) {
                    return $a['len'] <=> $b['len'];
                }
                return $b['id'] <=> $a['id'];
            });
            $candidates = array_column($scored, 'item');
        } else {
            usort($candidates, static function ($a, $b) use ($sort) {
                switch ($sort) {
                    case 'name_asc':
                        return strcmp(normalizeVietnamese((string)$a['name']), normalizeVietnamese((string)$b['name']));
                    case 'name_desc':
                        return strcmp(normalizeVietnamese((string)$b['name']), normalizeVietnamese((string)$a['name']));
                    case 'stock_asc':
                        return (float)$a['stock_quantity'] <=> (float)$b['stock_quantity'];
                    case 'stock_desc':
                        return (float)$b['stock_quantity'] <=> (float)$a['stock_quantity'];
                    case 'price_asc':
                        return (float)$a['selling_price_1'] <=> (float)$b['selling_price_1'];
                    case 'price_desc':
                        return (float)$b['selling_price_1'] <=> (float)$a['selling_price_1'];
                    case 'newest':
                    default:
                        return (int)$b['id'] <=> (int)$a['id'];
                }
            });
        }

        $total = count($candidates);
        $totalPages = max(1, (int)ceil($total / $limit));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $limit;
        $products = array_slice($candidates, $offset, $limit);
    } else {
        $whereSql = implode(' AND ', $baseConditions);
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE $whereSql");
        $countStmt->execute($baseParams);
        $total = (int)$countStmt->fetchColumn();

        $totalPages = max(1, (int)ceil($total / $limit));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $limit;

        $orderSql = $orderMap[$sort] ?? 'id DESC';
        $sql = "SELECT " . PRODUCT_COLUMNS . " FROM products WHERE $whereSql ORDER BY $orderSql LIMIT ? OFFSET ?";
        $stmt = $pdo->prepare($sql);
        $paramIdx = 1;
        foreach ($baseParams as $val) {
            $stmt->bindValue($paramIdx++, $val);
        }
        $stmt->bindValue($paramIdx++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($paramIdx++, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $products = $stmt->fetchAll();
    }

    echo json_encode([
        'status'      => 'success',
        'message'     => json_encode($products),
        'total'       => $total,
        'page'        => $page,
        'limit'       => $limit,
        'total_pages' => $totalPages,
    ]);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
