<?php
// product_recommendation.php
// Put this file in your project root (same folder as header.php, nav.php, footer.php)
// It expects: ML/product_recommendation/products.csv and ML/product_recommendation/recommend_products.py

// ------------------- CONFIG -------------------
$csv_path = __DIR__ . '/ML/product_recommendation/products.csv';
$python_bin = 'python3'; // change to 'python' if needed
$python_script = __DIR__ . '/ML/product_recommendation/recommend_products.py';

// If you want to FORCE PHP-only mode (no python exec), set to true.
// Some hosts disable exec() — set to true to use PHP lookup only.
// If false, page will try python call, then fallback to PHP if python fails.
$force_php_only = true;
// ----------------- END CONFIG -----------------

// Load CSV into PHP array: crop => [product1, product2, ...]
function load_product_data($csv_path) {
    $data = [];
    if (!file_exists($csv_path)) return $data;
    if (($f = fopen($csv_path, 'r')) !== false) {
        $header = fgetcsv($f); // skip header if present (crop,products)
        while (($row = fgetcsv($f)) !== false) {
            if (count($row) < 2) continue;
            $crop = strtolower(trim($row[0]));
            $products = array_map('trim', explode(';', $row[1]));
            if ($crop) $data[$crop] = $products;
        }
        fclose($f);
    }
    return $data;
}

$product_data = load_product_data($csv_path);
$crops = array_keys($product_data);
sort($crops);

// Form state
$selected_crop = "";
$error_msg = "";
$result_json = null;
$products = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['selected_crop'])) {
    $selected_crop = trim($_POST['selected_crop']);

    if ($selected_crop === '') {
        $error_msg = "Please choose a crop.";
    } else {
        // If forced PHP-only, skip python and use product_data
        if ($force_php_only) {
            $key = strtolower($selected_crop);
            if (isset($product_data[$key])) {
                $products = $product_data[$key];
                $result_json = ['crop' => $key, 'products' => $products];
            } else {
                $error_msg = "No product suggestions found for " . htmlspecialchars($selected_crop);
            }
        } else {
            // Try calling python script
            // Build safe command
            $cmd = escapeshellcmd($python_bin) . ' ' . escapeshellarg($python_script) . ' --crop ' . escapeshellarg($selected_crop);

            $out_lines = [];
            $ret = 0;
            // run command and capture stdout/stderr
            @exec($cmd . ' 2>&1', $out_lines, $ret);

            $out = implode("\n", $out_lines);
            $decoded = json_decode($out, true);

            if ($decoded === null) {
                // Python call may be blocked or errored — fallback to PHP-only lookup
                if (isset($product_data[strtolower($selected_crop)])) {
                    $products = $product_data[strtolower($selected_crop)];
                    $result_json = ['crop' => strtolower($selected_crop), 'products' => $products];
                    // Optional: set a warning that python failed
                    $error_msg = "Warning: Python recommender unavailable; using PHP lookup fallback.";
                } else {
                    // No match in PHP data either — show the python raw output for debugging
                    $error_msg = "Product recommender error: " . htmlspecialchars($out ?: "No output from python script. Check server logs or set \$force_php_only = true for a PHP-only fallback.");
                }
            } else {
                if (isset($decoded['error'])) {
                    $error_msg = "Error: " . htmlspecialchars($decoded['error']);
                } else {
                    $result_json = $decoded;
                    $products = isset($decoded['products']) ? $decoded['products'] : [];
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html>
  <!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<!-- jQuery + Select2 JS -->
<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<?php include('header.php'); ?>
<body class="bg-white" id="top">
<?php include('nav.php'); ?>

<div class="wrapper">
  <section class="section section-shaped section-lg">
    <div class="shape shape-style-1 shape-primary">
      <span></span><span></span><span></span><span></span><span></span>
    </div>

    <div class="container-fluid ">
      <div class="row">
        <div class="col-md-8 mx-auto text-center">
          <span class="badge badge-danger badge-pill mb-3">Recommendation</span>
        </div>
      </div>

      <div class="row row-content">
        <div class="col-md-12 mb-3">
          <div class="card text-white bg-gradient-success mb-3">
            <form role="form" action="#" method="post">
              <div class="card-header">
                <span class=" text-info display-4">Product Recommendation</span>
                <span class="pull-right">
                  <button type="submit" name="Crop_Recommend" class="btn btn-warning btn-submit">SUBMIT</button>
                </span>
              </div>

              <div class="card-body text-dark">
                <div class="form-group">
    <label for="selected_crop"><b>Select or Search Crop</b></label>
    <select id="selected_crop" name="selected_crop" class="form-control crop-select" required>
        <option value="">-- Type to Search --</option>
        <?php foreach ($crops as $c): ?>
            <option value="<?php echo htmlspecialchars($c); ?>">
                <?php echo htmlspecialchars(ucfirst($c)); ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>

              </div>
            </form>
          </div>

          <div class="card text-white bg-gradient-success mb-3">
            <div class="card-header">
              <span class=" text-success display-4">Result</span>
            </div>

            <div class="card-body text-dark">
              <?php if ($error_msg): ?>
                <div class="alert alert-warning"><?php echo $error_msg; ?></div>
              <?php endif; ?>

              <?php if ($result_json): ?>
                <h4>Suggestions for <b><?php echo htmlspecialchars(ucfirst($result_json['crop'])); ?></b>:</h4>

                <?php if (!empty($result_json['products'])): ?>
                  <div class="row mt-3">
                    <?php foreach ($result_json['products'] as $prod): ?>
                      <div class="col-md-3 col-sm-6 mb-3">
                        <div class="card">
                          <div class="card-body text-center prod-card">
                            <strong><?php echo htmlspecialchars($prod); ?></strong>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php else: ?>
                  <div class="alert alert-info">No product suggestions found for <?php echo htmlspecialchars($result_json['crop']); ?>.</div>
                <?php endif; ?>

              <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
                <div class="alert alert-info">No suggestions found.</div>
              <?php else: ?>
                <p class="text-muted">Select a crop and submit to see product suggestions.</p>
              <?php endif; ?>
            </div>
          </div>

        </div>
      </div>
    </div>
  </section>
</div>

<?php require("footer.php"); ?>
<script>
$(document).ready(function() {
    $('.crop-select').select2({
        placeholder: "Search or select a crop",
        allowClear: true,
        width: '100%'
    });
});
</script>

</body>
</html>
