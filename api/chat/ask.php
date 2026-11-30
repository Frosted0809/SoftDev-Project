<?php
declare(strict_types=1);

/**
 * Grimwald Assistant Endpoint (POST /api/chat/ask.php)
 *
 * Security & Architecture:
 * - Authenticated users only (Bearer token for Android staff, PHP session for Web admin).
 * - Per-user rate limit: maximum 10 requests per rolling 60-second window.
 * - Fixed, read-only parameterized SQL fact queries mapped by intent (LLM NEVER generates SQL).
 * - Uses Gemini Interactions REST API grounded strictly on live database facts,
 *   with seamless deterministic SQL fallback if offline or API is unavailable.
 * - Logs every Q&A exchange to chat_logs for auditability.
 */

require_once __DIR__ . '/../bootstrap.php';

require_method('POST');
$user = require_auth();
$pdo  = get_pdo();

// 1. Parse and validate the user's question
$body     = get_request_data();
$question = trim((string)($body['question'] ?? ''));

if ($question === '') {
    json_response(false, 'Question is required.', null, 400);
}

$qLen = function_exists('mb_strlen') ? mb_strlen($question, 'UTF-8') : strlen($question);
if ($qLen > 400) {
    json_response(false, 'Question must be 400 characters or fewer.', null, 400);
}

// 2. Per-user rate limiting (10 requests per minute)
$rateStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM chat_logs WHERE user_id = ? AND created_at >= (NOW() - INTERVAL 1 MINUTE)'
);
$rateStmt->execute([$user['id']]);
$recentCount = (int)$rateStmt->fetchColumn();

if ($recentCount >= 10) {
    json_response(false, 'Too many requests. Please wait a minute before asking again.', null, 429);
}

/**
 * Format currency in Philippine Peso (₱).
 */
function format_peso(float|int|string|null $amount): string
{
    return '₱' . number_format((float)($amount ?? 0), 2);
}

/**
 * Check if any keyword appears in the lowercased question.
 */
function contains_any(string $haystack, array $keywords): bool
{
    foreach ($keywords as $kw) {
        if ($kw === 'ml') {
            if (preg_match('/\bml\b/i', $haystack) === 1) {
                return true;
            }
            continue;
        }
        if (str_contains($haystack, $kw)) {
            return true;
        }
    }
    return false;
}

/**
 * Detect intent from the user's question using deterministic keyword routing.
 */
function detect_intent(string $question): string
{
    $q = function_exists('mb_strtolower') ? mb_strtolower($question, 'UTF-8') : strtolower($question);

    // Explicit policy/rule/hours queries first so e.g. "late fee policy" routes to policy
    if (contains_any($q, ['policy', 'policies', 'rule', 'rules', 'hours'])) {
        return 'policy';
    }

    // Risk & ML model queries (checked before overdue so "late risk" / "high-risk" routes to risk)
    if (contains_any($q, ['high-risk', 'high risk', 'at-risk', 'late risk', 'risk', 'ml', 'predict', 'model', 'accuracy'])) {
        return 'risk';
    }

    // Overdue & unreturned rentals (checked before policy 'return')
    if (contains_any($q, ['overdue', 'late', 'past due', 'delinquent', 'unreturned'])) {
        return 'overdue';
    }

    // Inventory & catalog stock/rates
    if (contains_any($q, ['stock', 'inventory', 'available', 'low', 'left', 'qty', 'quantity', 'item', 'costume', 'curio', 'catalog', 'rate', 'price'])) {
        return 'stock';
    }

    // Sales & revenue reporting
    if (contains_any($q, ['sales', 'revenue', 'income', 'today', 'month', 'earning', 'total', 'summary', 'report'])) {
        return 'sales';
    }

    // Patron directory & rental history
    if (contains_any($q, ['patron', 'renter', 'client', 'customer', 'borrower', 'history'])) {
        return 'patron';
    }

    // General policy / help / fees / returns / payment questions
    if (contains_any($q, ['fee', 'how', 'help', 'return', 'payment'])) {
        return 'policy';
    }

    return 'general';
}

/**
 * Load read-only ML model summary metrics from ml/model.json if available.
 */
