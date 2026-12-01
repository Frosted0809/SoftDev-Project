<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/common.php';
$admin = require_admin_page();
$pdo   = db();

// --- 1. Safely load trained ML model artifact ---
$modelPath = __DIR__ . '/../ml/model.json';
$model     = null;
$modelLoadError = null;

if (is_file($modelPath) && is_readable($modelPath)) {
    $rawJson = file_get_contents($modelPath);
    $decoded = ($rawJson !== false) ? json_decode($rawJson, true) : null;
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $model = $decoded;
    } else {
        $modelLoadError = 'The file ml/model.json exists but could not be parsed as valid JSON.';
    }
} else {
    $modelLoadError = 'No trained model artifact (ml/model.json) was found yet.';
}

// --- 2. Extract risk thresholds (defaulting to standard Grimwald bands) ---
$thresholds = ($model && is_array($model['thresholds'] ?? null)) ? $model['thresholds'] : [];
$lowMax     = (float)($thresholds['low_max'] ?? 34.99);
$medMax     = (float)($thresholds['medium_max'] ?? $thresholds['med_max'] ?? 64.99);

/**
 * Resolve metrics array for a named model across supported model.json layouts.
 */
function extract_model_metrics(?array $model, string $primaryKey, array $fallbackContainers = []): ?array
{
    if (!$model) {
        return null;
    }
    foreach (['metrics', 'comparison', 'evaluation', 'models'] as $container) {
        if (isset($model[$container][$primaryKey]) && is_array($model[$container][$primaryKey])) {
            return $model[$container][$primaryKey];
        }
    }
    foreach ($fallbackContainers as $key) {
        if (isset($model[$key]) && is_array($model[$key])) {
            if (isset($model[$key]['metrics']) && is_array($model[$key]['metrics'])) {
                return $model[$key]['metrics'];
            }
            if (array_key_exists('accuracy', $model[$key])) {
                return $model[$key];
            }
        }
    }
    return null;
}

/**
 * Format a proportion (0..1) or percentage (0..100) metric cleanly.
 */
function format_pct_metric(mixed $value): string
{
    if ($value === null || !is_numeric($value)) {
        return 'N/A';
    }
    $num = (float)$value;
    if ($num <= 1.0 && $num >= 0.0) {
        return number_format($num * 100.0, 1) . '%';
    }
    return number_format($num, 1) . '%';
}

/**
 * Format ROC-AUC cleanly to 4 decimal places.
 */
function format_auc_metric(mixed $value): string
{
    if ($value === null || !is_numeric($value)) {
        return 'N/A';
    }
    return number_format((float)$value, 4);
}

/**
 * Normalize confusion matrix from 2x2 [[tn, fp], [fn, tp]], flat [tn, fp, fn, tp],
 * or associative {tn, fp, fn, tp} into a clean display string.
 */
function format_confusion_matrix(mixed $cm): string
{
    if (!is_array($cm)) {
        return 'N/A';
    }
    // 2x2 nested array from scikit-learn: [[TN, FP], [FN, TP]]
    if (isset($cm[0], $cm[1]) && is_array($cm[0]) && is_array($cm[1]) && count($cm[0]) >= 2 && count($cm[1]) >= 2) {
        return sprintf(
            '%d / %d / %d / %d',
            (int)$cm[0][0],
            (int)$cm[0][1],
            (int)$cm[1][0],
            (int)$cm[1][1]
        );
    }
    // Associative map
    $lower = array_change_key_case($cm, CASE_LOWER);
    if (isset($lower['tn'], $lower['fp'], $lower['fn'], $lower['tp'])) {
        return sprintf(
            '%d / %d / %d / %d',
            (int)$lower['tn'],
            (int)$lower['fp'],
            (int)$lower['fn'],
            (int)$lower['tp']
        );
    }
    // Flat 4-element list
    if (isset($cm[0], $cm[1], $cm[2], $cm[3])) {
        return sprintf(
            '%d / %d / %d / %d',
            (int)$cm[0],
            (int)$cm[1],
            (int)$cm[2],
            (int)$cm[3]
        );
    }
    return 'N/A';
}

/**
 * Return Bootstrap badge class, band text, and formatted score for late_risk.
 *
 * @return array{0: string, 1: string, 2: string} [badgeClass, bandLabel, scoreText]
 */
