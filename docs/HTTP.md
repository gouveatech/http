# HTTP Messages and SAPI

## PSR messages and factories

The package registers one PSR-17 factory object for the six PSR-17 factory interfaces unless the Core container already contains one shared object. You can pass a compatible shared implementation to `HttpServiceProvider` with `psr17Factory`. Each interface registration must resolve to the same object.

Requests, responses, URIs, streams, headers, and uploaded files follow PSR-7. Response helpers in `GouveaTech\Http\Factory\ResponseFactory` return `ResponseInterface`; they do not create a parallel response type.

## SAPI request creation

`SapiRequestFactory::fromGlobals()` reads PHP SAPI globals and at most the configured request body limit plus one byte. Defaults are 2 MiB for the body, 16 KiB for normalized headers, 20 uploaded files, and bounded query/form/cookie array trees. Configure a larger limit only when the hosting environment has matching request limits.

The adapter validates the method, request target, content length, headers, JSON body, and uploaded-file structure. Malformed non-empty JSON, scalar JSON values, unsafe paths, malformed upload metadata, and oversized input raise safe HTTP exceptions. An empty JSON body is treated as no parsed body. Form and multipart parsed bodies come from PHP's SAPI-parsed `$_POST`; uploaded files come from `$_FILES`.

Forwarded headers and `X-Forwarded-*` are removed. The adapter does not determine whether the application is behind a trusted proxy. Host is request data and must not be treated as a trusted origin. The PSR-7 request URI remains origin-form (for example, `/items?sort=name`); it does not infer a scheme or authority from Host. Method override headers have no effect.

`fromArrays()` accepts trusted SAPI-shaped arrays for integration adapters and tests. Do not pass raw application payloads as the server array.

## Response helpers

```php
$responses->html('<h1>Ready</h1>');
$responses->json(['status' => 'ok']);
$responses->text('Accepted', 202);
$responses->empty(204);
$responses->redirect('/account', 303);
$responses->redirect('/docs#introduction');
$responses->stream($stream, 200, 'application/octet-stream');
$responses->download($stream, 'report.csv', 'text/csv');
```

JSON encoding uses `JSON_THROW_ON_ERROR`. Redirects are same-origin relative paths only, with bounded length. The path rejects malformed or ambiguous encodings, encoded separators and controls; the query may contain encoded separators or controls such as `%2F` and `%0A`. A local fragment is supported and validated separately from the path and query; malformed escapes and encoded controls in a fragment are rejected. Raw controls, malformed percent escapes, and external locations are rejected. Downloads use a sanitized fallback filename and RFC 5987 `filename*` value. Response header validation is also enforced by the PSR-7 implementation and emitter.

## SAPI emission

Use `HttpKernel::handleGlobalsAndEmit()` from a front controller. It parses, dispatches, and emits inside one Core work unit. `handleAndEmit()` does the same for an already built request. `handle()` returns the response without emitting it; the caller owns the response lifetime after the request scope ends, so response bodies backed by scoped resources should be emitted through one of the in-scope methods.

The emitter does not run after output has started. If PHP reports headers already sent, it raises a runtime exception instead of silently producing a malformed response. Seekable response bodies are rewound before emission. A non-seekable body is emitted from its current cursor because it cannot be repositioned; callers must provide it at the intended start position. For an HTTP `206 Partial Content` response, the application must provide a stream containing only the bytes for the requested range. The emitter rewinds seekable streams, so positioning a complete stream at the range start does not implement byte ranges. Automatic `Range` or `Content-Range` handling is not provided.

A seekable stream can still fail while rewinding. Because the emitter sends the status and headers before rewinding, this failure may occur after response headers have been sent; the package cannot reliably replace that response with a second error response. If output fails after headers or part of the body have been sent, the exception propagates and the package does not attempt a second response. Keep `display_errors` disabled in production so host-level failures cannot expose paths or stack traces.
