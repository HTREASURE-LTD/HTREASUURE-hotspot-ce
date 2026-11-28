<?php

namespace App\Tests\Payment;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Stand-in for the payment providers' APIs in the test environment. Tests set
 * MockPaymentApi::$routes ("METHOD url-prefix" => callable returning [status, array body])
 * and read MockPaymentApi::$requests.
 */
class MockPaymentApi
{
    /** @var array<string, callable(string $method, string $url, array $options): array{0: int, 1: array}> */
    public static array $routes = [];

    /** @var list<array{method: string, url: string, body: mixed, headers: array}> */
    public static array $requests = [];

    public static function reset(): void
    {
        self::$routes = [];
        self::$requests = [];
    }

    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $body = $options['body'] ?? null;
        self::$requests[] = [
            'method'  => $method,
            'url'     => $url,
            'body'    => is_string($body) ? json_decode($body, true) ?? $body : $body,
            'headers' => $options['normalized_headers'] ?? [],
        ];
        foreach (self::$routes as $route => $handler) {
            [$routeMethod, $prefix] = explode(' ', $route, 2);
            if ($routeMethod === $method && str_starts_with($url, $prefix)) {
                [$status, $data] = $handler($method, $url, $options);

                return new MockResponse(json_encode($data), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
            }
        }

        return new MockResponse('{"status":false,"message":"No mock for this request"}', ['http_code' => 404]);
    }
}