function ml_risk_badge(mixed $lateRisk, float $lowMax, float $medMax): array
{
    if ($lateRisk === null || $lateRisk === '') {
        return ['bg-secondary', 'N/A', '—'];
    }
    $score     = (float)$lateRisk;
    $scoreText = number_format($score, 1) . '%';
    if ($score <= $lowMax) {
        return ['bg-success', 'Low', $scoreText];
    }
    if ($score <= $medMax) {
        return ['bg-warning text-dark', 'Medium', $scoreText];
    }
    return ['bg-danger', 'High', $scoreText];
}

// Extract comparison metrics and feature weights when model is available
$lrMetrics = extract_model_metrics($model, 'logistic_regression', ['logistic_regression', 'metrics']);
$dtMetrics = extract_model_metrics($model, 'decision_tree', ['decision_tree', 'benchmark', 'decision_tree_metrics']);

$featureRows   = [];
$chartLabels   = [];
$chartWeights  = [];
$chartColors   = [];

if ($model && is_array($model['feature_names'] ?? null) && is_array($model['coefficients'] ?? null)) {
    $names  = $model['feature_names'];
    $labels = is_array($model['feature_labels'] ?? null) ? $model['feature_labels'] : [];
    $coefs  = $model['coefficients'];
    $means  = is_array($model['means'] ?? null) ? $model['means'] : [];
    $scales = is_array($model['scales'] ?? null) ? $model['scales'] : [];

    foreach ($names as $i => $fname) {
        $label = (isset($labels[$i]) && trim((string)$labels[$i]) !== '')
            ? (string)$labels[$i]
            : ucwords(str_replace('_', ' ', (string)$fname));
        $coef  = isset($coefs[$i]) ? (float)$coefs[$i] : 0.0;
        $mean  = isset($means[$i]) ? (float)$means[$i] : 0.0;
        $scale = isset($scales[$i]) ? (float)$scales[$i] : 1.0;

        $featureRows[] = [
            'name'  => (string)$fname,
            'label' => $label,
            'coef'  => $coef,
            'mean'  => $mean,
            'scale' => $scale,
        ];
        $chartLabels[]  = $label;
        $chartWeights[] = round($coef, 4);
        // Crimson for positive weights (increases late risk), Grimwald Emerald for negative (decreases risk)
        $chartColors[]  = $coef >= 0.0 ? '#B42318' : '#1B4332';
    }
}

// --- 3. Query Live At-Risk Active Rentals (parameterized PDO statement) ---
$stmt = $pdo->prepare(
    'SELECT r.id, r.rental_no, r.event_venue, r.due_date, r.total, r.late_risk,
            p.full_name AS patron_name,
            u.full_name AS staff_name,
            CASE WHEN r.due_date < CURDATE() THEN 1 ELSE 0 END AS is_overdue
     FROM rentals r
     INNER JOIN patrons p ON p.id = r.patron_id
     INNER JOIN users u ON u.id = r.staff_id
     WHERE r.status = ?
     ORDER BY r.late_risk DESC, r.due_date ASC'
);
$stmt->execute(['Borrowed']);
$activeRentals = $stmt->fetchAll();

// Summary KPIs for active borrowed rentals
$highRiskCount   = 0;
$mediumRiskCount = 0;
$overdueCount    = 0;
foreach ($activeRentals as $ar) {
    if ((int)$ar['is_overdue'] === 1) {
        $overdueCount++;
    }
    if ($ar['late_risk'] !== null && $ar['late_risk'] !== '') {
        $sc = (float)$ar['late_risk'];
        if ($sc > $medMax) {
            $highRiskCount++;
        } elseif ($sc > $lowMax) {
            $mediumRiskCount++;
        }
    }
}

render_header('ML Risk Insights', 'ml', $admin);
?>

<!-- Active Risk Summary KPIs -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="ga-card p-3 h-100">
      <div class="ga-kpi-label">Active Borrowed Rentals</div>
      <div class="ga-kpi-value mt-1"><?= count($activeRentals) ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="ga-card p-3 h-100">
      <div class="ga-kpi-label">High-Risk Rentals</div>
      <div class="ga-kpi-value mt-1<?= $highRiskCount > 0 ? ' text-danger' : '' ?>"><?= $highRiskCount ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="ga-card p-3 h-100">
      <div class="ga-kpi-label">Medium-Risk Rentals</div>
      <div class="ga-kpi-value mt-1<?= $mediumRiskCount > 0 ? ' text-warning' : '' ?>"><?= $mediumRiskCount ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="ga-card p-3 h-100">
      <div class="ga-kpi-label">Currently Overdue</div>
      <div class="ga-kpi-value mt-1<?= $overdueCount > 0 ? ' text-danger' : '' ?>"><?= $overdueCount ?></div>
    </div>
  </div>