function load_ml_model_summary(): ?array
{
    $modelPath = __DIR__ . '/../../ml/model.json';
    if (!file_exists($modelPath) || !is_readable($modelPath)) {
        return null;
    }

    $raw = file_get_contents($modelPath);
    if ($raw === false) {
        return null;
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Run fixed, read-only prepared SQL queries for the detected intent and build
 * both the grounding facts text (for Gemini) and a deterministic fallback answer.
 *
 * @return array{facts: string, fallback: string}
 */
function gather_intent_facts(PDO $pdo, string $intent): array
{
    $policyFacts = implode("\n", [
        'Store Policies (Grimwald Atelier):',
        '- Daily rental charge formula: qty * daily_rate * rental_days (minimum 1 rental day).',
        '- Payment rule: Cash tendered must be greater than or equal to the total amount (cash_tendered >= total); change is computed automatically.',
        '- Overdue fee formula: qty * late_fee_per_day * overdue_days for returns past the due date.',
        '- Inventory restoration: Item available_qty is deducted upon checkout and automatically restored when a rental is marked Returned.',
        '- Operating hours: Monday to Saturday, 9:00 AM to 6:00 PM for fittings, pick-ups, and returns.',
    ]);

    switch ($intent) {
        case 'overdue': {
            $countStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM rentals WHERE status = 'Borrowed' AND due_date < CURDATE()"
            );
            $countStmt->execute();
            $totalOverdue = (int)$countStmt->fetchColumn();

            $stmt = $pdo->prepare(
                "SELECT r.rental_no, p.full_name AS patron_name, r.due_date,
                        DATEDIFF(CURDATE(), r.due_date) AS days_late, r.total, r.late_risk
                 FROM rentals r
                 INNER JOIN patrons p ON p.id = r.patron_id
                 WHERE r.status = 'Borrowed' AND r.due_date < CURDATE()
                 ORDER BY days_late DESC, r.due_date ASC
                 LIMIT 15"
            );
            $stmt->execute();
            $rows = $stmt->fetchAll();

            if ($totalOverdue === 0 || empty($rows)) {
                $msg = 'There are currently no overdue rentals. All active borrowed rentals are within their due dates.';
                return ['facts' => $msg, 'fallback' => $msg];
            }

            $factLines = ["Overdue Borrowed Rentals (Total: {$totalOverdue}):"];
            $fallbackParts = [];
            foreach ($rows as $row) {
                $riskStr = $row['late_risk'] !== null ? number_format((float)$row['late_risk'], 1) . '%' : 'N/A';
                $line = sprintf(
                    '- %s | Patron: %s | Due: %s (%d day(s) late) | Total: %s | Late Risk: %s',
                    $row['rental_no'],
                    $row['patron_name'],
                    $row['due_date'],
                    (int)$row['days_late'],
                    format_peso($row['total']),
                    $riskStr
                );
                $factLines[] = $line;
                if (count($fallbackParts) < 5) {
                    $fallbackParts[] = sprintf(
                        '%s (%s, %d day(s) late, %s)',
                        $row['rental_no'],
                        $row['patron_name'],
                        (int)$row['days_late'],
                        format_peso($row['total'])
                    );
                }
            }

            $fallback = sprintf(
                'There are %d overdue rental(s): %s.',
                $totalOverdue,
                implode('; ', $fallbackParts)
            );
            if ($totalOverdue > 5) {
                $fallback .= sprintf(' Showing top 5 of %d.', $totalOverdue);
            }

            return ['facts' => implode("\n", $factLines), 'fallback' => $fallback];
        }

        case 'stock': {
            $stmt = $pdo->prepare(
                "SELECT code, name, category, daily_rate, late_fee_per_day, available_qty, total_qty
                 FROM items
                 WHERE status = 'active'
                 ORDER BY available_qty ASC, name ASC
                 LIMIT 30"
            );
            $stmt->execute();
            $rows = $stmt->fetchAll();

            if (empty($rows)) {
                $msg = 'There are currently no active items in the Grimwald Atelier catalog.';
                return ['facts' => $msg, 'fallback' => $msg];
            }

            $lowStock = array_values(array_filter($rows, static fn(array $r): bool => (int)$r['available_qty'] <= 2));

            $factLines = [
                sprintf('Active Catalog Summary: %d active item(s), %d low-stock item(s) (available_qty <= 2).', count($rows), count($lowStock)),
            ];

            if (!empty($lowStock)) {
                $factLines[] = 'Low Stock Items (<= 2 available):';
                foreach ($lowStock as $item) {
                    $factLines[] = sprintf(
                        '- [%s] %s (%s): %d/%d available | Rate: %s/day | Late Fee: %s/day',
                        $item['code'],
                        $item['name'],
                        $item['category'],
                        (int)$item['available_qty'],
                        (int)$item['total_qty'],
                        format_peso($item['daily_rate']),
                        format_peso($item['late_fee_per_day'])
                    );
                }
            }

            $factLines[] = 'Active Items List:';
            foreach ($rows as $item) {
                $flag = (int)$item['available_qty'] <= 2 ? ' [LOW STOCK]' : '';
                $factLines[] = sprintf(
                    '- [%s] %s (%s): %d/%d avail | %s/day | Late: %s/day%s',
                    $item['code'],
                    $item['name'],
                    $item['category'],
                    (int)$item['available_qty'],
                    (int)$item['total_qty'],
                    format_peso($item['daily_rate']),
                    format_peso($item['late_fee_per_day']),
                    $flag
                );
            }

            if (!empty($lowStock)) {
                $lowNames = array_map(
                    static fn(array $i): string => sprintf('%s (%s: %d/%d left, %s/day)', $i['name'], $i['code'], (int)$i['available_qty'], (int)$i['total_qty'], format_peso($i['daily_rate'])),
                    array_slice($lowStock, 0, 5)
                );
                $fallback = sprintf(
                    'Active catalog has %d item(s), with %d low-stock item(s) (<= 2 available): %s.',
                    count($rows),
                    count($lowStock),
                    implode('; ', $lowNames)
                );
            } else {
                $sample = array_map(
                    static fn(array $i): string => sprintf('%s (%d/%d avail, %s/day)', $i['name'], (int)$i['available_qty'], (int)$i['total_qty'], format_peso($i['daily_rate'])),
                    array_slice($rows, 0, 4)
                );
                $fallback = sprintf(
                    'All %d active catalog item(s) have healthy stock (> 2 available). Sample items: %s.',
                    count($rows),
                    implode('; ', $sample)
                );
            }

            return ['facts' => implode("\n", $factLines), 'fallback' => $fallback];
        }

        case 'sales': {
            $todayStmt = $pdo->prepare(
                'SELECT COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS rev
                 FROM rentals
                 WHERE DATE(rental_date) = CURDATE()'
            );
            $todayStmt->execute();
            $today = $todayStmt->fetch() ?: ['cnt' => 0, 'rev' => 0];

            $monthStmt = $pdo->prepare(
                'SELECT COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS rev
                 FROM rentals
                 WHERE YEAR(rental_date) = YEAR(CURDATE()) AND MONTH(rental_date) = MONTH(CURDATE())'
            );
            $monthStmt->execute();
            $month = $monthStmt->fetch() ?: ['cnt' => 0, 'rev' => 0];

            $opsStmt = $pdo->prepare(
                "SELECT
                    COALESCE(SUM(CASE WHEN status = 'Borrowed' THEN 1 ELSE 0 END), 0) AS active_borrowed,
                    COALESCE(SUM(CASE WHEN status = 'Borrowed' AND due_date < CURDATE() THEN 1 ELSE 0 END), 0) AS overdue_count
                 FROM rentals"
            );
            $opsStmt->execute();
            $ops = $opsStmt->fetch() ?: ['active_borrowed' => 0, 'overdue_count' => 0];

            $facts = implode("\n", [
                'Sales & Operations Summary:',
                sprintf("- Today's Revenue: %s across %d rental(s).", format_peso($today['rev']), (int)$today['cnt']),
                sprintf("- This Month's Revenue: %s across %d rental(s).", format_peso($month['rev']), (int)$month['cnt']),
                sprintf('- Active Borrowed Rentals: %d', (int)$ops['active_borrowed']),
                sprintf('- Overdue Rentals: %d', (int)$ops['overdue_count']),
            ]);

            $fallback = sprintf(
                "Today's revenue is %s (%d rental(s)). This month's revenue is %s (%d rental(s)). Currently %d active borrowed rental(s) and %d overdue.",
                format_peso($today['rev']),
                (int)$today['cnt'],
                format_peso($month['rev']),
                (int)$month['cnt'],
                (int)$ops['active_borrowed'],
                (int)$ops['overdue_count']
            );

            return ['facts' => $facts, 'fallback' => $fallback];
        }

        case 'risk': {
            $stmt = $pdo->prepare(
                "SELECT r.rental_no, p.full_name AS patron_name, r.due_date, r.total, r.late_risk
                 FROM rentals r
                 INNER JOIN patrons p ON p.id = r.patron_id
                 WHERE r.status = 'Borrowed'
                 ORDER BY r.late_risk DESC, r.due_date ASC
                 LIMIT 5"
            );
            $stmt->execute();
            $rows = $stmt->fetchAll();

            $modelData = load_ml_model_summary();
            $factLines = ['Top Active Borrowed Rentals by Late-Return Risk:'];

            if (empty($rows)) {
                $factLines[] = '- No active borrowed rentals right now.';
            } else {
                foreach ($rows as $row) {
                    $riskVal = $row['late_risk'] !== null ? (float)$row['late_risk'] : 0.0;
                    $tier = $riskVal >= 65.0 ? 'High' : ($riskVal >= 35.0 ? 'Medium' : 'Low');
                    $factLines[] = sprintf(
                        '- %s | Patron: %s | Due: %s | Total: %s | Late Risk: %.1f%% (%s)',
                        $row['rental_no'],
                        $row['patron_name'],
                        $row['due_date'],
                        format_peso($row['total']),
                        $riskVal,
                        $tier
                    );
                }
            }

            $modelSummaryFallback = '';
            if ($modelData !== null) {
                $lr = $modelData['metrics']['logistic_regression'] ?? [];
                $acc = isset($lr['accuracy']) ? round((float)$lr['accuracy'] * 100, 1) . '%' : 'N/A';
                $f1  = isset($lr['f1']) ? round((float)$lr['f1'] * 100, 1) . '%' : 'N/A';
                $auc = isset($lr['roc_auc']) ? round((float)$lr['roc_auc'] * 100, 1) . '%' : 'N/A';
                $n   = (int)($modelData['dataset_size'] ?? 0);

                $factLines[] = sprintf(
                    'ML Model Summary: Logistic Regression (N=%d) | Accuracy: %s | F1: %s | ROC-AUC: %s | Risk tiers: Low <= 34.99%%, Medium 35%%-64.99%%, High >= 65%%.',
                    $n,
                    $acc,
                    $f1,
                    $auc
                );
                $modelSummaryFallback = sprintf(' ML Logistic Regression accuracy: %s (F1: %s, ROC-AUC: %s).', $acc, $f1, $auc);
            }

            if (empty($rows)) {
                $fallback = 'There are no active borrowed rentals to score right now.' . $modelSummaryFallback;
            } else {
                $topParts = array_map(
                    static fn(array $r): string => sprintf(
                        '%s (%s, %.1f%% risk, due %s)',
                        $r['rental_no'],
                        $r['patron_name'],
                        (float)($r['late_risk'] ?? 0),
                        $r['due_date']
                    ),
                    $rows
                );
                $fallback = 'Top active rentals by late-return risk: ' . implode('; ', $topParts) . '.' . $modelSummaryFallback;
            }

            return ['facts' => implode("\n", $factLines), 'fallback' => $fallback];
        }

        case 'patron': {
            $stmt = $pdo->prepare(
                "SELECT
                    p.patron_no,
                    p.full_name,
                    p.affiliation,
                    COUNT(r.id) AS total_rentals,
                    COALESCE(SUM(CASE WHEN r.status = 'Borrowed' THEN 1 ELSE 0 END), 0) AS active_rentals,
                    COALESCE(SUM(CASE
                        WHEN (r.status = 'Borrowed' AND r.due_date < CURDATE())
                          OR (r.status = 'Returned' AND r.return_date IS NOT NULL AND DATE(r.return_date) > r.due_date)
                        THEN 1 ELSE 0
                    END), 0) AS late_count
                 FROM patrons p
                 LEFT JOIN rentals r ON r.patron_id = p.id
                 GROUP BY p.id, p.patron_no, p.full_name, p.affiliation
                 ORDER BY total_rentals DESC, late_count DESC, p.full_name ASC
                 LIMIT 15"
            );
            $stmt->execute();
            $rows = $stmt->fetchAll();

            if (empty($rows)) {
                $msg = 'There are currently no registered patrons in the database.';
                return ['facts' => $msg, 'fallback' => $msg];
            }

            $factLines = [sprintf('Registered Patrons Summary (showing top %d):', count($rows))];
            $fallbackParts = [];
            foreach ($rows as $row) {
                $aff = trim((string)($row['affiliation'] ?? '')) !== '' ? ' (' . $row['affiliation'] . ')' : '';
                $factLines[] = sprintf(
                    '- %s %s%s: %d total rental(s), %d active, %d overdue/late',
                    $row['patron_no'],
                    $row['full_name'],
                    $aff,
                    (int)$row['total_rentals'],
                    (int)$row['active_rentals'],
                    (int)$row['late_count']
                );
                if (count($fallbackParts) < 5) {
                    $fallbackParts[] = sprintf(
                        '%s (%d rental(s), %d late/overdue)',
                        $row['full_name'],
                        (int)$row['total_rentals'],
                        (int)$row['late_count']
                    );
                }
            }

            $fallback = sprintf(
                'Patron rental history (%d patron(s) listed): %s.',
                count($rows),
                implode('; ', $fallbackParts)
            );

            return ['facts' => implode("\n", $factLines), 'fallback' => $fallback];
        }

        case 'policy': {
            $fallback = 'Grimwald Atelier Policy: Rental subtotal is qty × daily_rate × rental_days (minimum 1 day). Cash tendered must be at least the total amount. Overdue returns incur qty × late_fee_per_day × overdue_days. Item stock is automatically restored when a rental is returned.';
            return ['facts' => $policyFacts, 'fallback' => $fallback];
        }

        case 'general':
        default: {
            $opsStmt = $pdo->prepare(
                "SELECT
                    COALESCE(SUM(CASE WHEN status = 'Borrowed' THEN 1 ELSE 0 END), 0) AS active_borrowed,
                    COALESCE(SUM(CASE WHEN status = 'Borrowed' AND due_date < CURDATE() THEN 1 ELSE 0 END), 0) AS overdue_count
                 FROM rentals"
            );
            $opsStmt->execute();
            $ops = $opsStmt->fetch() ?: ['active_borrowed' => 0, 'overdue_count' => 0];

            $todayStmt = $pdo->prepare(
                'SELECT COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS rev
                 FROM rentals
                 WHERE DATE(rental_date) = CURDATE()'
            );
            $todayStmt->execute();
            $today = $todayStmt->fetch() ?: ['cnt' => 0, 'rev' => 0];

            $stockStmt = $pdo->prepare(
                "SELECT
                    COUNT(*) AS active_items,
                    COALESCE(SUM(CASE WHEN available_qty <= 2 THEN 1 ELSE 0 END), 0) AS low_stock_count
                 FROM items
                 WHERE status = 'active'"
            );
            $stockStmt->execute();
            $stock = $stockStmt->fetch() ?: ['active_items' => 0, 'low_stock_count' => 0];

            $facts = implode("\n", [
                'Grimwald Atelier Operational Overview:',
                sprintf('- Active Borrowed Rentals: %d', (int)$ops['active_borrowed']),
                sprintf('- Overdue Rentals: %d', (int)$ops['overdue_count']),
                sprintf("- Today's Revenue: %s (%d rental(s))", format_peso($today['rev']), (int)$today['cnt']),
                sprintf('- Active Catalog Items: %d (%d low-stock with <= 2 available)', (int)$stock['active_items'], (int)$stock['low_stock_count']),
                '',
                $policyFacts,
            ]);

            $fallback = sprintf(
                "Grimwald Atelier Overview: %d active borrowed rental(s), %d overdue, today's revenue %s (%d rental(s)), and %d low-stock item(s) out of %d active catalog items. Ask me about overdue rentals, low stock, revenue, high-risk rentals, patrons, or store policies.",
                (int)$ops['active_borrowed'],
                (int)$ops['overdue_count'],
                format_peso($today['rev']),
                (int)$today['cnt'],
                (int)$stock['low_stock_count'],
                (int)$stock['active_items']
            );

            return ['facts' => $facts, 'fallback' => $fallback];
        }
    }
}

/**
 * Extract plain text reply from a Gemini Interactions API JSON response.
 */
function extract_gemini_text(array $decoded): string
{
    // Primary Interactions API structure: steps[].type === 'model_output' -> content[].text
    if (!empty($decoded['steps']) && is_array($decoded['steps'])) {
        $chunks = [];
        foreach ($decoded['steps'] as $step) {
            if (!is_array($step) || ($step['type'] ?? '') !== 'model_output') {
                continue;
            }
            if (!empty($step['content']) && is_array($step['content'])) {
                foreach ($step['content'] as $block) {
                    if (is_array($block) && ($block['type'] ?? '') === 'text' && isset($block['text'])) {
                        $chunks[] = (string)$block['text'];
                    }
                }
            }
        }
        $joined = trim(implode('', $chunks));
        if ($joined !== '') {
            return $joined;
        }
    }

    // Fallback check: outputs[] array
    if (!empty($decoded['outputs']) && is_array($decoded['outputs'])) {
        $chunks = [];
        foreach ($decoded['outputs'] as $output) {
            if (!is_array($output)) {
                continue;
            }
            if (isset($output['text']) && is_string($output['text'])) {
                $chunks[] = $output['text'];
            } elseif (!empty($output['content']) && is_array($output['content'])) {
                foreach ($output['content'] as $block) {
                    if (is_array($block) && isset($block['text']) && is_string($block['text'])) {
                        $chunks[] = $block['text'];
                    }
                }
            }
        }
        $joined = trim(implode('', $chunks));
        if ($joined !== '') {
            return $joined;
        }
    }

    // Fallback check: top-level output_text
    if (isset($decoded['output_text']) && is_string($decoded['output_text'])) {
        return trim($decoded['output_text']);
    }

    return '';
}

/**
 * Call the modern Gemini Interactions REST API using PHP cURL.
 * Returns extracted text on HTTP 200 success, or null to trigger deterministic SQL fallback.
 */
function call_gemini_interactions(string $apiKey, string $model, string $factsText, string $userRole, string $question): ?string
{
    if ($apiKey === '' || $apiKey === 'YOUR_GEMINI_API_KEY_HERE' || !function_exists('curl_init')) {
        return null;
    }

    $payload = [
        'model' => $model,
        'system_instruction' => 'You are Grimwald Assistant for Grimwald Atelier, a European theatrical costume and curio rental house. Answer concisely (under 120 words) in plain text using ONLY the provided live database facts and store policies. Never invent numbers, patrons, or SQL queries. Use Philippine Peso (₱) for currency.',
        'input' => "LIVE DATABASE FACTS:\n{$factsText}\n\nUSER ROLE: {$userRole}\nUSER QUESTION: {$question}",
        'generation_config' => ['max_output_tokens' => 350],
    ];

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($jsonPayload === false) {
        return null;
    }

    try {
        $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/interactions');
        if ($ch === false) {
            return null;
        }

        $options = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonPayload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $apiKey,
                'Api-Revision: 2026-05-20',
            ],
        ];

        // Windows XAMPP SSL CA bundle handling
        $caCandidates = [
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
        ];
        foreach ($caCandidates as $caPath) {
            if (file_exists($caPath) && is_readable($caPath)) {
                $options[CURLOPT_CAINFO] = $caPath;
                break;
            }
        }

        curl_setopt_array($ch, $options);

        $rawResponse = curl_exec($ch);
        $httpCode    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($rawResponse === false || $httpCode !== 200) {
            return null;
        }

        $decoded = json_decode((string)$rawResponse, true);
        if (!is_array($decoded)) {
            return null;
        }

        $aiText = extract_gemini_text($decoded);
        return $aiText !== '' ? $aiText : null;
    } catch (Throwable) {
        return null;
    }
}

// 3. Detect intent & gather live read-only database facts
$intent = detect_intent($question);
$bundle = gather_intent_facts($pdo, $intent);
$factsText      = $bundle['facts'];
$fallbackAnswer = $bundle['fallback'];

// 4. Call Gemini Interactions API (with seamless deterministic fallback)
$apiKey = trim((string)($APP_CONFIG['gemini']['api_key'] ?? ''));
$model  = trim((string)($APP_CONFIG['gemini']['model'] ?? 'gemini-3.5-flash-lite'));
if ($model === '') {
    $model = 'gemini-3.5-flash-lite';
}

$aiText = call_gemini_interactions($apiKey, $model, $factsText, (string)$user['role'], $question);

if ($aiText !== null) {
    $answer = $aiText;
    $source = 'gemini';
} else {
    $answer = $fallbackAnswer;
    $source = 'fallback';
}

// 5. Audit log the Q&A exchange
$logStmt = $pdo->prepare('INSERT INTO chat_logs (user_id, question, answer) VALUES (?, ?, ?)');
$logStmt->execute([$user['id'], $question, $answer]);

// 6. Return standardized JSON response
json_response(true, 'Assistant replied.', [
    'answer' => $answer,
    'source' => $source,
    'intent' => $intent,
]);
