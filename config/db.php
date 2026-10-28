<?php
/**
 * Easy Essen - Database Configuration & PDO Connection
 * Food Ordering Web Application (Agile Software Development)
 *
 * Requirements Met:
 * - Uses PDO prepared statements (emulate_prepares = false)
 * - Protects credentials: supports environment variables and does not hardcode production passwords
 * - Uses Thai Baht (THB) currency constants & formatting helpers
 */

// Define application currency
define('APP_CURRENCY_CODE', 'THB');
define('APP_CURRENCY_SYMBOL', '฿');

/**
 * Retrieve database configuration parameters.
 * Reads environment variables when available; falls back to local XAMPP defaults.
 * NEVER hardcode production credentials in source control.
 *
 * @return array
 */
function getDbConfig(): array
{
    return [
        'host'    => getenv('DB_HOST') !== false ? getenv('DB_HOST') : 'localhost',
        'port'    => getenv('DB_PORT') !== false ? getenv('DB_PORT') : '3306',
        'dbname'  => getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'easy_essen',
        'user'    => getenv('DB_USER') !== false ? getenv('DB_USER') : 'root',
        'pass'    => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
        'charset' => getenv('DB_CHARSET') !== false ? getenv('DB_CHARSET') : 'utf8mb4',
    ];
}

/**
 * Returns a shared PDO database connection instance.
 * Configured with strict error reporting and prepared statement emulation disabled
 * for security against SQL injection.
 *
 * @return PDO
 * @throws PDOException
 */
function getDbConnection(): PDO
{
    static $pdoInstance = null;

    if ($pdoInstance === null) {
        $config = getDbConfig();

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['dbname'],
            $config['charset']
        );

        $options = [
            // Throw exceptions on SQL errors for robust error handling
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // Fetch rows as associative arrays by default
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Ensure native prepared statements are used (never emulate)
            PDO::ATTR_EMULATE_PREPARES   => false,
            // Enforce MySQL utf8mb4 connection
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$config['charset']} COLLATE {$config['charset']}_unicode_ci",
        ];

        try {
            $pdoInstance = new PDO($dsn, $config['user'], $config['pass'], $options);
        } catch (PDOException $e) {
            // Log real error for debugging without leaking sensitive DB credentials to end-users
            error_log('Database Connection Error: ' . $e->getMessage());

            // Check if request is an API request or webpage
            $isJson = isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false;
            if ($isJson) {
                http_response_code(500);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'success' => false,
                    'error'   => 'Database connection failed. Please ensure the database server is running and schema is imported.'
                ]);
                exit;
            }

            throw new PDOException(
                'Could not connect to Easy Essen database. Please verify MySQL service is running and schema.sql has been imported into phpMyAdmin.'
            );
        }
    }

    return $pdoInstance;
}

/**
 * Helper function to format prices in Thai Baht (THB).
 *
 * @param float|int|string $amount Price amount
 * @param bool $includeSymbol Whether to prefix with currency symbol (฿)
 * @return string Formatted string, e.g. "฿65.00" or "65.00 THB"
 */
function formatPrice($amount, bool $includeSymbol = true): string
{
    $formatted = number_format((float)$amount, 2);
    return $includeSymbol ? (APP_CURRENCY_SYMBOL . $formatted) : ($formatted . ' ' . APP_CURRENCY_CODE);
}

/**
 * Standard JSON response helper for future AJAX / API endpoints
 * (US-01, US-02, US-03).
 *
 * @param mixed $data
 * @param int $statusCode
 * @return void
 */
function sendJsonResponse($data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