</div>

<?php if ($model === null): ?>
  <!-- Missing Model Warning Card -->
  <div class="ga-card p-4 mb-4 border-warning" style="border-left: 5px solid var(--ga-gold);">
    <div class="d-flex align-items-start gap-3">
      <div>
        <h2 class="h5 ga-serif mb-2 text-dark">Late-Return Risk Model Not Yet Trained</h2>
        <p class="small text-muted mb-2"><?= e($modelLoadError) ?></p>
        <p class="small mb-2">
          Run the offline Python training pipeline from the project root to generate the synthetic bootstrap dataset
          and export <code>ml/model.json</code>:
        </p>
        <pre class="bg-light border rounded p-2 small mb-2"><code>python ml/generate_seed_data.py
python ml/train.py</code></pre>
        <p class="small text-muted mb-0">
          Once <code>ml/model.json</code> is present, this page will display evaluation metrics, feature coefficients,
          and live risk scoring via <code>api/ml/risk.php</code> will activate automatically.
        </p>
      </div>
    </div>
  </div>
<?php else: ?>
  <!-- (a) Academic Honesty & Model Info Banner -->
  <div class="ga-card p-4 mb-4" style="border-left: 5px solid var(--ga-emerald); background: linear-gradient(90deg, rgba(27,67,50,0.04) 0%, #ffffff 45%);">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div>
        <span class="badge mb-1" style="background-color: var(--ga-emerald); color: var(--ga-gold);">Active Production Model</span>
        <h2 class="h5 ga-serif mb-0"><?= e($model['model_type'] ?? 'Logistic Regression (Standardized)') ?></h2>
      </div>
      <div class="text-md-end small text-muted">
        <div>Trained At: <strong class="text-dark"><?= e($model['trained_at'] ?? 'N/A') ?></strong></div>
        <div>
          Risk Bands:
          <span class="badge bg-success">Low &le; <?= e(number_format($lowMax, 1)) ?>%</span>
          <span class="badge bg-warning text-dark">Med &le; <?= e(number_format($medMax, 1)) ?>%</span>
          <span class="badge bg-danger">High &gt; <?= e(number_format($medMax, 1)) ?>%</span>
        </div>
      </div>
    </div>

    <div class="row g-3 small mb-3">
      <div class="col-sm-4">
        <div class="p-2 rounded bg-light border">
          <div class="text-muted text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.5px;">Train / Test Split</div>
          <div class="fw-semibold fs-6 text-dark">
            <?= e($model['train_size'] ?? 'N/A') ?> train / <?= e($model['test_size'] ?? 'N/A') ?> test
          </div>
        </div>
      </div>
      <div class="col-sm-4">
        <div class="p-2 rounded bg-light border">
          <div class="text-muted text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.5px;">Late-Return Positive Rate</div>
          <div class="fw-semibold fs-6 text-dark">
            <?= e(format_pct_metric($model['positive_rate'] ?? null)) ?>
          </div>
        </div>
      </div>
      <div class="col-sm-4">
        <div class="p-2 rounded bg-light border">
          <div class="text-muted text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.5px;">Model Intercept (&beta;<sub>0</sub>)</div>
          <div class="fw-semibold fs-6 text-dark">
            <?= isset($model['intercept']) && is_numeric($model['intercept']) ? e(number_format((float)$model['intercept'], 4)) : 'N/A' ?>
          </div>
        </div>
      </div>
    </div>

    <div class="alert alert-warning mb-0 py-2 px-3 small" role="note">
      <strong>Academic Honesty &amp; Dataset Disclosure:</strong>
      <?= e($model['dataset_note'] ?? 'This model was trained on synthetic bootstrap historical rental data generated for Grimwald Atelier coursework and demonstration purposes, and can be retrained on real production rental records as transaction history accumulates.') ?>
    </div>
  </div>

  <!-- (b) Model Comparison Table -->
  <div class="ga-card p-3 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
      <div>
        <h2 class="h6 ga-serif mb-0">Model Evaluation &amp; Benchmark Comparison</h2>
        <div class="small text-muted">Hold-out test-set performance comparing the deployed Logistic Regression model against a Decision Tree benchmark.</div>
      </div>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle small mb-0">
        <thead class="table-light">
          <tr>
            <th>Model</th>
            <th>Role</th>
            <th class="text-end">Accuracy</th>
            <th class="text-end">Precision</th>
            <th class="text-end">Recall</th>
            <th class="text-end">F1-Score</th>
            <th class="text-end">ROC-AUC</th>
            <th class="text-center">Confusion Matrix (TN / FP / FN / TP)</th>
          </tr>
        </thead>
        <tbody>
          <tr class="table-success" style="--bs-table-bg: rgba(27, 67, 50, 0.06);">
            <td class="fw-semibold">Logistic Regression</td>
            <td><span class="badge" style="background-color: var(--ga-emerald); color: var(--ga-gold);">Active Production</span></td>
            <td class="text-end fw-semibold"><?= e(format_pct_metric($lrMetrics['accuracy'] ?? null)) ?></td>
            <td class="text-end"><?= e(format_pct_metric($lrMetrics['precision'] ?? null)) ?></td>
            <td class="text-end"><?= e(format_pct_metric($lrMetrics['recall'] ?? null)) ?></td>
            <td class="text-end"><?= e(format_pct_metric($lrMetrics['f1'] ?? $lrMetrics['f1_score'] ?? null)) ?></td>
            <td class="text-end fw-semibold"><?= e(format_auc_metric($lrMetrics['roc_auc'] ?? $lrMetrics['auc'] ?? null)) ?></td>
            <td class="text-center font-monospace"><?= e(format_confusion_matrix($lrMetrics['confusion_matrix'] ?? null)) ?></td>
          </tr>
          <tr>
            <td class="fw-semibold">Decision Tree</td>
            <td><span class="badge bg-secondary">Benchmark</span></td>
            <td class="text-end fw-semibold"><?= e(format_pct_metric($dtMetrics['accuracy'] ?? null)) ?></td>
            <td class="text-end"><?= e(format_pct_metric($dtMetrics['precision'] ?? null)) ?></td>
            <td class="text-end"><?= e(format_pct_metric($dtMetrics['recall'] ?? null)) ?></td>
            <td class="text-end"><?= e(format_pct_metric($dtMetrics['f1'] ?? $dtMetrics['f1_score'] ?? null)) ?></td>
            <td class="text-end fw-semibold"><?= e(format_auc_metric($dtMetrics['roc_auc'] ?? $dtMetrics['auc'] ?? null)) ?></td>
            <td class="text-center font-monospace"><?= e(format_confusion_matrix($dtMetrics['confusion_matrix'] ?? null)) ?></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- (c) Feature Weights Section -->
  <div class="row g-3 mb-4">
    <div class="col-lg-6">
      <div class="ga-card p-3 h-100 d-flex flex-column">
        <div class="mb-2">
          <h2 class="h6 ga-serif mb-1">Standardized Feature Weights</h2>
          <div class="small text-muted">
            <span class="text-danger fw-semibold">Positive (+)</span> increases late-return risk;
            <span style="color: var(--ga-emerald);" class="fw-semibold">Negative (&minus;)</span> decreases late-return risk.
          </div>
        </div>
        <div class="flex-grow-1 d-flex align-items-center">
          <canvas id="featureWeightsChart" height="220"></canvas>
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="ga-card p-3 h-100">
        <h2 class="h6 ga-serif mb-3">Feature Standardization Parameters</h2>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle small mb-0">
            <thead class="table-light">
              <tr>
                <th>Feature</th>
                <th class="text-end">Coefficient</th>
                <th class="text-center">Effect</th>
                <th class="text-end">Mean</th>
                <th class="text-end">Scale (&sigma;)</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$featureRows): ?>
                <tr>
                  <td colspan="5" class="text-center text-muted py-4">No feature coefficients found in model.json.</td>
                </tr>
              <?php endif; ?>
              <?php foreach ($featureRows as $fr): ?>
                <?php
                  $isPositive = $fr['coef'] >= 0.0;
                  $coefStr    = ($isPositive ? '+' : '') . number_format($fr['coef'], 4);
                ?>
                <tr>
                  <td>
                    <div class="fw-semibold"><?= e($fr['label']) ?></div>
                    <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= e($fr['name']) ?></div>
                  </td>
                  <td class="text-end font-monospace fw-semibold <?= $isPositive ? 'text-danger' : 'text-success' ?>">
                    <?= e($coefStr) ?>
                  </td>
                  <td class="text-center">
                    <?php if ($isPositive): ?>
                      <span class="badge bg-danger-subtle text-danger border border-danger-subtle">+ Risk</span>
                    <?php else: ?>
                      <span class="badge bg-success-subtle text-success border border-success-subtle">&minus; Risk</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end font-monospace"><?= e(number_format($fr['mean'], 3)) ?></td>
                  <td class="text-end font-monospace"><?= e(number_format($fr['scale'], 3)) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- (d) Live At-Risk Active Rentals Table (always rendered) -->
