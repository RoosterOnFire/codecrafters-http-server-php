<?php

pcntl_async_signals(true);

error_reporting(E_ALL);

// You can use print statements as follows for debugging, they'll be visible when running tests.
fwrite(STDERR, "Logs from your program will appear here!\n");

$serverSocket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);

// Since the tester restarts your program quite often, setting SO_REUSEADDR
// ensures that we don't run into 'Address already in use' errors
socket_set_option($serverSocket, SOL_SOCKET, SO_REUSEADDR, 1);

socket_bind($serverSocket, "localhost", 4221);
socket_listen($serverSocket);

pcntl_signal(SIGCHLD, SIG_IGN);

register_shutdown_function(function () use ($serverSocket) {
    socket_close($serverSocket);
    fwrite(STDERR, "\nDONE\n");
});

function handleConnection(Socket $clientSocket, $directory): void
{
    $request = socket_read($clientSocket, 1024);

    [$headers] = explode("\r\n\r\n", $request, 2);

    if ($headers === null || strlen($headers) <= 0) {
        socket_write($clientSocket, "HTTP/1.1 404 Not Found\r\n\r\n");
        socket_close($clientSocket);
        return;
    }

    [$requestLine, $headers] = explode("\r\n", $headers, 2);
    fwrite(STDERR, $requestLine . "\n");
    [$method, $path, $protocolVersion] = explode(' ', $requestLine, 3);

    // fwrite(STDERR, "method:$method - path:$path - protocolVersion:$protocolVersion\n");

    if ($method === 'GET' && str_starts_with($path, '/echo/') && $protocolVersion === "HTTP/1.1") {
        fwrite(STDERR, "Handle /echo\n");

        $echoInput = substr($path, 6);
        $echoInputLength = strlen($echoInput);
        $output = "HTTP/1.1 200 OK\r\nContent-Type: text/plain\r\nContent-Length: {$echoInputLength}\r\n\r\n{$echoInput}";

        socket_write($clientSocket, $output);
    } elseif ($method === 'GET' && $path === '/user-agent') {
        fwrite(STDERR, "Handle /user-agent\n");

        $headersArr = explode("\r\n", $headers);
        $headerUserAgent = null;
        foreach ($headersArr as $header) {
            $temp = explode(": ", $header, 2);
            if (strtoupper($temp[0]) === 'USER-AGENT') {
                $headerUserAgent = $temp[1];
            }
        }
        $headerUserAgentLength = strlen($headerUserAgent);

        $output = "HTTP/1.1 200 OK\r\n";
        $output .= "Content-Type: text/plain\r\n";
        $output .= "Content-Length: {$headerUserAgentLength}\r\n\r\n";
        $output .= $headerUserAgent;

        socket_write($clientSocket, $output);
    } elseif ($method === "GET" && str_starts_with($path, "/files/")) {
        fwrite(STDERR, "Handle $path\n");

        $fileName = substr($path, 7);
        $filePath = "$directory/$fileName";

        $output = "HTTP/1.1 404 Not Found\r\n\r\n";

        if (file_exists($filePath)) {
            $fileContent = file_get_contents("$directory/$fileName");
            $fileContentLength = strlen($fileContent);

            $output = "HTTP/1.1 200 OK\r\n";
            $output .= "Content-Type: application/octet-stream\r\n";
            $output .= "Content-Length: $fileContentLength\r\n\r\n";
            $output .= $fileContent;
        }

        socket_write($clientSocket, $output);
    } elseif ($method === "GET" && $path === "/") {
        fwrite(STDERR, "Handle /\n");

        $output = "HTTP/1.1 200 OK\r\n\r\n";

        socket_write($clientSocket, $output);
    } else {
        fwrite(STDERR, "Handle Internal Server Error\n");

        $output = "HTTP/1.1 404 Not Found\r\n\r\n";

        socket_write($clientSocket, $output);
    }

    socket_close($clientSocket);
}

$directory = null;
foreach ($argv as $i => $arg) {
    if ($arg === '--directory') {
        $directory = $argv[$i + 1];
    }
}

while (true) {
    $clientSocket = socket_accept($serverSocket);

    $pid = pcntl_fork();

    if ($pid === -1) {
        fwrite(STDERR, "fork failed\n");
        socket_close($clientSocket);
        continue;
    }

    if ($pid === 0) {
        handleConnection($clientSocket, $directory);
        exit(0);
    }

    socket_close($clientSocket);
}
