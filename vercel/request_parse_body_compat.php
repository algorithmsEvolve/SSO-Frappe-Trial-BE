<?php

namespace Symfony\Component\HttpFoundation;

if (! function_exists(__NAMESPACE__.'\\request_parse_body')) {
    /**
     * Compatibility shim for vercel-php runtimes that do not expose PHP's
     * request_parse_body() while Symfony 8 expects it for non-POST requests.
     *
     * Laravel reads JSON bodies from php://input, so leave JSON untouched.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    function request_parse_body(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';

        if (stripos($contentType, 'application/x-www-form-urlencoded') !== false) {
            parse_str(file_get_contents('php://input') ?: '', $post);

            return [$post, $_FILES];
        }

        return [$_POST, $_FILES];
    }
}
