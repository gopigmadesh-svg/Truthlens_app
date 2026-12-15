
<?php
@date_default_timezone_set(getenv("TRUTHLENS_TIMEZONE") ?: "Asia/Kolkata");
ini_set("display_errors", "0");
ini_set("log_errors", "1");
mysqli_report(MYSQLI_REPORT_OFF);

$host = getenv("TRUTHLENS_DB_HOST") ?: "localhost";
$username = getenv("TRUTHLENS_DB_USER") ?: "root";
$password = getenv("TRUTHLENS_DB_PASSWORD");
$database = getenv("TRUTHLENS_DB_NAME") ?: "truthlense";
$port = (int)(getenv("TRUTHLENS_DB_PORT") ?: 3306);

if ($password === false) {
    $password = "";
}

$conn = @new mysqli($host, $username, $password, $database, $port);
if ($conn->connect_errno) {
    error_log("TruthLens database connection failed: " . $conn->connect_error);
    http_response_code(500);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

if (!$conn->set_charset("utf8mb4")) {
    error_log("TruthLens database charset setup failed: " . $conn->error);
    $conn->close();
    http_response_code(500);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}
?>