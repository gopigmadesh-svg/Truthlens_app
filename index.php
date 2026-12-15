<?php
header("Content-Type: application/json; charset=UTF-8");
echo json_encode([
    "success" => true,
    "service" => "TruthLens PHP Backend API",
    "status" => "online",
    "timestamp" => date("Y-m-d H:i:s")
], JSON_UNESCAPED_SLASHES);