<div class="ga-card p-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
    <div>
      <h2 class="h6 ga-serif mb-0">Live At-Risk Active Rentals</h2>
      <div class="small text-muted">Currently borrowed rentals ordered by predicted late-return risk score (highest first) and earliest due date.</div>
    </div>
    <a href="transactions.php" class="btn btn-sm btn-ga">View All Transactions</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle small mb-0">
      <thead class="table-light">
        <tr>
          <th>Rental #</th>
          <th>Patron</th>
          <th>Venue</th>
          <th>Due Date</th>
          <th class="text-end">Total</th>
          <th class="text-center">Overdue Flag</th>
          <th class="text-center">Late Risk</th>
          <th class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$activeRentals): ?>
          <tr>
            <td colspan="8" class="text-center text-muted py-4">No active borrowed rentals right now.</td>
          </tr>
        <?php endif; ?>
        <?php foreach ($activeRentals as $r): ?>
          <?php [$badgeClass, $bandLabel, $scoreText] = ml_risk_badge($r['late_risk'], $lowMax, $medMax); ?>
          <tr>
            <td>
              <div class="fw-semibold"><?= e($r['rental_no']) ?></div>
              <div class="text-muted" style="font-size: 0.75rem;">Staff: <?= e($r['staff_name']) ?></div>
            </td>
            <td><?= e($r['patron_name']) ?></td>
            <td><?= e($r['event_venue']) ?></td>
            <td class="<?= (int)$r['is_overdue'] === 1 ? 'text-danger fw-semibold' : '' ?>">
              <?= e($r['due_date']) ?>
            </td>
            <td class="text-end fw-semibold"><?= peso($r['total']) ?></td>
            <td class="text-center">
              <?php if ((int)$r['is_overdue'] === 1): ?>
                <span class="badge bg-danger">Overdue</span>
              <?php else: ?>
                <span class="badge bg-light text-dark border">On Schedule</span>
              <?php endif; ?>
            </td>
            <td class="text-center">
              <span class="badge <?= e($badgeClass) ?>">
                <?= e($bandLabel) ?><?= $scoreText !== '—' ? ' (' . e($scoreText) . ')' : '' ?>
              </span>
            </td>
            <td class="text-end">
              <a class="btn btn-sm btn-outline-dark" href="receipt.php?id=<?= (int)$r['id'] ?>">Receipt</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($model !== null && count($chartLabels) > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
  const labels  = <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const weights = <?= json_encode($chartWeights, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const colors  = <?= json_encode($chartColors, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  new Chart(document.getElementById('featureWeightsChart'), {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [{
        label: 'Standardized Coefficient',
        data: weights,
        backgroundColor: colors,
        borderRadius: 4
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: function (ctx) {
              const v = ctx.parsed.x;
              const sign = v >= 0 ? '+' : '';
              const dir = v >= 0 ? 'increases late risk' : 'decreases late risk';
              return ' ' + sign + v.toFixed(4) + ' (' + dir + ')';
            }
          }
        }
      },
      scales: {
        x: {
          title: {
            display: true,
            text: 'Standardized Log-Odds Weight'
          },
          grid: {
            color: function (ctx) {
              return ctx.tick && ctx.tick.value === 0 ? '#1C1B18' : 'rgba(0,0,0,0.06)';
            }
          }
        }
      }
    }
  });
})();
</script>
<?php endif; ?>

<?php render_footer(); ?>
