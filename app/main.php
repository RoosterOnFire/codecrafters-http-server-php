<?php

error_reporting(E_ALL);

// You can use print statements as follows for debugging, they'll be visible when running tests.
fwrite(STDERR, "Logs from your program will appear here!\n");

$serverSocket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);

// Since the tester restarts your program quite often, setting SO_REUSEADDR
// ensures that we don't run into 'Address already in use' errors
socket_set_option($serverSocket, SOL_SOCKET, SO_REUSEADDR, 1);

socket_bind($serverSocket, "localhost", 4221);
socket_listen($serverSocket);

$clientSocket = socket_accept($serverSocket);

$request = socket_read($clientSocket, 1024);

[$target, $restParsedRows] = explode("\r\n", $request);

preg_match('/^(GET(?= )) (\/|(\/echo\/)(.+))(?= ) (HTTP\/1\.1)$/', $target, $output_array);

fwrite(STDERR, print_r($output_array, true) . "\n");

if ($output_array === null || count($output_array) <= 0) {
    socket_write($clientSocket, "HTTP/1.1 404 Not Found\r\n\r\n");
} else {
    $path = $output_array[3];
    switch ($path) {
        case "/echo/":
            $echoInput = $output_array[4];
            $echoInputLength = strlen($echoInput);
            socket_write(
                $clientSocket,
                "HTTP/1.1 200 OK\r\nContent-Type: text/plain\r\nContent-Length: {$echoInputLength}\r\n\r\n{$echoInput}"
            );
            break;
        default:
            socket_write($clientSocket, "HTTP/1.1 200 OK\r\n\r\n");
            break;
    }
}

socket_close($clientSocket);
socket_close($serverSocket);
