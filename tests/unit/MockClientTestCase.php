<?php
namespace Databowl\Vapi\Tests\Unit;

use Databowl\Vapi\Client;
use Databowl\Vapi\ClientConfig;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Builds a Client whose HTTP calls go to Guzzle's MockHandler, and records every request it
 * sends with Guzzle's history middleware. The stack is HandlerStack::create(), so Guzzle's
 * default middleware (http_errors and the rest) runs as it does in a real client.
 */
abstract class MockClientTestCase extends TestCase
{
    const BASE_URI = 'https://vapi.example.test/api/v1/validation';
    const PRIVATE_KEY = 'test-private-key';
    const PUBLIC_KEY = 'test-public-key';

    /**
     * @var array Guzzle's history middleware: one entry per request sent
     */
    protected $history = [];

    /**
     * @return ClientConfig
     */
    protected static function makeConfig()
    {
        return ClientConfig::createFromArray([
            'baseUrl' => self::BASE_URI,
            'privateKey' => self::PRIVATE_KEY,
            'publicKey' => self::PUBLIC_KEY,
        ]);
    }

    /**
     * @param Response[] $responses the responses the API returns, in order
     * @param ClientConfig|null $config defaults to makeConfig()
     * @return Client
     */
    protected function makeClient(array $responses, ?ClientConfig $config = null)
    {
        return new Client($config ?: self::makeConfig(), $this->makeHttpClient($responses));
    }

    /**
     * @param Response[] $responses
     * @return GuzzleClient
     */
    protected function makeHttpClient(array $responses)
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $this->history = [];
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack, 'base_uri' => self::BASE_URI]);
    }

    /**
     * @param array $data
     * @param int $status
     * @return Response
     */
    protected static function json(array $data, $status = 200)
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($data));
    }

    /**
     * @param int $index
     * @return RequestInterface
     */
    protected function sentRequest($index = 0)
    {
        $this->assertArrayHasKey($index, $this->history, 'No request was sent');

        return $this->history[$index]['request'];
    }

    /**
     * The sent query string as decoded key => value pairs, in the order they were sent.
     * Keys like data[email] are kept flat, as the client builds them.
     *
     * @param int $index
     * @return array
     */
    protected function sentQuery($index = 0)
    {
        $pairs = [];
        foreach (explode('&', $this->sentRequest($index)->getUri()->getQuery()) as $part) {
            list($key, $value) = array_pad(explode('=', $part, 2), 2, '');
            $this->assertArrayNotHasKey(rawurldecode($key), $pairs, 'Duplicate query key');
            $pairs[rawurldecode($key)] = rawurldecode($value);
        }

        return $pairs;
    }
}
