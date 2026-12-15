<?php
header("Content-Type: application/json; charset=UTF-8");
http_response_code(410);
echo json_encode([
    "success" => false,
    "message" => "This endpoint is deprecated. Please use auth/forgot_password.php to request an OTP."
]);
exit;
