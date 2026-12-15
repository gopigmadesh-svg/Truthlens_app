<?php
header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

if ($_SERVER["REQUEST_METHOD"] !== "GET" && $_SERVER["REQUEST_METHOD"] !== "HEAD") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "GET or HEAD method required",
        "data" => null
    ]);
    exit;
}

echo json_encode([
    "success" => true,
    "message" => "TruthLens backend reachable",
    "data" => [
        "status" => "ok",
        "service" => "truthlens-php"
    ]
]);
