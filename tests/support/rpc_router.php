<?php
// Router for `php -S 127.0.0.1:<port>` in HttpNanoRpcClientTest: a fake node on loopback, never the network.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = json_decode((string) file_get_contents('php://input'), true);
if ('/bad' === $path) {
    echo 'not json';
} elseif ('/err' === $path) {
    http_response_code(500);
    echo '{"error":"boom"}';
} else {
    header('Content-Type: application/json');
    echo json_encode(['echo' => $body, 'content_type' => $_SERVER['CONTENT_TYPE'] ?? null]);
}
