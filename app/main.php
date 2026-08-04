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
});

function handleConnection(Socket $clientSocket, $directory): void
{
    $request = socket_read($clientSocket, 1024);

    [$headers, $body] = array_pad(explode("\r\n\r\n", $request, 2), 2, '');

    if ($headers === null || strlen($headers) <= 0) {
        socket_write($clientSocket, "HTTP/1.1 404 Not Found\r\n\r\n");
        socket_close($clientSocket);
        return;
    }

    [$requestLine, $headers] = explode("\r\n", $headers, 2);
    fwrite(STDERR, $requestLine . "\n");

    [$method, $path, $protocolVersion] = explode(' ', $requestLine, 3);
    // fwrite(STDERR, "method:$method | path:$path | protocolVersion:$protocolVersion\n");

    $headersArr = explode("\r\n", $headers);
    $headersArr = array_reduce(
        $headersArr,
        function ($carry, $item) {
            [$key, $value] = explode(": ", $item, 2);

            $carry[$key] = $value;

            return $carry;
        },
        []
    );

    if ($method === 'GET' && str_starts_with($path, '/echo/') && $protocolVersion === "HTTP/1.1") {
        fwrite(STDERR, "Handle /echo\n");

        $echoInput = substr($path, 6);
        $echoInputLength = strlen($echoInput);

        socket_write($clientSocket, "HTTP/1.1 200 OK\r\nContent-Type: text/plain\r\nContent-Length: {$echoInputLength}\r\n\r\n{$echoInput}");
    } elseif ($method === 'GET' && $path === '/user-agent') {
        fwrite(STDERR, "Handle /user-agent\n");

        $headerUserAgent = null;
        foreach ($headersArr as $headerKey => $headerValue) {
            if (strtoupper($headerKey) === 'USER-AGENT') {
                $headerUserAgent = $headerValue;
            }
        }

        $output = "HTTP/1.1 200 OK\r\n";
        $output .= "Content-Type: text/plain\r\n";
        $output .= "Content-Length: " . strlen($headerUserAgent) . "\r\n\r\n";
        $output .= $headerUserAgent;

        socket_write($clientSocket, $output);
    } elseif ($method === "GET" && str_starts_with($path, "/files/")) {
        fwrite(STDERR, "Handle $path\n");

        $fileName = substr($path, 7);
        $filePath = "$directory/$fileName";

        $output = "HTTP/1.1 404 Not Found\r\n\r\n";

        if (file_exists($filePath)) {
            $fileContent = file_get_contents($filePath);

            $fileContentLength = strlen($fileContent);

            $output = "HTTP/1.1 200 OK\r\n";
            $output .= "Content-Type: application/octet-stream\r\n";
            $output .= "Content-Length: $fileContentLength\r\n\r\n";
            $output .= $fileContent;
        }

        socket_write($clientSocket, $output);
    } elseif ($method === "GET" && $path === "/") {
        fwrite(STDERR, "Handle /\n");

        socket_write($clientSocket, "HTTP/1.1 200 OK\r\n\r\n");
    } elseif ($method === "POST" && str_starts_with($path, "/files/")) {
        fwrite(STDERR, "Handle /files/\n");

        $contentType = null;
        $contentLength = null;
        foreach ($headersArr as $headerKey => $headerValue) {
            if ($headerKey === 'Content-Type') {
                $contentType = $headerValue;
            } elseif ($headerKey === 'Content-Length') {
                $contentLength = $headerValue;
            }
        }

        if ($contentType != 'application/octet-stream' || $directory === null) {
            $output = "HTTP/1.1 404 Not Found\r\n\r\n";

            socket_write($clientSocket, $output);
        } else {
            $fileUpdated = file_put_contents($directory.substr($path, 7), $body);

            if ($fileUpdated === false) {
                socket_write($clientSocket, "HTTP/1.1 404 Not Found\r\n\r\n");
            } else {
                socket_write($clientSocket, "HTTP/1.1 201 Created\r\n\r\n");
            }
        }
    } else {
        fwrite(STDERR, "Handle Not Found\n");

        socket_write($clientSocket, "HTTP/1.1 404 Not Found\r\n\r\n");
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
