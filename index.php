<?php
// REQUIREMENTS (server-side):
// - PHP with cURL enabled
// - Simple HTML DOM library file in the same folder: simple_html_dom.php
// - MySQL database "buywise" with table "search_logs" (schema in schema.sql)

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/simple_html_dom.php'; // download from official repo and place here

/**
 * Perform an HTTP GET request using cURL and return body.
 */
function httpGet($url)
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (PriceComparisonBot)',
        CURLOPT_TIMEOUT        => 15,
    ]);

    $html = curl_exec($ch);

    if (curl_errno($ch)) {
        curl_close($ch);
        return null;
    }

    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($status >= 200 && $status < 300) {
        return $html;
    }

    return null;
}

/**
 * Helper to clean price string (₹12,345 -> 12345.00).
 */
function normalizePrice($priceText)
{
    // Remove any non-digit or dot characters
    $clean = preg_replace('/[^\d.]/', '', $priceText);
    return $clean !== '' ? (float)$clean : null;
}

/**
 * Parse Amazon search result page.
 * NOTE: Amazon markup changes frequently; you may need to update selectors.
 */
function fetchFromAmazon($query)
{
    $url = 'https://www.amazon.in/s?k=' . urlencode($query);
    $htmlStr = httpGet($url);
    if (!$htmlStr) {
        return ['site' => 'Amazon', 'title' => 'Error fetching data', 'price' => null, 'url' => $url];
    }

    $dom = str_get_html($htmlStr);
    if (!$dom) {
        return ['site' => 'Amazon', 'title' => 'Error parsing HTML', 'price' => null, 'url' => $url];
    }

    // Example selectors: may need adjustment
    $product = $dom->find('div.s-result-item[data-component-type="s-search-result"]', 0);
    if (!$product) {
        return ['site' => 'Amazon', 'title' => 'No result found', 'price' => null, 'url' => $url];
    }

    $titleEl = $product->find('h2 a span', 0);
    $priceEl = $product->find('span.a-price span.a-offscreen', 0);
    $linkEl  = $product->find('h2 a', 0);

    $title = $titleEl ? trim($titleEl->plaintext) : 'Unknown';
    $priceText = $priceEl ? $priceEl->plaintext : null;
    $productUrl = $linkEl ? ('https://www.amazon.in' . $linkEl->href) : $url;

    $price = $priceText ? normalizePrice($priceText) : null;

    return [
        'site'  => 'Amazon',
        'title' => $title,
        'price' => $price,
        'url'   => $productUrl,
    ];
}

/**
 * Parse Flipkart search result page.
 */
function fetchFromFlipkart($query)
{
    $url = 'https://www.flipkart.com/search?q=' . urlencode($query);
    $htmlStr = httpGet($url);
    if (!$htmlStr) {
        return ['site' => 'Flipkart', 'title' => 'Error fetching data', 'price' => null, 'url' => $url];
    }

    $dom = str_get_html($htmlStr);
    if (!$dom) {
        return ['site' => 'Flipkart', 'title' => 'Error parsing HTML', 'price' => null, 'url' => $url];
    }

    // Example selectors: product listed in div[role=main]
    $product = $dom->find('div._1AtVbE section div a', 0);
    if (!$product) {
        // Another common layout
        $product = $dom->find('div._1AtVbE div._13oc-S div a', 0);
    }
    if (!$product) {
        return ['site' => 'Flipkart', 'title' => 'No result found', 'price' => null, 'url' => $url];
    }

    $titleEl = $product->find('div._4rR01T', 0) ?: $product->find('div._4rR01T, div.s1Q9rs', 0);
    $priceEl = $product->find('div._30jeq3._1_WHN1', 0) ?: $product->find('div._30jeq3', 0);

    $title = $titleEl ? trim($titleEl->plaintext) : 'Unknown';
    $priceText = $priceEl ? $priceEl->plaintext : null;
    $productUrl = 'https://www.flipkart.com' . $product->href;

    $price = $priceText ? normalizePrice($priceText) : null;

    return [
        'site'  => 'Flipkart',
        'title' => $title,
        'price' => $price,
        'url'   => $productUrl,
    ];
}

/**
 * Parse Snapdeal search result page.
 */
function fetchFromSnapdeal($query)
{
    $url = 'https://www.snapdeal.com/search?keyword=' . urlencode($query);
    $htmlStr = httpGet($url);
    if (!$htmlStr) {
        return ['site' => 'Snapdeal', 'title' => 'Error fetching data', 'price' => null, 'url' => $url];
    }

    $dom = str_get_html($htmlStr);
    if (!$dom) {
        return ['site' => 'Snapdeal', 'title' => 'Error parsing HTML', 'price' => null, 'url' => $url];
    }

    $product = $dom->find('div.product-tuple-listing', 0);
    if (!$product) {
        return ['site' => 'Snapdeal', 'title' => 'No result found', 'price' => null, 'url' => $url];
    }

    $titleEl = $product->find('p.product-title', 0);
    $priceEl = $product->find('span.product-price', 0);
    $linkEl  = $product->find('a.dp-widget-link', 0);

    $title = $titleEl ? trim($titleEl->plaintext) : 'Unknown';
    $priceText = $priceEl ? $priceEl->plaintext : null;
    $productUrl = $linkEl ? $linkEl->href : $url;

    $price = $priceText ? normalizePrice($priceText) : null;

    return [
        'site'  => 'Snapdeal',
        'title' => $title,
        'price' => $price,
        'url'   => $productUrl,
    ];
}

// Handle form submission
$results = [];
$error   = '';
$productName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $productName = trim($_POST['product_name'] ?? '');

    if ($productName === '') {
        $error = 'Please enter a product name.';
    } else {
        // Log search into DB
        logSearch($productName);

        // Fetch prices from all sites
        $results[] = fetchFromAmazon($productName);
        $results[] = fetchFromFlipkart($productName);
        $results[] = fetchFromSnapdeal($productName);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>BuyWise - Price Comparison</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="app-container">
    <header class="app-header">
        <h1>BuyWise</h1>
        <p>Compare product prices across Amazon, Flipkart and Snapdeal.</p>
    </header>

    <main>
        <section class="search-section">
            <form method="post" id="searchForm">
                <label for="product_name">Product name</label>
                <div class="search-row">
                    <input type="text" id="product_name" name="product_name"
                           placeholder="e.g. iPhone 15, Samsung TV"
                           value="<?php echo htmlspecialchars($productName); ?>">
                    <button type="submit">Compare</button>
                </div>
                <?php if ($error): ?>
                    <p class="error"><?php echo htmlspecialchars($error); ?></p>
                <?php endif; ?>
            </form>
        </section>

        <?php if (!empty($results)): ?>
            <section class="results-section">
                <h2>Results</h2>
                <div class="cards">
                    <?php foreach ($results as $row): ?>
                        <article class="card">
                            <h3><?php echo htmlspecialchars($row['site']); ?></h3>
                            <p class="title">
                                <?php echo htmlspecialchars($row['title']); ?>
                            </p>
                            <p class="price">
                                <?php
                                if (is_null($row['price'])) {
                                    echo 'Price not available';
                                } else {
                                    echo '₹ ' . number_format($row['price'], 2);
                                }
                                ?>
                            </p>
                            <a class="btn-buy" href="<?php echo htmlspecialchars($row['url']); ?>" target="_blank">
                                View on <?php echo htmlspecialchars($row['site']); ?>
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <footer class="app-footer">
        <small>Educational demo. Real sites may change their HTML, so selectors may need updates.</small>
    </footer>
</div>

<script src="script.js"></script>
</body>
</html>

